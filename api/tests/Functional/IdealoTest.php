<?php

namespace App\Tests\Functional;

use App\Tracking\CheckPrice;
use App\Tracking\CheckPriceHandler;
use App\Tracking\RadarSweep;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/**
 * idealo se lee por Apify cuando la tienda no deja. El cliente HTTP de Apify es el servicio
 * «app.apify_client», que usa App\Tracking\IdealoClient; aquí se sustituye por uno simulado.
 */
final class IdealoTest extends ApiCase
{
    use ClockSensitiveTrait;

    private const string TOKEN = 'apify-secreto';
    private const string REF = 'https://www.idealo.es/precios/201234567/cascos.html';
    private const string ENDPOINT = 'https://api.apify.com/v2/acts/apimy~idealo-scraper/run-sync-get-dataset-items';
    private const string PAGE = '<script type="application/ld+json">{"@type":"Product","name":"Cascos","offers":{"price":"%s","priceCurrency":"EUR"%s}}</script>';

    /** @var list<MockResponse> */
    private array $apify = [];
    /** @var list<array{string, string, array<string, mixed>}> */
    private array $calls = [];
    private int $shopCalls = 0;
    /** Lo que contesta la tienda; null es que bloquea la lectura. */
    private ?string $shopPage = null;
    private mixed $previousToken;

    protected function setUp(): void
    {
        $this->previousToken = $_SERVER['APIFY_TOKEN'] ?? null;
        $this->start(self::TOKEN);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        if (null === $this->previousToken) {
            unset($_SERVER['APIFY_TOKEN'], $_ENV['APIFY_TOKEN']);
        } else {
            $_SERVER['APIFY_TOKEN'] = $_ENV['APIFY_TOKEN'] = $this->previousToken;
        }
    }

    private function start(string $apifyToken): void
    {
        $_SERVER['APIFY_TOKEN'] = $_ENV['APIFY_TOKEN'] = $apifyToken;
        parent::setUp();
        self::mockTime('2026-12-24 08:00:00 UTC');
        static::getContainer()->set('app.apify_client', new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $this->calls[] = [$method, $url, $options];

            return array_shift($this->apify) ?? new MockResponse('', ['http_code' => 500]);
        }));
        static::getContainer()->set('app.shop_client', new MockHttpClient(function (): MockResponse {
            ++$this->shopCalls;

            return null === $this->shopPage ? new MockResponse('', ['http_code' => 403]) : new MockResponse($this->shopPage);
        }));
    }

    /**
     * @param array<string, mixed> $extra
     *
     * @return array<string, mixed>
     */
    private static function offer(string $shop, float $total, array $extra = []): array
    {
        return $extra + [
            'shopName' => $shop, 'price' => $total, 'shippingCost' => 0, 'totalPrice' => $total,
            'marketplaceSeller' => null, 'isMarketplace' => false, 'usedOrRefurbished' => false, 'packagingIssue' => false,
        ];
    }

    /**
     * Apify contesta 201 a run-sync-get-dataset-items.
     *
     * @param array<string, mixed> ...$offers
     */
    private function idealoReturns(array ...$offers): void
    {
        $this->apify[] = new MockResponse(json_encode([['type' => 'product', 'title' => 'Cascos', 'offers' => $offers]], \JSON_THROW_ON_ERROR), ['http_code' => 201]);
    }

    private function idealoPrice(float $total): void
    {
        $this->idealoReturns(self::offer('mediamarkt.es', $total));
    }

    /** @param array<string, mixed> $body */
    private function track(string $token, array $body = []): string
    {
        $product = $this->api('POST', '/products', $token, $body + ['name' => 'Cascos', 'idealoRef' => self::REF]);
        self::assertResponseStatusCodeSame(201);

        return $product['id'];
    }

    private function check(string $id): void
    {
        $this->em()->clear();
        static::getContainer()->get(CheckPriceHandler::class)(new CheckPrice($id));
    }

    /** @return array<mixed> */
    private function product(string $token, string $id): array
    {
        return $this->api('GET', "/products/$id", $token);
    }

    /** @return array<mixed> */
    private function readings(string $token, string $id): array
    {
        return $this->api('GET', "/products/$id/prices", $token);
    }

    /** @return list<string> */
    private function queued(): array
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $transport->reset();
        static::getContainer()->get(RadarSweep::class)->queueDueChecks();

        return array_values(array_map(static function (Envelope $envelope): string {
            $message = $envelope->getMessage();
            self::assertInstanceOf(CheckPrice::class, $message);

            return $message->productId;
        }, $transport->getSent()));
    }

    public function testRadarPrecio1GanaLaOfertaMasBarataConEnvioDeLasCuatroTiendas(): void
    {
        $token = $this->account();
        $id = $this->track($token, ['url' => 'https://www.amazon.es/dp/X']);
        $this->idealoReturns(
            self::offer('Amazon Marketplace (ES)', 10.0),
            self::offer('fnac.es (Marketplace)', 11.0),
            self::offer('ebay.es', 12.0),
            self::offer('amazon.es.ofertas.test', 13.0),
            self::offer('mediamarkt.es', 14.0, ['marketplaceSeller' => 'Otro Vendedor', 'isMarketplace' => true]),
            self::offer('amazon.es', 15.0, ['usedOrRefurbished' => true]),
            self::offer('fnac.es', 16.0, ['packagingIssue' => true]),
            self::offer('Amazon.es', 107.0, ['price' => 99.0, 'shippingCost' => 8.0]),
            self::offer('fnac.es', 106.0, ['shippingCost' => null, 'marketplaceSeller' => '']),
            self::offer('pccomponentes.com', 105.35, ['marketplaceSeller' => 'PcComponentes', 'isMarketplace' => true]),
        );
        $this->check($id);

        $product = $this->product($token, $id);
        self::assertSame([10535, 'idealo', 'PcComponentes'], [$product['currentPriceMinor'], $product['priceSource'], $product['priceShop']]);
        self::assertNull($product['lastError']);
        $readings = $this->readings($token, $id);
        self::assertCount(1, $readings);
        self::assertSame([10535, 'idealo'], [$readings[0]['priceMinor'], $readings[0]['source']]);
    }

    public function testRadarPrecio1SinGastosDeEnvioConocidosTambienCuentaYLosCentimosNoSePierden(): void
    {
        $token = $this->account();
        $id = $this->track($token);
        $this->idealoReturns(self::offer('FNAC.ES', 19.99, ['shippingCost' => null]));
        $this->check($id);

        $product = $this->product($token, $id);
        self::assertSame([1999, 'Fnac'], [$product['currentPriceMinor'], $product['priceShop']]);
    }

    public function testRadarPrecio1SiLaTiendaSeLeeNoSeMiraIdealo(): void
    {
        $token = $this->account();
        $id = $this->track($token, ['url' => 'https://tienda.test/x']);
        $this->shopPage = \sprintf(self::PAGE, '99.90', '');
        $this->check($id);

        $product = $this->product($token, $id);
        self::assertSame([9990, 'shop', null], [$product['currentPriceMinor'], $product['priceSource'], $product['priceShop']]);
        self::assertSame([], $this->calls);

        self::mockTime('+25 hours');
        $this->shopPage = \sprintf(self::PAGE, '99.90', ',"availability":"https://schema.org/OutOfStock"');
        $this->check($id);
        self::assertSame([], $this->calls, 'Agotado no es un bloqueo.');
    }

    public function testRadarPrecio2SinOfertaDeLasCuatroNoSeApuntaNadaYSePideAMano(): void
    {
        $token = $this->account();
        $id = $this->track($token, ['targetPriceMinor' => 100000]);
        $this->idealoReturns(self::offer('ebay.es', 10.0), self::offer('Amazon Marketplace (ES)', 11.0));
        $this->apify[] = new MockResponse('[]', ['http_code' => 201]);
        $this->apify[] = new MockResponse('[{"type":"product","status":"not_found"}]', ['http_code' => 201]);

        for ($i = 0; $i < 3; ++$i) {
            $this->check($id);
            $product = $this->product($token, $id);
            self::assertNull($product['currentPriceMinor']);
            self::assertNull($product['priceSource']);
            self::assertStringContainsString('a mano', (string) $product['lastError']);
            self::assertSame([], $this->readings($token, $id));
            self::assertSame([], $this->api('GET', '/alerts', $token));
            self::mockTime('+25 hours');
        }
        self::assertCount(3, $this->calls);
    }

    public function testRadarPrecio3SeSabeLaTiendaYQueVieneDeIdealo(): void
    {
        $token = $this->account();
        $id = $this->track($token);
        foreach (['amazon.es' => 'Amazon', 'mediamarkt.es' => 'MediaMarkt', 'pccomponentes.com' => 'PcComponentes', 'fnac.es' => 'Fnac'] as $shop => $name) {
            $this->idealoReturns(self::offer($shop, 100.0));
            $this->check($id);
            $product = $this->product($token, $id);
            self::assertSame(['idealo', $name], [$product['priceSource'], $product['priceShop']]);
            self::mockTime('+25 hours');
        }

        $this->api('POST', "/products/$id/prices", $token, ['priceMinor' => 9000]);
        $product = $this->product($token, $id);
        self::assertSame(['manual', null], [$product['priceSource'], $product['priceShop']]);
    }

    public function testRadarPrecio4IdealoSeLeeUnaVezAlDiaAunqueSePulseComprobar(): void
    {
        $token = $this->account();
        $id = $this->track($token, ['url' => 'https://tienda.test/x']);
        $this->idealoPrice(100);
        $this->check($id);

        self::mockTime('+10 minutes');
        $this->api('POST', "/products/$id/check", $token);
        self::assertResponseStatusCodeSame(202);
        $this->check($id);
        self::assertSame(2, $this->shopCalls);
        self::assertCount(1, $this->calls);
        self::assertSame(10000, $this->product($token, $id)['currentPriceMinor']);

        self::mockTime('+23 hours');
        $this->check($id);
        self::assertCount(1, $this->calls);

        self::mockTime('+1 hour');
        $this->idealoPrice(99);
        $this->check($id);
        self::assertCount(2, $this->calls);
        self::assertSame(9900, $this->product($token, $id)['currentPriceMinor']);
    }

    public function testRadarPrecio4UnIntentoFallidoTambienGastaElDelDia(): void
    {
        $token = $this->account();
        $id = $this->track($token);
        $this->check($id);
        self::mockTime('+23 hours');
        $this->check($id);
        self::assertCount(1, $this->calls);
    }

    public function testRadarPrecio4SinEnlaceDeTiendaSeEncolaCadaDia(): void
    {
        $token = $this->account();
        $id = $this->track($token);
        self::assertSame([$id], $this->queued());
        $this->idealoPrice(100);
        $this->check($id);
        self::assertSame(0, $this->shopCalls);
        self::assertCount(1, $this->calls);

        self::mockTime('+2 hours');
        self::assertSame([], $this->queued());
        self::mockTime('+23 hours');
        self::assertSame([$id], $this->queued());
    }

    public function testRadarPrecio5SiIdealoFallaSeQuedaElUltimoPrecioConSuFechaYNoSeAvisa(): void
    {
        $token = $this->account();
        $id = $this->track($token, ['targetPriceMinor' => 8000]);
        $this->idealoPrice(100);
        $this->check($id);
        $before = $this->readings($token, $id);
        self::assertCount(1, $before);

        $failures = [
            'error 500' => new MockResponse('', ['http_code' => 500]),
            'sin saldo' => new MockResponse('{"error":{"type":"not-enough-usage-to-run-paid-actor"}}', ['http_code' => 402]),
            'token malo' => new MockResponse('{"error":{}}', ['http_code' => 401]),
            'tiempo agotado' => new MockResponse('', ['error' => 'Idle timeout reached']),
            'no es JSON' => new MockResponse('<html>', ['http_code' => 201]),
            'no es una lista' => new MockResponse('"hola"', ['http_code' => 201]),
        ];
        foreach ($failures as $case => $response) {
            self::mockTime('+25 hours');
            $this->apify = [$response];
            $this->check($id);

            $product = $this->product($token, $id);
            self::assertSame([10000, 'idealo', 'MediaMarkt'], [$product['currentPriceMinor'], $product['priceSource'], $product['priceShop']], $case);
            self::assertNotEmpty($product['lastError'], $case);
            self::assertStringNotContainsString(self::TOKEN, $product['lastError'], $case);
            self::assertSame($before, $this->readings($token, $id), $case);
            self::assertSame([], $this->api('GET', '/alerts', $token), $case);
        }
        self::assertCount(7, $this->calls);
    }

    public function testRadarPrecio6UnaBajadaDeMasDel40PorCientoEsperaALaLecturaDelDiaSiguiente(): void
    {
        $token = $this->account();
        $id = $this->track($token, ['targetPriceMinor' => 8000]);
        $this->idealoPrice(100);
        $this->check($id);

        self::mockTime('+25 hours');
        $this->idealoPrice(59.99);
        $this->check($id);
        static::getContainer()->get(RadarSweep::class)->reviewOpen();
        self::assertSame(10000, $this->product($token, $id)['currentPriceMinor']);
        self::assertSame([], $this->api('GET', '/alerts', $token));

        // Otra comprobación el mismo día no confirma nada.
        self::mockTime('+1 hour');
        $this->idealoPrice(59.99);
        $this->check($id);
        self::assertSame(10000, $this->product($token, $id)['currentPriceMinor']);

        $this->apify = [];
        self::mockTime('+24 hours');
        $this->idealoPrice(55);
        $this->check($id);
        self::assertSame(5500, $this->product($token, $id)['currentPriceMinor']);
        self::assertCount(1, $this->api('GET', '/alerts', $token));
    }

    public function testRadarPrecio6SiLaSiguienteLecturaEsNormalLaBajadaSeOlvida(): void
    {
        $token = $this->account();
        $id = $this->track($token, ['targetPriceMinor' => 8000]);
        foreach ([100, 50, 100, 50] as $price) {
            $this->idealoPrice($price);
            $this->check($id);
            self::assertSame(10000, $this->product($token, $id)['currentPriceMinor']);
            self::mockTime('+25 hours');
        }
        self::assertCount(4, $this->calls);
        self::assertSame([], $this->api('GET', '/alerts', $token));
    }

    public function testRadarPrecio6UnaBajadaDel40PorCientoJustoSeAplicaAlMomento(): void
    {
        $token = $this->account();
        $id = $this->track($token, ['targetPriceMinor' => 8000]);
        foreach ([100, 60] as $price) {
            $this->idealoPrice($price);
            $this->check($id);
            self::mockTime('+25 hours');
        }
        self::assertSame(6000, $this->product($token, $id)['currentPriceMinor']);
        self::assertCount(1, $this->api('GET', '/alerts', $token));
    }

    public function testLaPeticionAApifyLlevaElTokenEnLaCabeceraYNuncaEnLaDireccion(): void
    {
        $token = $this->account();
        foreach ([['eans', '4548736132580'], ['urls', self::REF]] as [$key, $ref]) {
            $this->calls = [];
            $this->idealoPrice(100);
            $this->check($this->track($token, ['idealoRef' => $ref]));

            self::assertCount(1, $this->calls);
            [$method, $url, $options] = $this->calls[0];
            self::assertSame(['POST', self::ENDPOINT], [$method, $url]);
            self::assertSame(['Authorization: Bearer '.self::TOKEN], $options['normalized_headers']['authorization']);
            self::assertStringNotContainsString(self::TOKEN, $options['body']);
            self::assertEquals([
                'country' => 'es', $key => [$ref], 'includeOffers' => true, 'onlyPriceChanges' => false,
                'includeSpecifications' => false, 'includeVariants' => false,
            ], json_decode($options['body'], true));
        }
    }

    public function testConTokenLaConfiguracionAnunciaIdealo(): void
    {
        self::assertTrue($this->api('GET', '/config')['idealo']);
    }

    public function testSinTokenNuncaSeLlamaAIdealo(): void
    {
        self::ensureKernelShutdown();
        $this->start('');
        self::assertArrayNotHasKey('idealo', $this->api('GET', '/config'));

        $token = $this->account();
        foreach ([[], ['url' => 'https://tienda.test/x']] as $body) {
            $id = $this->track($token, $body);
            $this->check($id);
            self::assertNull($this->product($token, $id)['currentPriceMinor']);
        }
        self::assertSame(1, $this->shopCalls);
        self::assertSame([], $this->calls);
    }

    public function testSoloAdmiteUnEnlaceDeIdealoEspanaOUnEan(): void
    {
        $token = $this->account();
        foreach ([self::REF, '12345678', '12345678901234'] as $ref) {
            $product = $this->api('POST', '/products', $token, ['name' => 'Cascos', 'idealoRef' => $ref]);
            self::assertResponseStatusCodeSame(201, $ref);
            self::assertSame($ref, $product['idealoRef']);
            self::assertNull($product['url']);
            self::assertNull($product['currentPriceMinor']);
        }

        $id = $this->track($token);
        $bad = [
            '1234567', '123456789012345', '1234567a', 'cascos',
            'http://www.idealo.es/precios/1/x.html', 'https://www.idealo.de/precios/1/x.html',
            'https://www.idealo.es.malo.test/precios/1/x.html', 'https://malo.test/https://www.idealo.es/precios/1/',
            'https://usuario@www.idealo.es/precios/1/x.html', 'https://www.idealo.es/precios/abc/x.html',
            'https://www.idealo.es/cat/1/x.html', 'javascript:alert(1)',
        ];
        foreach ($bad as $ref) {
            $this->api('POST', '/products', $token, ['name' => 'Cascos', 'idealoRef' => $ref]);
            self::assertResponseStatusCodeSame(422, "POST $ref");
            $this->api('PATCH', "/products/$id", $token, ['idealoRef' => $ref]);
            self::assertResponseStatusCodeSame(422, "PATCH $ref");
        }
        $this->api('POST', '/products', $token, ['idealoRef' => self::REF]);
        self::assertResponseStatusCodeSame(422, 'Sin enlace de tienda hace falta un nombre.');

        self::assertSame('12345678', $this->api('PATCH', "/products/$id", $token, ['idealoRef' => '12345678'])['idealoRef']);
        self::assertSame('12345678', $this->product($token, $id)['idealoRef']);
    }

    public function testElIdealoDeUnaCuentaNoTocaElDeOtra(): void
    {
        $ana = $this->account();
        $eva = $this->account('Eva');
        $hers = $this->track($ana);
        $other = $this->track($eva);

        $this->api('PATCH', "/products/$hers", $eva, ['idealoRef' => '12345678']);
        self::assertResponseStatusCodeSame(404);

        $this->idealoPrice(100);
        $this->check($other);
        $product = $this->product($ana, $hers);
        self::assertSame([self::REF, null, null], [$product['idealoRef'], $product['currentPriceMinor'], $product['priceSource']]);
        self::assertSame([], $this->readings($ana, $hers));
    }
}
