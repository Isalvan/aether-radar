<?php

// @php-cs-fixer-ignore php_unit_method_casing Los nombres llevan el código de la regla tal cual.

namespace App\Tests\Functional;

use App\Tracking\RadarSweep;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Exception\RecoverableExceptionInterface;

/** Cada test que empieza por un código comprueba esa regla de «15 Comportamiento». */
final class AetherLoginTest extends AetherCase
{
    private const array CHAIR = ['name' => 'Silla', 'priceMinor' => 9000, 'targetPriceMinor' => 9500];

    protected function tearDown(): void
    {
        $this->useAuthMode(null);
        parent::tearDown();
    }

    // --- Quién entra

    public function testAETHER_ACCESO_1_UnaCuentaDeAetherEntraSinQueRadarLaDeDeAlta(): void
    {
        self::assertSame(['flowtConnected' => true, 'name' => 'Ana'], $this->sorted($this->open(self::ANA)));
        self::assertSame([], $this->api('GET', '/products'));
        self::assertResponseIsSuccessful();
        self::assertSame([self::ANA], $this->db()->fetchFirstColumn('SELECT id FROM account'));
    }

    public function testAETHER_ACCESO_2_AlQuitarElAccesoSeGuardanLosDatosYVuelvenConEl(): void
    {
        $this->open(self::ANA);
        $id = $this->api('POST', '/products', self::CHAIR)['id'];
        self::assertResponseStatusCodeSame(201);

        $this->aether->revoke(self::ANA, 'radar');
        $this->forgetCache();
        foreach (['/me', '/products', "/products/$id"] as $path) {
            $this->api('GET', $path);
            self::assertResponseStatusCodeSame(403, $path);
        }
        $this->api('DELETE', "/products/$id");
        self::assertResponseStatusCodeSame(403);
        self::assertSame([$id], $this->db()->fetchFirstColumn('SELECT id FROM product'));

        $this->aether->grant(self::ANA, 'radar');
        $this->forgetCache();
        $this->open(self::ANA);
        self::assertSame([$id], array_column($this->api('GET', '/products'), 'id'));
        self::assertSame(1, $this->accounts());
    }

    public function testAETHER_ACCESO_3_AlQuitarElAccesoConLaSesionAbiertaSeCortaEnSeguida(): void
    {
        $this->open(self::ANA);
        $id = $this->api('POST', '/products', self::CHAIR)['id'];
        self::assertResponseStatusCodeSame(201);
        $this->api('GET', '/products');
        self::assertResponseIsSuccessful();
        $before = $this->stored();

        $this->aether->revoke(self::ANA, 'radar');
        // Lo más que Radar puede recordar un acceso.
        sleep(2);
        foreach ([
            ['POST', '/products', self::CHAIR],
            ['PATCH', "/products/$id", ['name' => 'Cambiada']],
            ['POST', "/products/$id/prices", ['priceMinor' => 1]],
            ['DELETE', "/products/$id", null],
            ['GET', '/products', null],
            ['GET', "/products/$id", null],
        ] as [$method, $path, $body]) {
            $this->api($method, $path, $body);
            self::assertResponseStatusCodeSame(403, "$method $path");
        }
        self::assertSame($before, $this->stored());
    }

    public function testAETHER_ACCESO_3_AlQuitarFlowtLaSiguientePeticionYaNoLoDaPorConectado(): void
    {
        $this->open(self::ANA);
        self::assertSame([32000], array_column($this->api('GET', '/wallets'), 'balanceMinor'));

        // Sin que pase el tiempo: la conexión es recién emitida y las huchas se acaban de leer.
        $this->aether->revoke(self::ANA, 'flowt');
        $me = $this->api('GET', '/me');
        self::assertResponseIsSuccessful();
        self::assertFalse($me['flowtConnected'], 'Sin Flowt no puede seguir conectado.');
        self::assertSame([], $this->api('GET', '/wallets'));
        self::assertResponseIsSuccessful();

        $this->aether->grant(self::ANA, 'flowt');
        self::assertTrue($this->api('GET', '/me')['flowtConnected']);
        self::assertSame([32000], array_column($this->api('GET', '/wallets'), 'balanceMinor'));
    }

    public function testAETHER_ACCESO_3_AlQuitarFlowtLaSiguientePeticionDeHuchasNoDaSaldos(): void
    {
        $this->open(self::ANA);
        self::assertSame([32000], array_column($this->api('GET', '/wallets'), 'balanceMinor'));

        $this->aether->revoke(self::ANA, 'flowt');
        $this->api('GET', '/wallets');
        // Vale una lista vacía o el aviso de que Flowt no está; lo que no vale es ningún saldo.
        self::assertContains($this->client->getResponse()->getStatusCode(), [200, 424]);
        self::assertStringNotContainsString('balanceMinor', $this->content(), 'Sin Flowt no se da ningún saldo.');

        $this->aether->grant(self::ANA, 'flowt');
        self::assertTrue($this->api('GET', '/me')['flowtConnected']);
        self::assertSame([32000], array_column($this->api('GET', '/wallets'), 'balanceMinor'));
    }

    public function testRADAR_LOGIN_2_SinAccesoARadarNoSeEntraYSeExplica(): void
    {
        $this->aether->revoke(self::ANA, 'radar');
        $this->enter(self::ANA);
        foreach (['/me', '/products', '/wallets', '/alerts'] as $path) {
            $problem = $this->api('GET', $path);
            self::assertResponseStatusCodeSame(403, $path);
            self::assertStringContainsString('no tiene acceso', $problem['detail'] ?? '', $path);
        }
        $this->api('POST', '/products', self::CHAIR);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->accounts());
    }

    public function testRADAR_LOGIN_5_UnTokenDeAntesNoAbreNada(): void
    {
        static::ensureKernelShutdown();
        $this->useAuthMode('token');
        parent::setUp();
        $command = new CommandTester((new Application($this->client->getKernel()))->find('radar:account'));
        $command->execute(['name' => 'Ana']);
        preg_match('/radar_[\w-]{20,}/', $command->getDisplay(), $match);
        $token = $match[0] ?? self::fail('radar:account no ha escrito ningún token.');
        self::assertSame('token', $this->api('GET', '/config')['authMode']);
        self::assertSame('Ana', $this->api('GET', '/me', bearer: $token)['name'], 'En una instalación propia el token sigue valiendo.');

        static::ensureKernelShutdown();
        $this->useAuthMode(null);
        $this->client = static::createClient(server: ['HTTP_HOST' => 'radar.aether.test', 'HTTPS' => 'on']);
        $this->client->disableReboot();
        static::getContainer()->set('app.aether_client', $this->aether->client());
        self::assertSame('aether', $this->api('GET', '/config')['authMode']);
        foreach (['/me', '/products', '/wallets', '/alerts'] as $path) {
            $this->api('GET', $path, bearer: $token);
            self::assertResponseStatusCodeSame(401, $path);
        }
        $this->api('POST', '/products', self::CHAIR, bearer: $token);
        self::assertResponseStatusCodeSame(401);
        self::assertSame(0, (int) $this->db()->fetchOne('SELECT count(*) FROM product'));
    }

    public function testRADAR_LOGIN_7_NadieVeNiTocaLoDeOtro(): void
    {
        $this->open(self::ANA);
        $id = $this->api('POST', '/products', self::CHAIR)['id'];
        self::assertResponseStatusCodeSame(201);
        self::assertSame(['Caprichos de Ana'], array_column($this->api('GET', '/wallets'), 'name'));

        self::assertSame('Eva', $this->open(self::EVA)['name']);
        self::assertSame(['Caprichos de Eva'], array_column($this->api('GET', '/wallets'), 'name'));
        foreach (['/products', "/products/$id/prices", '/alerts'] as $path) {
            self::assertSame([], $this->api('GET', $path), $path);
        }
        foreach ([['GET', ''], ['DELETE', ''], ['POST', '/buy'], ['POST', '/discard'], ['POST', '/resume'], ['POST', '/check']] as [$method, $action]) {
            $this->api($method, "/products/$id$action", 'POST' === $method ? [] : null);
            self::assertResponseStatusCodeSame(404, "$method $action");
        }
        $this->api('PATCH', "/products/$id", ['name' => 'Robada']);
        self::assertResponseStatusCodeSame(404);
        $this->api('POST', "/products/$id/prices", ['priceMinor' => 1]);
        self::assertResponseStatusCodeSame(404);
        $this->api('POST', '/alerts/read');
        self::assertResponseIsSuccessful();

        $this->open(self::ANA);
        $product = $this->api('GET', "/products/$id");
        self::assertSame(['Silla', 9000, 'ready'], [$product['name'], $product['currentPriceMinor'], $product['status']]);
        $alerts = $this->api('GET', '/alerts');
        self::assertCount(1, $alerts);
        self::assertNull($alerts[0]['readAt']);
        self::assertSame(2, $this->accounts());
    }

    // --- La conexión con Flowt

    public function testAETHER_CONEXIONES_1_FlowtSeConectaSoloYSoloParaLeer(): void
    {
        $this->enter(self::ANA);
        self::assertSame(0, $this->accounts());
        self::assertTrue($this->api('GET', '/me')['flowtConnected']);

        $csrf = $this->aether->requests(FakeAether::CSRF);
        self::assertCount(1, $csrf);
        self::assertArrayHasKey(FakeAether::SESSION, $csrf[0]['cookies']);
        $created = $this->aether->requests(FakeAether::CREATE_TOKEN);
        self::assertCount(1, $created);
        self::assertEquals(['application' => 'flowt', 'name' => 'Aether Radar', 'write' => false, 'expires_in_days' => 90], $created[0]['json']);
        self::assertFalse($created[0]['json']['write']);
        self::assertSame(FakeAether::RADAR, $created[0]['headers']['origin'] ?? null);
        self::assertMatchesRegularExpression('/^xsrf-\d+=$/', $created[0]['headers']['x-xsrf-token'] ?? '', 'El valor de la cookie va decodificado.');
        self::assertArrayHasKey(FakeAether::SESSION, $created[0]['cookies']);

        $wallets = $this->api('GET', '/wallets');
        self::assertResponseIsSuccessful();
        self::assertSame([['id' => 'w1', 'name' => 'Caprichos de Ana', 'balanceMinor' => 32000]], $wallets);
    }

    public function testAETHER_CONEXIONES_1_NoSeVuelveAConectarSiLaConexionVale(): void
    {
        $this->aether->tokensLast('+40 days');
        $this->open(self::ANA);
        for ($i = 0; $i < 3; ++$i) {
            $this->forgetCache();
            self::assertTrue($this->api('GET', '/me')['flowtConnected']);
        }
        self::assertCount(1, $this->aether->requests(FakeAether::CREATE_TOKEN));
        self::assertCount(0, $this->aether->requests(FakeAether::DELETE_TOKEN));
    }

    public function testAETHER_CONEXIONES_1_SeRenuevaAntesDeCaducarYBorraLaAnterior(): void
    {
        $this->aether->tokensLast('+20 days');
        $this->open(self::ANA);
        [$old] = $this->aether->liveTokenIds();

        $this->aether->tokensLast('+90 days');
        $this->forgetCache();
        self::assertTrue($this->api('GET', '/me')['flowtConnected']);

        self::assertCount(2, $this->aether->requests(FakeAether::CREATE_TOKEN));
        self::assertSame(["/api/v1/account/mcp-tokens/$old"], array_column($this->aether->requests(FakeAether::DELETE_TOKEN), 'path'));
        self::assertCount(1, $this->aether->liveTokenIds());
        self::assertNotContains($old, $this->aether->liveTokenIds());
        $this->forgetCache();
        self::assertSame([32000], array_column($this->api('GET', '/wallets'), 'balanceMinor'));
        self::assertSame($this->aether->secrets()[0], $this->lastFlowtCall());
    }

    /** @return iterable<string, array{string, int}> */
    public static function connectionFailures(): iterable
    {
        yield 'demasiados tokens' => [FakeAether::CREATE_TOKEN, 422];
        yield 'Aether falla al crearlo' => [FakeAether::CREATE_TOKEN, 500];
        yield 'Aether no responde al crearlo' => [FakeAether::CREATE_TOKEN, 0];
        yield 'Aether no responde al pedir la cookie XSRF' => [FakeAether::CSRF, 0];
        yield 'Aether falla al pedir la cookie XSRF' => [FakeAether::CSRF, 500];
    }

    #[DataProvider('connectionFailures')]
    public function testAETHER_CONEXIONES_1_SiNoSePuedeConectarSeEntraIgual(string $call, int $status): void
    {
        $this->aether->fail($call, $status);
        $this->enter(self::ANA);
        $me = $this->api('GET', '/me');
        self::assertResponseIsSuccessful();
        self::assertFalse($me['flowtConnected']);
        self::assertSame([], $this->api('GET', '/wallets'));
        self::assertResponseIsSuccessful();
        self::assertSame('ready', $this->api('POST', '/products', self::CHAIR)['status']);

        $this->aether->recover();
        $this->forgetCache();
        self::assertTrue($this->api('GET', '/me')['flowtConnected'], 'Se conecta solo en cuanto se puede.');
    }

    #[DataProvider('connectionFailures')]
    public function testAETHER_CONEXIONES_1_SiNoSePuedeRenovarSigueLaAnterior(string $call, int $status): void
    {
        $this->aether->tokensLast('+20 days');
        $this->open(self::ANA);
        $old = $this->aether->liveTokenIds();

        $this->aether->fail($call, $status);
        $this->forgetCache();
        $me = $this->api('GET', '/me');
        self::assertResponseIsSuccessful();
        self::assertTrue($me['flowtConnected']);
        self::assertSame($old, $this->aether->liveTokenIds(), 'La anterior no se borra hasta tener otra.');
        self::assertSame([32000], array_column($this->api('GET', '/wallets'), 'balanceMinor'));
    }

    public function testAETHER_CONEXIONES_1_UnaConexionCaducadaQueNoSeRenuevaYaNoCuenta(): void
    {
        $this->aether->tokensLast('-1 day');
        $this->open(self::ANA);
        $this->aether->fail(FakeAether::CREATE_TOKEN, 422);
        $this->forgetCache();
        self::assertFalse($this->api('GET', '/me')['flowtConnected']);
        self::assertResponseIsSuccessful();
    }

    public function testAETHER_CONEXIONES_1_SiNoSePuedeBorrarLaAnteriorSeUsaLaNueva(): void
    {
        $this->aether->tokensLast('+20 days');
        $this->open(self::ANA);
        $old = $this->aether->secrets()[0];

        $this->aether->tokensLast('+90 days');
        $this->aether->fail(FakeAether::DELETE_TOKEN);
        $this->forgetCache();
        self::assertTrue($this->api('GET', '/me')['flowtConnected']);
        self::assertResponseIsSuccessful();
        $this->api('GET', '/wallets');
        self::assertResponseIsSuccessful();
        self::assertNotSame($old, $this->lastFlowtCall());
    }

    public function testAETHER_CONEXIONES_1_SinFlowtRadarFuncionaSinHuchas(): void
    {
        $this->aether->revoke(self::ANA, 'flowt');
        self::assertFalse($this->open(self::ANA)['flowtConnected']);
        self::assertSame([], $this->api('GET', '/wallets'));
        self::assertResponseIsSuccessful();
        self::assertSame('ready', $this->api('POST', '/products', self::CHAIR)['status']);
        self::assertCount(1, $this->api('GET', '/alerts'));

        $this->aether->grant(self::ANA, 'flowt');
        $this->forgetCache();
        self::assertTrue($this->api('GET', '/me')['flowtConnected']);
        self::assertSame([32000], array_column($this->api('GET', '/wallets'), 'balanceMinor'));
    }

    public function testAETHER_CONEXIONES_1_SiSePierdeFlowtSeDesconectaYAlRecuperarloVuelveSolo(): void
    {
        $this->aether->tokensLast('+20 days');
        $this->open(self::ANA);
        self::assertSame([32000], array_column($this->api('GET', '/wallets'), 'balanceMinor'));

        $this->aether->revoke(self::ANA, 'flowt');
        $this->forgetCache();
        $flowt = \count($this->aether->flowtCalls());
        self::assertFalse($this->api('GET', '/me')['flowtConnected']);
        self::assertSame([], $this->api('GET', '/wallets'));
        self::assertResponseIsSuccessful();
        self::assertCount($flowt, $this->aether->flowtCalls(), 'Sin token guardado no hay con qué llamar a Flowt.');
        self::assertNull($this->db()->fetchOne('SELECT flowt_token FROM account'));
        self::assertSame('ready', $this->api('POST', '/products', self::CHAIR)['status']);

        $this->aether->grant(self::ANA, 'flowt');
        $this->forgetCache();
        self::assertTrue($this->api('GET', '/me')['flowtConnected']);
        self::assertSame([32000], array_column($this->api('GET', '/wallets'), 'balanceMinor'));
    }

    public function testAETHER_CONEXIONES_1_SiFlowtNoRespondeSeEntraIgualYNoSeCambiaLaConexion(): void
    {
        $this->aether->failFlowt();
        $this->open(self::ANA);
        $this->api('GET', '/wallets');
        self::assertResponseStatusCodeSame(424);
        self::assertSame('ready', $this->api('POST', '/products', self::CHAIR)['status']);
        self::assertCount(1, $this->aether->requests(FakeAether::CREATE_TOKEN), 'Que Flowt esté caído no es que rechace el token.');

        $this->aether->recover();
        $this->forgetCache();
        self::assertSame([32000], array_column($this->api('GET', '/wallets'), 'balanceMinor'));
    }

    public function testAETHER_CONEXIONES_1_SiFlowtRechazaElTokenSeVuelveAConectar(): void
    {
        $this->open(self::ANA);
        $this->aether->forgetTokens();
        $this->forgetCache();

        self::assertSame([32000], array_column($this->api('GET', '/wallets'), 'balanceMinor'));
        self::assertResponseIsSuccessful();
        self::assertCount(2, $this->aether->requests(FakeAether::CREATE_TOKEN));

        $this->forgetCache();
        self::assertSame([32000], array_column($this->api('GET', '/wallets'), 'balanceMinor'));
        self::assertCount(2, $this->aether->requests(FakeAether::CREATE_TOKEN), 'La conexión nueva queda guardada.');
    }

    /** @return iterable<string, array{int}> */
    public static function rejections(): iterable
    {
        yield '401' => [401];
        yield '403' => [403];
    }

    #[DataProvider('rejections')]
    public function testAETHER_CONEXIONES_1_SiFlowtLoRechazaSiempreSoloSeReintentaUnaVez(int $status): void
    {
        $this->open(self::ANA);
        $this->aether->failFlowt($status);
        $before = \count($this->aether->flowtCalls());
        $this->forgetCache();

        $this->api('GET', '/wallets');
        self::assertResponseStatusCodeSame(424);
        self::assertSame(2, \count($this->aether->flowtCalls()) - $before);
        self::assertCount(2, $this->aether->requests(FakeAether::CREATE_TOKEN));
        $this->api('GET', '/products');
        self::assertResponseIsSuccessful();
    }

    public function testElTokenDeFlowtNiSaleNiSeGuardaEnClaro(): void
    {
        $this->open(self::ANA);
        $this->api('POST', '/products', [...self::CHAIR, 'walletId' => 'w1']);
        self::assertResponseStatusCodeSame(201);
        [$secret] = $this->aether->secrets();
        [, $plain] = explode('|', $secret);

        foreach (['/config', '/me', '/wallets', '/products', '/alerts'] as $path) {
            $this->forgetCache();
            $this->api('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertStringNotContainsString($plain, $this->content().$this->client->getResponse()->headers, $path);
        }
        self::assertContains($secret, $this->aether->flowtCalls(), 'Radar sí lo usa.');
        $row = (string) $this->db()->fetchOne('SELECT row_to_json(account)::text FROM account');
        self::assertStringContainsString(self::ANA, $row);
        self::assertStringNotContainsString($plain, $row);
        self::assertStringNotContainsString(base64_encode($secret), $row);
    }

    public function testConAetherNoSePuedeConectarFlowtAMano(): void
    {
        $this->open(self::ANA);
        $this->api('PUT', '/flowt-connection', ['token' => 'x']);
        self::assertResponseStatusCodeSame(404);
        $this->api('DELETE', '/flowt-connection');
        self::assertResponseStatusCodeSame(404);
        self::assertTrue($this->api('GET', '/me')['flowtConnected']);
    }

    // --- Sin nadie delante

    public function testRADAR_LOGIN_6_SinSesionSeSiguenLeyendoLosPreciosCadaDia(): void
    {
        $this->open(self::ANA);
        $id = $this->api('POST', '/products', ['url' => 'https://tienda.test/cascos'])['id'];
        self::assertResponseStatusCodeSame(201);
        $this->queue()->reset();
        $this->leave();
        $requests = \count($this->aether->requests());
        $this->shopSells('99.90');

        for ($day = 1; $day <= 3; ++$day) {
            static::getContainer()->get(RadarSweep::class)->queueDueChecks();
            self::assertSame(1, $this->work(), "Día $day");
            self::assertSame($day, (int) $this->db()->fetchOne('SELECT count(*) FROM price_reading WHERE product_id = ?', [$id]));
            static::getContainer()->get(RadarSweep::class)->queueDueChecks();
            self::assertSame(0, $this->work(), 'El mismo día no se repite.');
            $this->db()->executeStatement("UPDATE product SET next_check_at = next_check_at - interval '1 day', last_checked_at = last_checked_at - interval '1 day'");
        }
        self::assertSame(9990, (int) $this->db()->fetchOne('SELECT current_price_minor FROM product'));
        $this->assertOnlyAccessAsked($requests);
    }

    public function testRADAR_LOGIN_6_SinSesionSeMiranLasHuchasYSeAvisa(): void
    {
        $this->aether->setEuros(self::ANA, 50);
        $this->open(self::ANA);
        $product = $this->api('POST', '/products', [...self::CHAIR, 'walletId' => 'w1']);
        self::assertSame('wait_money', $product['assessment']['signal']);
        $this->leave();
        $requests = \count($this->aether->requests());

        $this->aether->setEuros(self::ANA, 100);
        $this->forgetCache();
        static::getContainer()->get(RadarSweep::class)->reviewOpen();
        self::assertSame('ready', $this->db()->fetchOne('SELECT status FROM product'));
        self::assertSame(1, (int) $this->db()->fetchOne('SELECT count(*) FROM alert'));
        $this->assertOnlyAccessAsked($requests);

        $this->open(self::ANA);
        self::assertSame(['Silla'], array_column(array_column($this->api('GET', '/alerts'), 'product'), 'name'));
    }

    public function testRADAR_LOGIN_6_SinSesionYConFlowtCaidoSeSigueRevisando(): void
    {
        $this->open(self::ANA);
        $this->api('POST', '/products', [...self::CHAIR, 'walletId' => 'w1', 'priceMinor' => 9900]);
        $this->leave();
        $this->forgetCache();

        foreach ([0, 401] as $status) {
            $this->aether->failFlowt($status);
            static::getContainer()->get(RadarSweep::class)->reviewOpen();
        }
        self::assertSame('watching', $this->db()->fetchOne('SELECT status FROM product'));
    }

    // --- Sin acceso, tampoco por detrás

    public function testAETHER_ACCESO_5_SinAccesoNoSeMiraElPrecioYAlDevolverloSigue(): void
    {
        $this->open(self::ANA);
        $this->api('POST', '/products', ['url' => 'https://tienda.test/cascos', 'targetPriceMinor' => 10000]);
        self::assertResponseStatusCodeSame(201);
        $this->queue()->reset();
        $this->leave();
        $this->aether->revoke(self::ANA, 'radar');
        $this->forgetCache();
        $shop = $this->shopSells('99.90');
        $before = $this->stored();

        static::getContainer()->get(RadarSweep::class)->queueDueChecks();
        $this->work();
        self::assertSame(0, $shop->getRequestsCount());
        self::assertSame($before, $this->stored());
        $this->assertPostponedAtMostAnHour();

        $this->aether->grant(self::ANA, 'radar');
        $this->forgetCache();
        $this->anHourGoesBy();
        static::getContainer()->get(RadarSweep::class)->queueDueChecks();
        self::assertSame(1, $this->work());
        self::assertSame(1, $shop->getRequestsCount());
        self::assertSame(9990, (int) $this->db()->fetchOne('SELECT current_price_minor FROM product'));
        self::assertSame(1, (int) $this->db()->fetchOne('SELECT count(*) FROM price_reading'));
        self::assertSame(1, (int) $this->db()->fetchOne('SELECT count(*) FROM alert'));
    }

    public function testAETHER_ACCESO_5_LoQueYaEstabaEnColaTampocoVisitaLaTienda(): void
    {
        $this->open(self::ANA);
        $this->api('POST', '/products', ['url' => 'https://tienda.test/cascos']);
        self::assertResponseStatusCodeSame(201);
        $this->queue()->reset();
        $shop = $this->shopSells('99.90');
        static::getContainer()->get(RadarSweep::class)->queueDueChecks();

        $this->leave();
        $this->aether->revoke(self::ANA, 'radar');
        $this->forgetCache();
        $before = $this->stored();
        self::assertSame(1, $this->work());
        self::assertSame(0, $shop->getRequestsCount());
        self::assertSame($before, $this->stored());
        $this->assertPostponedAtMostAnHour();
    }

    public function testAETHER_ACCESO_5_SinAccesoNoSeMiranLasHuchasNiSeAvisa(): void
    {
        $this->aether->setEuros(self::ANA, 50);
        $this->open(self::ANA);
        $product = $this->api('POST', '/products', [...self::CHAIR, 'walletId' => 'w1']);
        self::assertSame('wait_money', $product['assessment']['signal']);
        $this->leave();
        $this->aether->setEuros(self::ANA, 100);
        $this->aether->revoke(self::ANA, 'radar');
        $this->forgetCache();
        $flowt = \count($this->aether->flowtCalls());
        $before = $this->stored();

        static::getContainer()->get(RadarSweep::class)->reviewOpen();
        self::assertCount($flowt, $this->aether->flowtCalls());
        self::assertSame($before, $this->stored());

        $this->aether->grant(self::ANA, 'radar');
        $this->forgetCache();
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        static::getContainer()->get(RadarSweep::class)->reviewOpen();
        self::assertSame('ready', $this->db()->fetchOne('SELECT status FROM product'));
        self::assertSame(1, (int) $this->db()->fetchOne('SELECT count(*) FROM alert'));
    }

    public function testAETHER_ACCESO_5_ConAetherCaidoNoSeVisitaLaTiendaNiSePierdeElProducto(): void
    {
        $this->open(self::ANA);
        $this->api('POST', '/products', ['url' => 'https://tienda.test/cascos']);
        self::assertResponseStatusCodeSame(201);
        $this->queue()->reset();
        $this->leave();
        $this->aether->failAll();
        $this->forgetCache();
        $shop = $this->shopSells('99.90');
        $before = $this->stored();

        static::getContainer()->get(RadarSweep::class)->queueDueChecks();
        try {
            $this->work();
        } catch (RecoverableExceptionInterface) {
            // Pedirle a la cola que lo reintente también es dejarlo para más tarde.
        }
        self::assertSame(0, $shop->getRequestsCount());
        self::assertSame($before, $this->stored());
        self::assertNull($this->db()->fetchOne('SELECT last_error FROM product'));

        $this->aether->recover();
        $this->forgetCache();
        $this->db()->executeStatement("UPDATE product SET next_check_at = next_check_at - interval '1 day'");
        static::getContainer()->get(RadarSweep::class)->queueDueChecks();
        self::assertSame(1, $this->work());
        self::assertSame(1, (int) $this->db()->fetchOne('SELECT count(*) FROM price_reading'));
    }

    public function testAETHER_ACCESO_5_QuitarleElAccesoAUnaCuentaNoParaLoDeLasDemas(): void
    {
        foreach ([self::ANA, self::EVA] as $user) {
            $this->open($user);
            $this->api('POST', '/products', ['url' => 'https://tienda.test/cascos']);
            self::assertResponseStatusCodeSame(201);
        }
        $this->queue()->reset();
        $this->leave();
        $this->aether->revoke(self::ANA, 'radar');
        $this->forgetCache();
        $shop = $this->shopSells('99.90');

        static::getContainer()->get(RadarSweep::class)->queueDueChecks();
        $this->work();
        self::assertSame(1, $shop->getRequestsCount());
        self::assertSame([self::EVA], $this->db()->fetchFirstColumn('SELECT p.owner_id FROM product p JOIN price_reading r ON r.product_id = p.id'));
    }

    // --- La demo

    public function testAETHER_DEMO_1_LaDemoNoTocaElServidor(): void
    {
        foreach ([null, FakeAether::RADAR] as $origin) {
            $this->api('POST', '/demo', origin: $origin);
            self::assertResponseStatusCodeSame(404);
        }
        self::assertSame(0, $this->accounts());

        $this->open(self::ANA);
        $this->api('POST', '/demo');
        self::assertResponseStatusCodeSame(404);
        self::assertSame([self::ANA], $this->db()->fetchFirstColumn('SELECT id FROM account'));
        self::assertSame(0, (int) $this->db()->fetchOne('SELECT count(*) FROM product'));
    }

    // --- La sesión

    public function testSinCookieOConUnaQueNoValeNoSeVeNada(): void
    {
        $paths = ['/me', '/products', '/wallets', '/alerts'];
        foreach ($paths as $path) {
            $this->api('GET', $path);
            self::assertResponseStatusCodeSame(401, $path);
        }
        $this->api('POST', '/products', self::CHAIR);
        self::assertResponseStatusCodeSame(401);

        $this->useCookie('inventada');
        foreach ($paths as $path) {
            $this->api('GET', $path);
            self::assertResponseStatusCodeSame(401, $path);
        }
        self::assertSame(0, $this->accounts());
    }

    public function testUnaSesionCerradaEnAetherDejaDeValer(): void
    {
        $this->open(self::ANA);
        $this->aether->closeSessions();
        $this->forgetCache();
        $this->api('GET', '/products');
        self::assertResponseStatusCodeSame(401);
    }

    /** @return iterable<string, array{string, int}> */
    public static function outages(): iterable
    {
        yield 'no responde al preguntar quién es' => [FakeAether::ME, 0];
        yield 'falla al preguntar quién es' => [FakeAether::ME, 502];
        yield 'no responde al preguntar por el acceso' => [FakeAether::ACCESS, 0];
        foreach ([401, 403, 404, 502] as $status) {
            yield "responde $status al preguntar por el acceso" => [FakeAether::ACCESS, $status];
        }
    }

    #[DataProvider('outages')]
    public function testSiAetherNoRespondeEsUn503YNoUnCierreDeSesion(string $call, int $status): void
    {
        $this->open(self::ANA);
        $this->aether->fail($call, $status);
        $this->forgetCache();
        foreach (['/me', '/products'] as $path) {
            $this->api('GET', $path);
            self::assertResponseStatusCodeSame(503, $path);
        }
        $this->api('POST', '/products', self::CHAIR);
        self::assertResponseStatusCodeSame(503);
        self::assertSame(0, (int) $this->db()->fetchOne('SELECT count(*) FROM product'));

        $this->aether->recover();
        $this->forgetCache();
        $this->api('GET', '/products');
        self::assertResponseIsSuccessful();
    }

    public function testAAetherSoloSeLeMandaSuCookieDeSesion(): void
    {
        $cookie = $this->aether->login(self::ANA);
        $this->useCookie($cookie);
        $this->client->getCookieJar()->set(new Cookie('otra', 'privada', null, '/', 'radar.aether.test', true));
        $this->api('GET', '/products');
        self::assertResponseIsSuccessful();

        self::assertNotEmpty($this->aether->requests(FakeAether::ME));
        self::assertSame([FakeAether::SESSION], array_keys($this->aether->requests(FakeAether::ME)[0]['cookies']));
        $access = $this->aether->requests(FakeAether::ACCESS);
        self::assertNotEmpty($access);
        self::assertSame('/api/v1/applications/radar/access/'.self::ANA, $access[0]['path']);
        self::assertSame([], $access[0]['cookies'], 'El acceso se pregunta sin cookie.');
        self::assertSame($cookie, $this->aether->requests(FakeAether::ME)[0]['cookies'][FakeAether::SESSION]);
    }

    public function testLasCookiesNuevasDeAetherLleganAlNavegador(): void
    {
        $cookie = $this->aether->login(self::ANA);
        $this->useCookie($cookie);
        $this->api('GET', '/products');
        self::assertResponseIsSuccessful();

        $names = [];
        foreach ($this->client->getResponse()->headers->getCookies() as $received) {
            $names[] = $received->getName();
            self::assertSame('.aether.test', '.'.ltrim((string) $received->getDomain(), '.'), 'Sin el dominio dejaría de ser la misma sesión en las demás apps.');
            self::assertSame(FakeAether::SESSION === $received->getName(), $received->isHttpOnly());
        }
        sort($names);
        self::assertSame(['XSRF-TOKEN', FakeAether::SESSION], $names);
        $jar = $this->client->getCookieJar();
        self::assertNotSame($cookie, $jar->get(FakeAether::SESSION, '/', 'radar.aether.test')?->getValue());
        self::assertMatchesRegularExpression('/^xsrf-\d+=$/', $jar->get('XSRF-TOKEN', '/', 'radar.aether.test')?->getValue() ?? '');

        $this->forgetCache();
        $this->api('GET', '/products');
        self::assertResponseIsSuccessful();
    }

    // --- Escribir desde otra web

    /** @return iterable<string, array{?string}> */
    public static function foreignOrigins(): iterable
    {
        yield 'sin Origin' => [null];
        yield 'Origin opaco' => ['null'];
        yield 'otra web' => ['https://malo.test'];
        yield 'otra app de Aether' => ['https://hub.aether.test'];
        yield 'uno que empieza igual' => ['https://radar.aether.test.malo.test'];
        yield 'sin cifrar' => ['http://radar.aether.test'];
        yield 'otro puerto' => ['https://radar.aether.test:8443'];
    }

    #[DataProvider('foreignOrigins')]
    public function testSoloSeEscribeDesdeRadar(?string $origin): void
    {
        $this->open(self::ANA);
        $id = $this->api('POST', '/products', self::CHAIR)['id'];
        self::assertResponseStatusCodeSame(201);

        foreach ([
            ['POST', '/products', self::CHAIR],
            ['PATCH', "/products/$id", ['name' => 'Cambiada']],
            ['POST', "/products/$id/prices", ['priceMinor' => 1]],
            ['POST', "/products/$id/buy", []],
            ['POST', "/products/$id/discard", null],
            ['POST', '/alerts/read', null],
            ['DELETE', "/products/$id", null],
        ] as [$method, $path, $body]) {
            $this->api($method, $path, $body, $origin);
            self::assertResponseStatusCodeSame(403, "$method $path");
        }
        self::assertSame([['Silla', 9000, 'ready']], $this->db()->fetchAllNumeric('SELECT name, current_price_minor, status FROM product'));
        self::assertNull($this->api('GET', '/alerts')[0]['readAt']);

        $this->api('DELETE', "/products/$id");
        self::assertResponseStatusCodeSame(204);
    }

    // --- La configuración de la web

    public function testLaConfiguracionEsPublica(): void
    {
        $expected = [
            'aetherApiUrl' => 'https://api.aether.test',
            'aetherHubUrl' => 'https://hub.aether.test',
            'aetherXsrfCookie' => 'XSRF-TOKEN',
            'authMode' => 'aether',
            'publicUrl' => 'https://radar.aether.test',
        ];
        self::assertSame($expected, $this->sorted($this->api('GET', '/config')));
        self::assertResponseIsSuccessful();

        $this->useCookie('inventada');
        self::assertSame($expected, $this->sorted($this->api('GET', '/config')));
        self::assertResponseIsSuccessful();

        $this->aether->revoke(self::ANA, 'radar');
        $this->enter(self::ANA);
        self::assertSame($expected, $this->sorted($this->api('GET', '/config')));
        self::assertResponseIsSuccessful();

        $this->aether->failAll();
        $this->forgetCache();
        self::assertSame($expected, $this->sorted($this->api('GET', '/config')));
        self::assertResponseIsSuccessful();
    }

    private function leave(): void
    {
        $this->client->getCookieJar()->clear();
        $this->aether->closeSessions();
    }

    private function assertOnlyAccessAsked(int $since): void
    {
        foreach (\array_slice($this->aether->requests(), $since) as $request) {
            self::assertContains($request['call'], [FakeAether::ACCESS, FakeAether::FLOWT_ACCESS], 'Sin sesión solo se pregunta por el acceso.');
            self::assertSame([], $request['cookies']);
        }
    }

    /** Todo lo guardado menos cuándo toca volver a mirar. */
    private function stored(): string
    {
        return (string) $this->db()->fetchOne(<<<'SQL'
            SELECT json_build_array(
                (SELECT jsonb_agg(to_jsonb(a) ORDER BY a.id) FROM account a),
                (SELECT jsonb_agg(to_jsonb(p) - 'next_check_at' ORDER BY p.id) FROM product p),
                (SELECT jsonb_agg(to_jsonb(r) ORDER BY r.id) FROM price_reading r),
                (SELECT jsonb_agg(to_jsonb(l) ORDER BY l.id) FROM alert l)
            )::text
            SQL);
    }

    private function assertPostponedAtMostAnHour(): void
    {
        $next = $this->db()->fetchOne('SELECT next_check_at FROM product');
        self::assertNotNull($next, 'Sigue pendiente de mirarse.');
        self::assertLessThanOrEqual(new \DateTimeImmutable('+61 minutes'), new \DateTimeImmutable($next));
    }

    private function anHourGoesBy(): void
    {
        $this->db()->executeStatement("UPDATE product SET next_check_at = next_check_at - interval '1 hour'");
    }

    private function lastFlowtCall(): string
    {
        $calls = $this->aether->flowtCalls();
        self::assertNotEmpty($calls);

        return $calls[array_key_last($calls)];
    }

    /** @return array<mixed> */
    private function sorted(mixed $data): array
    {
        self::assertIsArray($data);
        ksort($data);

        return $data;
    }

    /** Null deja el modo de los tests. */
    private function useAuthMode(?string $mode): void
    {
        static $before = null;
        $before ??= [$_ENV['AUTH_MODE'] ?? null, $_SERVER['AUTH_MODE'] ?? null];
        [$env, $server] = null === $mode ? $before : [$mode, $mode];
        if (null === $env) {
            unset($_ENV['AUTH_MODE']);
        } else {
            $_ENV['AUTH_MODE'] = $env;
        }
        if (null === $server) {
            unset($_SERVER['AUTH_MODE']);
        } else {
            $_SERVER['AUTH_MODE'] = $server;
        }
    }
}
