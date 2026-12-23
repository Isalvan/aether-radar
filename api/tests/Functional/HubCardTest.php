<?php

// @php-cs-fixer-ignore php_unit_method_casing Los nombres llevan el código de la regla tal cual.

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

/** El cuadro de Radar en el Hub. Cada test que empieza por un código comprueba esa regla de «15 Comportamiento». */
final class HubCardTest extends AetherCase
{
    private const string HUB = 'https://hub.aether.test';

    /** @return iterable<string, array{int, string}> */
    public static function prices(): iterable
    {
        yield 'sin decimales' => [27900, '279 €'];
        yield 'con punto de miles' => [124900, '1.249 €'];
        yield 'con céntimos' => [8490, '84,90 €'];
    }

    #[DataProvider('prices')]
    public function testRADAR_HUB_1_EnseñaElProductoQueTocaComprarYSuPrecio(int $price, string $shown): void
    {
        $this->open(self::ANA);
        $this->track('Cascos', $price);
        $this->assertBuys('Cascos');

        $card = $this->readCard();
        self::assertSame(1, $card['version']);
        self::assertSame(['Para comprar hoy', 'Cascos', $shown], [$card['label'], $card['title'], $card['detail']]);
        self::assertSame([], $card['notes'] ?? []);
    }

    public function testRADAR_HUB_1_ElAspectoSeLeeYElDibujoExiste(): void
    {
        $this->open(self::ANA);
        $this->assertLook($this->readCard());

        $this->track('Cascos', 27900);
        $this->assertBuys('Cascos');
        $this->assertLook($this->readCard());
    }

    public function testRADAR_HUB_1_SiHayVariosLosDemasVanDebajoConTresComoMucho(): void
    {
        $this->open(self::ANA);
        $prices = ['Cascos' => [27900, '279 €'], 'Silla' => [8490, '84,90 €']];
        foreach ($prices as $name => [$price]) {
            $this->track($name, $price);
        }
        $this->assertBuys('Cascos', 'Silla');
        $card = $this->readCard();
        self::assertCount(1, $card['notes']);
        $this->assertShows($prices, $card);

        $more = ['Monitor' => [124900, '1.249 €'], 'Mesa' => [15000, '150 €'], 'Lámpara' => [1999, '19,99 €']];
        foreach ($more as $name => [$price]) {
            $this->track($name, $price);
        }
        $this->assertBuys('Cascos', 'Silla', 'Monitor', 'Mesa', 'Lámpara');
        $card = $this->readCard();
        self::assertCount(3, $card['notes']);
        $this->assertShows([...$prices, ...$more], $card);
    }

    public function testRADAR_HUB_1_SinNadaQueVigilarLoDice(): void
    {
        // Sin haber abierto Radar antes: el Hub puede ser lo primero que pregunte.
        $this->enter(self::ANA);
        $this->assertNothingToBuy('No vigilas ningún producto');
    }

    public function testRADAR_HUB_1_SinNadaQueComprarDiceCuantosVigila(): void
    {
        $this->open(self::ANA);
        $this->track('Cascos', 27900, ['targetPriceMinor' => 20000]);
        $this->assertBuys();
        $this->assertNothingToBuy('Vigilas 1 producto');

        $this->track('Silla', 9000, ['targetPriceMinor' => 8000]);
        $this->track('Mesa', 15000, ['targetPriceMinor' => 10000]);
        $this->assertBuys();
        $this->assertNothingToBuy('Vigilas 3 productos');
    }

    public function testRADAR_HUB_1_LosCompradosYDescartadosNoCuentan(): void
    {
        $this->open(self::ANA);
        $bought = $this->track('Cascos', 27900);
        $discarded = $this->track('Silla', 8490);
        $this->track('Mesa', 15000, ['targetPriceMinor' => 10000]);
        $this->assertBuys('Cascos', 'Silla');

        foreach (["$bought/buy", "$discarded/discard"] as $action) {
            $this->api('POST', "/products/$action", []);
            self::assertResponseIsSuccessful($action);
        }
        $this->assertNothingToBuy('Vigilas 1 producto');
    }

    public function testRADAR_HUB_1_SinDineroEnLaHuchaNoSaleComoCompra(): void
    {
        $this->aether->setEuros(self::ANA, 50);
        $this->open(self::ANA);
        $this->track('Silla', 9000, ['walletId' => 'w1']);
        self::assertSame(['wait_money'], $this->signals());
        $this->assertNothingToBuy('Vigilas 1 producto');

        $this->aether->setEuros(self::ANA, 100);
        $this->forgetCache();
        $this->assertBuys('Silla');
        self::assertSame(['Silla', '90 €'], [($card = $this->readCard())['title'], $card['detail']]);

        // Ya avisado, el dinero se gasta en otra cosa: deja de tocar comprarlo.
        $this->aether->setEuros(self::ANA, 50);
        $this->forgetCache();
        $this->assertBuys();
        $this->assertNothingToBuy('Vigilas 1 producto');
    }

    public function testAETHER_CONEXIONES_1_FlowtSeConectaSoloAunqueSoloSeMireElHub(): void
    {
        // La conexión que queda guardada nace caducada: Flowt ya no la admite.
        $this->aether->tokensLast('-1 day');
        $this->open(self::ANA);
        $this->track('Silla', 9000, ['walletId' => 'w1']);

        $this->aether->tokensLast('+90 days');
        $this->forgetCache();
        // Desde aquí solo el Hub: ni /api/me ni /api/wallets.
        $card = $this->readCard();
        self::assertSame(['Para comprar hoy', 'Silla', '90 €'], [$card['label'] ?? null, $card['title'], $card['detail']]);
    }

    public function testRADAR_HUB_1_NoSaleNingunIdInterno(): void
    {
        $this->open(self::ANA);
        $this->track('Cascos', 27900, ['walletId' => 'w1']);
        $this->track('Silla', 8490);
        $this->assertBuys('Cascos', 'Silla');

        $this->readCard();
        self::assertDoesNotMatchRegularExpression('/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i', $this->content());
    }

    public function testRADAR_HUB_1_SinSesionNoHayCuadro(): void
    {
        $this->card();
        self::assertResponseStatusCodeSame(401);

        $this->open(self::ANA);
        $this->readCard();
        $this->aether->closeSessions();
        $this->forgetCache();
        $this->card();
        self::assertResponseStatusCodeSame(401);
    }

    public function testAETHER_ACCESO_3_SinAccesoARadarNoHayCuadroYElHubPuedeSaberlo(): void
    {
        $this->open(self::ANA);
        $this->track('Cascos', 27900);
        $this->readCard();

        $this->aether->revoke(self::ANA, 'radar');
        // Lo más que Radar puede recordar un acceso.
        sleep(2);
        $this->card();
        self::assertResponseStatusCodeSame(403);
        $this->assertHubAllowed();
        self::assertStringNotContainsString('Cascos', $this->content());
    }

    public function testRADAR_LOGIN_7_ElCuadroNoEnsenaLoDeOtro(): void
    {
        $this->open(self::ANA);
        $this->track('Cascos de Ana', 27900);
        $this->track('Silla de Ana', 8490);
        $this->assertBuys('Cascos de Ana', 'Silla de Ana');
        $this->readCard();

        $this->open(self::EVA);
        $this->assertNothingToBuy('No vigilas ningún producto');
        self::assertStringNotContainsString('de Ana', $this->content());
    }

    public function testRADAR_HUB_1_SoloElHubLoPuedeLeerDesdeOtroOrigen(): void
    {
        $this->open(self::ANA);
        $this->readCard();
        $this->assertHubAllowed();

        foreach (['https://otra.test', 'https://hub.aether.test.otra.test', 'http://hub.aether.test'] as $origin) {
            $this->card($origin);
            $this->assertNoCredentialsFor($origin);
        }
    }

    public function testRADAR_HUB_1_ElHubNoPuedeLeerElRestoDeLaApi(): void
    {
        $this->open(self::ANA);
        // Primero el cuadro: el permiso que se le da no puede extenderse a lo demás.
        $this->readCard();
        $this->assertHubAllowed();

        foreach (['/api/products', '/api/wallets'] as $path) {
            foreach (['GET', 'OPTIONS'] as $method) {
                $this->client->request($method, $path, server: [
                    'HTTP_ACCEPT' => 'application/json',
                    'HTTP_ORIGIN' => self::HUB,
                    'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
                ]);
                $this->assertNoCredentialsFor(self::HUB);
            }
        }
    }

    /** Pide el cuadro como lo hace el Hub: con la cookie de Aether y desde su origen. */
    private function card(string $origin = self::HUB): mixed
    {
        static::getContainer()->get('doctrine')->getManager()->clear();
        $this->client->request('GET', '/api/hub-card', server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_ORIGIN' => $origin]);

        return json_decode($this->content(), true);
    }

    /** @return array<string, mixed> */
    private function readCard(): array
    {
        $body = $this->card();
        self::assertResponseIsSuccessful();
        self::assertIsArray($body['data'] ?? null);
        self::assertSame(['label' => 'Abrir', 'path' => '/'], $body['data']['action'] ?? null);

        return $body['data'];
    }

    /**
     * Apunta un producto a mano. Si no se dice otra cosa, con el objetivo por encima del precio: toca comprarlo.
     *
     * @param array<string, mixed> $extra
     */
    private function track(string $name, int $price, array $extra = []): string
    {
        $product = $this->api('POST', '/products', ['name' => $name, 'priceMinor' => $price, 'targetPriceMinor' => $price + 500, ...$extra]);
        self::assertResponseStatusCodeSame(201);

        return $product['id'];
    }

    /** @return list<string> */
    private function signals(): array
    {
        $products = $this->api('GET', '/products');
        self::assertResponseIsSuccessful();

        return array_column(array_column($products, 'assessment'), 'signal');
    }

    /** Comprueba el montaje: estos, y solo estos, son los que la web enseña en «Para comprar hoy». */
    private function assertBuys(string ...$names): void
    {
        $products = $this->api('GET', '/products');
        self::assertResponseIsSuccessful();
        $buys = array_column(array_filter($products, static fn (array $p): bool => 'buy' === $p['assessment']['signal'] && !\in_array($p['status'], ['bought', 'discarded'], true)), 'name');
        self::assertEqualsCanonicalizing($names, $buys);
    }

    private function assertNothingToBuy(string $detail): void
    {
        $card = $this->readCard();
        self::assertSame(['Nada que comprar hoy', $detail], [$card['title'], $card['detail']]);
        self::assertSame([], $card['notes'] ?? []);
    }

    /**
     * El título y las notas son productos distintos, cada uno con su precio. El orden no lo fija la regla.
     *
     * @param array<string, array{int, string}> $prices
     * @param array<string, mixed>              $card
     */
    private function assertShows(array $prices, array $card): void
    {
        self::assertSame('Para comprar hoy', $card['label']);
        $expected = [];
        foreach ($prices as $name => [, $shown]) {
            $expected[] = "$name, $shown";
        }
        $lines = ["{$card['title']}, {$card['detail']}"];
        foreach ($card['notes'] as $note) {
            self::assertSame(['text'], array_keys($note));
            $lines[] = $note['text'];
        }
        self::assertSame($lines, array_values(array_unique($lines)));
        self::assertSame([], array_values(array_diff($lines, $expected)));
    }

    /** @param array<string, mixed> $card */
    private function assertLook(array $card): void
    {
        $look = $card['look'];
        self::assertContains(\count($look['background']), [1, 2]);
        self::assertTrue(array_is_list($look['background']));
        foreach ([...$look['background'], $look['ink'], $look['button'], $look['button_ink']] as $color) {
            self::assertMatchesRegularExpression('/^#[0-9a-f]{6}$/i', $color);
        }
        foreach ($look['background'] as $background) {
            self::assertGreaterThanOrEqual(4.5, $this->contrast($look['ink'], $background), "ink sobre $background");
        }
        self::assertGreaterThanOrEqual(4.5, $this->contrast($look['button_ink'], $look['button']), 'button_ink sobre button');

        // Relativa: ni otro servidor ni otro esquema.
        self::assertDoesNotMatchRegularExpression('~^([a-z][a-z0-9+.-]*:|//)~i', $look['art']);
        self::assertStringNotContainsString('..', $look['art']);
        self::assertFileExists(\dirname(__DIR__, 3).'/web/public/'.ltrim($look['art'], '/'));
    }

    /** Contraste de WCAG entre dos colores #rrggbb. */
    private function contrast(string $a, string $b): float
    {
        $luminance = static function (string $color): float {
            [$r, $g, $bl] = array_map(static function (string $hex): float {
                $c = hexdec($hex) / 255;

                return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            }, str_split(substr($color, 1), 2));

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $bl;
        };
        [$low, $high] = [min($luminance($a), $luminance($b)), max($luminance($a), $luminance($b))];

        return ($high + 0.05) / ($low + 0.05);
    }

    private function assertHubAllowed(): void
    {
        $headers = $this->client->getResponse()->headers;
        self::assertSame(self::HUB, $headers->get('Access-Control-Allow-Origin'));
        self::assertSame('true', $headers->get('Access-Control-Allow-Credentials'));
    }

    private function assertNoCredentialsFor(string $origin): void
    {
        $headers = $this->client->getResponse()->headers;
        $allowed = \in_array($headers->get('Access-Control-Allow-Origin'), [$origin, '*'], true)
            && 'true' === $headers->get('Access-Control-Allow-Credentials');
        self::assertFalse($allowed, "$origin no puede leer con credenciales");
    }
}
