<?php

namespace App\Tests\Functional;

use App\Entity\Product;
use App\Flowt\FlowtClient;
use App\Tracking\CheckPrice;
use App\Tracking\CheckPriceHandler;
use App\Tracking\RadarSweep;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

final class ProductTest extends ApiCase
{
    private const string PAGE = '<script type="application/ld+json">{"@type":"Product","name":"Cascos","offers":{"price":"%s","priceCurrency":"EUR"}}</script>';

    private float $flowtEuros = 0;

    private function connectFakeFlowt(): void
    {
        static::getContainer()->set(FlowtClient::class, new FlowtClient(new MockHttpClient(fn () => new JsonMockResponse(['result' => ['structuredContent' => ['items' => [
            ['id' => 'w1', 'nombre' => 'Caprichos', 'saldo_acumulado' => $this->flowtEuros],
        ]]]])), 'https://flowt.test/mcp'));
    }

    public function testSinTokenNoSeVeNada(): void
    {
        foreach (['/products', '/me', '/wallets', '/alerts'] as $path) {
            $this->api('GET', $path);
            self::assertResponseStatusCodeSame(401);
        }
        $this->api('GET', '/products', 'radar_inventado');
        self::assertResponseStatusCodeSame(401);
    }

    public function testUnaCuentaNoTocaLoDeOtra(): void
    {
        $ana = $this->account();
        $eva = $this->account('Eva');
        $id = $this->api('POST', '/products', $ana, ['name' => 'Silla', 'priceMinor' => 9000, 'targetPriceMinor' => 9500])['id'];
        self::assertResponseStatusCodeSame(201);

        self::assertSame([], $this->api('GET', '/products', $eva));
        self::assertSame([], $this->api('GET', "/products/$id/prices", $eva));
        self::assertSame([], $this->api('GET', '/alerts', $eva));
        foreach ([['GET', ''], ['DELETE', ''], ['POST', '/buy'], ['POST', '/discard'], ['POST', '/resume'], ['POST', '/check']] as [$method, $action]) {
            $this->api($method, "/products/$id$action", $eva, 'POST' === $method ? [] : null);
            self::assertResponseStatusCodeSame(404, "$method $action");
        }
        $this->api('PATCH', "/products/$id", $eva, ['name' => 'Robada']);
        self::assertResponseStatusCodeSame(404);
        $this->api('POST', "/products/$id/prices", $eva, ['priceMinor' => 1]);
        self::assertResponseStatusCodeSame(404);
        $this->api('POST', '/alerts/read', $eva);
        self::assertNull($this->api('GET', '/alerts', $ana)[0]['readAt']);
        self::assertSame('Silla', $this->api('GET', "/products/$id", $ana)['name']);
    }

    public function testValidaLaEntrada(): void
    {
        $token = $this->account();
        foreach ([[], ['name' => 'Sin precio'], ['url' => 'javascript:alert(1)'], ['name' => 'X', 'priceMinor' => -1]] as $body) {
            $this->api('POST', '/products', $token, $body);
            self::assertResponseStatusCodeSame(422);
        }
    }

    public function testLeeLaTiendaYNoDuplicaSiElMensajeSeRepite(): void
    {
        $token = $this->account();
        $product = $this->api('POST', '/products', $token, ['url' => 'https://www.tienda.test/cascos', 'targetPriceMinor' => 10000]);
        self::assertResponseStatusCodeSame(201);
        self::assertSame('tienda.test', $product['name']);
        self::assertSame('learning', $product['assessment']['signal']);

        $this->shopReturns(new MockResponse(\sprintf(self::PAGE, '99.90')));
        $handler = static::getContainer()->get(CheckPriceHandler::class);
        $handler(new CheckPrice($product['id']));
        $handler(new CheckPrice($product['id']));

        $product = $this->api('GET', '/products/'.$product['id'], $token);
        self::assertSame('Cascos', $product['name']);
        self::assertSame(9990, $product['currentPriceMinor']);
        self::assertSame('ready', $product['status']);
        self::assertCount(1, $this->api('GET', "/products/{$product['id']}/prices", $token));
        self::assertCount(1, $this->api('GET', '/alerts', $token));

        $this->api('POST', "/products/{$product['id']}/check", $token);
        self::assertResponseStatusCodeSame(429);
    }

    public function testUnFalloDeLaTiendaSeExplicaYNoBorraElPrecio(): void
    {
        $token = $this->account();
        $product = $this->api('POST', '/products', $token, ['url' => 'https://tienda.test/x', 'name' => 'Lámpara', 'priceMinor' => 4000]);
        $this->shopReturns(new MockResponse('', ['http_code' => 403]));
        static::getContainer()->get(CheckPriceHandler::class)(new CheckPrice($product['id']));

        $product = $this->api('GET', '/products/'.$product['id'], $token);
        self::assertSame(4000, $product['currentPriceMinor']);
        self::assertStringContainsString('a mano', $product['lastError']);
    }

    public function testLoAgotadoDejaDeRecomendarseYAvisaCuandoVuelve(): void
    {
        $token = $this->account();
        $product = $this->api('POST', '/products', $token, ['url' => 'https://tienda.test/x', 'targetPriceMinor' => 10000]);
        $this->shopReturns(
            new MockResponse(\sprintf(self::PAGE, '99.90')),
            new MockResponse(str_replace('"EUR"', '"EUR","availability":"https://schema.org/OutOfStock"', \sprintf(self::PAGE, '89.90'))),
            new MockResponse(\sprintf(self::PAGE, '95')),
        );
        $handler = static::getContainer()->get(CheckPriceHandler::class);
        $seen = [];
        for ($i = 0; $i < 3; ++$i) {
            $handler(new CheckPrice($product['id']));
            $this->em()->getConnection()->executeStatement("UPDATE product SET last_checked_at = now() - interval '1 day'");
            $current = $this->api('GET', '/products/'.$product['id'], $token);
            $seen[] = [$current['assessment']['signal'], $current['status'], $current['currentPriceMinor']];
        }
        self::assertSame([['buy', 'ready', 9990], ['sold_out', 'watching', 9990], ['buy', 'ready', 9500]], $seen);
        self::assertCount(2, $this->api('GET', '/alerts', $token));
    }

    public function testBuenPrecioSinDineroEsperaYAvisaCuandoFlowtLlega(): void
    {
        $token = $this->account();
        $this->flowtEuros = 50;
        $this->connectFakeFlowt();
        $this->api('PUT', '/flowt-connection', $token, ['token' => 'flowt-secreto']);
        self::assertResponseStatusCodeSame(204);
        self::assertStringNotContainsString('flowt-secreto', (string) $this->em()->getConnection()->fetchOne('SELECT flowt_token FROM account'));
        self::assertTrue($this->api('GET', '/me', $token)['flowtConnected']);
        self::assertSame(5000, $this->api('GET', '/wallets', $token)[0]['balanceMinor']);

        $product = $this->api('POST', '/products', $token, ['name' => 'Silla', 'priceMinor' => 9000, 'targetPriceMinor' => 9500, 'walletId' => 'w1', 'reserveMinor' => 1000]);
        self::assertSame('wait_money', $product['assessment']['signal']);
        self::assertSame(5000, $product['assessment']['missingMinor']);
        self::assertSame([], $this->api('GET', '/alerts', $token));

        $this->flowtEuros = 100;
        static::getContainer()->get('cache.app')->clear();
        static::getContainer()->get(RadarSweep::class)->reviewOpen();
        static::getContainer()->get(RadarSweep::class)->reviewOpen();

        $alerts = $this->api('GET', '/alerts', $token);
        self::assertCount(1, $alerts);
        self::assertSame('Silla', $alerts[0]['product']['name']);
        self::assertSame('ready', $this->api('GET', '/products/'.$product['id'], $token)['status']);
    }

    public function testUnaHuchaEnNegativoSumaALoQueFalta(): void
    {
        $token = $this->account();
        $this->flowtEuros = -51.96;
        $this->connectFakeFlowt();
        $this->api('PUT', '/flowt-connection', $token, ['token' => 'x']);
        $product = $this->api('POST', '/products', $token, ['name' => 'Silla', 'priceMinor' => 5000, 'targetPriceMinor' => 6000, 'walletId' => 'w1']);
        self::assertSame(10196, $product['assessment']['missingMinor']);
    }

    public function testComprarDescartarYVolver(): void
    {
        $token = $this->account();
        $id = $this->api('POST', '/products', $token, ['name' => 'Silla', 'priceMinor' => 9000])['id'];
        $bought = $this->api('POST', "/products/$id/buy", $token, ['priceMinor' => 8500]);
        self::assertResponseIsSuccessful();
        self::assertSame(['bought', 8500], [$bought['status'], $bought['boughtPriceMinor']]);
        $this->api('POST', "/products/$id/buy", $token, []);
        self::assertResponseStatusCodeSame(409);
        self::assertSame('watching', $this->api('POST', "/products/$id/resume", $token)['status']);
        self::assertSame('discarded', $this->api('POST', "/products/$id/discard", $token)['status']);
        $this->api('DELETE', "/products/$id", $token);
        self::assertResponseStatusCodeSame(204);
    }

    public function testReabrirNoAvisaConUnPrecioViejo(): void
    {
        $token = $this->account();
        $id = $this->api('POST', '/products', $token, ['url' => 'https://tienda.test/x', 'priceMinor' => 8900, 'targetPriceMinor' => 10000])['id'];
        $this->api('POST', "/products/$id/buy", $token, ['priceMinor' => 8900]);
        self::assertSame('watching', $this->api('POST', "/products/$id/resume", $token)['status']);
        self::assertCount(1, $this->api('GET', '/alerts', $token));
    }

    public function testLosPreciosAManoTienenTope(): void
    {
        $token = $this->account();
        $id = $this->api('POST', '/products', $token, ['name' => 'Silla', 'priceMinor' => 5000])['id'];
        for ($i = 0; $i < 60; ++$i) {
            $this->api('POST', "/products/$id/prices", $token, ['priceMinor' => 5000]);
        }
        self::assertResponseIsSuccessful();
        $this->api('POST', "/products/$id/prices", $token, ['priceMinor' => 5000]);
        self::assertResponseStatusCodeSame(429);
    }

    public function testEditarElObjetivoReevaluaYNoDejaTocarElEstado(): void
    {
        $token = $this->account();
        $id = $this->api('POST', '/products', $token, ['name' => 'Silla', 'priceMinor' => 9000, 'targetPriceMinor' => 8000])['id'];
        $product = $this->api('PATCH', "/products/$id", $token, ['targetPriceMinor' => 9000]);
        self::assertSame('ready', $product['status']);
        $product = $this->api('PATCH', "/products/$id", $token, ['targetPriceMinor' => 100, 'status' => 'bought', 'currentPriceMinor' => 1]);
        self::assertSame(['watching', 9000], [$product['status'], $product['currentPriceMinor']]);
        self::assertNull($this->api('PATCH', "/products/$id", $token, ['targetPriceMinor' => null])['targetPriceMinor']);
        $this->api('PATCH', "/products/$id", $token, ['name' => '']);
        self::assertResponseStatusCodeSame(422);
    }

    public function testLaDemoEnsenaTodasLasRespuestasYNoVisitaTiendas(): void
    {
        $demo = $this->api('POST', '/demo');
        self::assertResponseStatusCodeSame(201);
        $products = $this->api('GET', '/products', $demo['token']);
        self::assertCount(8, $products);
        $signals = [];
        foreach ($products as $product) {
            $signals[$product['name']] = $product['assessment']['signal'];
        }
        self::assertSame('buy', $signals['Auriculares con cancelación de ruido']);
        self::assertSame('sold_out', $signals['Monitor 27" 1440p']);
        self::assertSame('wait_price', $signals['Robot aspirador']);
        self::assertSame('wait_money', $signals['Cafetera espresso']);
        self::assertSame('wait_both', $signals['Bici de gravel']);
        self::assertSame('learning', $signals['Teclado mecánico']);
        $robot = array_values(array_filter($products, static fn (array $p): bool => 'Robot aspirador' === $p['name']))[0];
        self::assertTrue($robot['assessment']['doubtfulDiscount']);

        $this->api('POST', '/products', $demo['token'], ['url' => 'https://example.com/x']);
        self::assertResponseStatusCodeSame(403);
        $this->api('PUT', '/flowt-connection', $demo['token'], ['token' => 'x']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testLasDemosCaducanYTienenLimite(): void
    {
        $token = $this->api('POST', '/demo')['token'];
        $this->em()->getConnection()->executeStatement("UPDATE account SET expires_at = now() - interval '2 days'");
        $this->api('GET', '/me', $token);
        self::assertResponseStatusCodeSame(401);
        static::getContainer()->get(RadarSweep::class)->removeExpiredDemos();
        self::assertSame(0, $this->em()->getRepository(Product::class)->count());

        for ($i = 0; $i < 9; ++$i) {
            $this->api('POST', '/demo');
        }
        self::assertResponseStatusCodeSame(201);
        $this->api('POST', '/demo');
        self::assertResponseStatusCodeSame(429);
    }

    public function testLaTareaEncolaSoloUnaVezLoPendiente(): void
    {
        $token = $this->account();
        $this->api('POST', '/products', $token, ['url' => 'https://tienda.test/x']);
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $transport->reset();
        $sweep = static::getContainer()->get(RadarSweep::class);
        $sweep->queueDueChecks();
        $sweep->queueDueChecks();
        self::assertCount(1, $transport->getSent());
    }

    public function testLaDocumentacionEsPublica(): void
    {
        $this->client->request('GET', '/api/docs.jsonopenapi');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/healthz');
        self::assertResponseIsSuccessful();
    }
}
