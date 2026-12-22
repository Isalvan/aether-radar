<?php

namespace App\Tests\Unit;

use App\Tracking\PageFetcher;
use App\Tracking\PriceUnavailable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class PageFetcherTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function forbidden(): iterable
    {
        yield 'local' => ['http://127.0.0.1/'];
        yield 'IPv6 local' => ['http://[::1]/'];
        yield 'metadatos de la nube' => ['http://169.254.169.254/latest/meta-data'];
        yield 'red privada' => ['http://10.0.0.5/'];
        yield 'nombre que apunta a local' => ['http://localhost/'];
        yield 'otro puerto' => ['https://example.com:5432/'];
        yield 'archivo' => ['file:///etc/passwd'];
        yield 'con credenciales' => ['https://a:b@example.com/'];
    }

    #[DataProvider('forbidden')]
    public function testNoVisitaDireccionesInternas(string $url): void
    {
        $this->expectException(PriceUnavailable::class);
        (new PageFetcher(new NoPrivateNetworkHttpClient(HttpClient::create(['timeout' => 1]))))->fetch($url);
    }

    public function testSigueRedireccionesNormales(): void
    {
        $client = new MockHttpClient([
            new MockResponse('', ['http_code' => 301, 'response_headers' => ['Location: /ficha']]),
            static function (string $method, string $url): MockResponse {
                self::assertSame('https://tienda.test/ficha', $url);

                return new MockResponse('hola');
            },
        ]);
        self::assertSame('hola', (new PageFetcher($client))->fetch('https://tienda.test/x'));
    }

    /** @return iterable<string, array{string}> */
    public static function badRedirects(): iterable
    {
        yield 'otro puerto' => ['http://example.com:5432/'];
        yield 'con contraseña' => ['http://:b@example.com/'];
        yield 'archivo' => ['file:///etc/passwd'];
    }

    #[DataProvider('badRedirects')]
    public function testUnaRedireccionNoSeSaltaLasReglas(string $target): void
    {
        $client = new MockHttpClient([new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: '.$target]]), new MockResponse('secreto')]);
        $this->expectExceptionMessage('no se puede vigilar');
        (new PageFetcher($client))->fetch('https://tienda.test/x');
    }

    public function testNoDaVueltasSinFin(): void
    {
        $client = new MockHttpClient(static fn (): MockResponse => new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: /x']]));
        try {
            (new PageFetcher($client))->fetch('https://tienda.test/x');
            self::fail('Debía rendirse.');
        } catch (PriceUnavailable) {
            self::assertSame(5, $client->getRequestsCount());
        }
    }

    public function testExplicaElBloqueoDeLaTienda(): void
    {
        $this->expectExceptionMessage('no deja leer el precio');
        (new PageFetcher(new MockHttpClient(new MockResponse('', ['http_code' => 403]))))->fetch('https://tienda.test/x');
    }

    public function testCortaLasPaginasEnormes(): void
    {
        $chunks = (static function () { for ($i = 0; $i < 60; ++$i) { yield str_repeat('x', 100_000); } })();
        $this->expectExceptionMessage('demasiado grande');
        (new PageFetcher(new MockHttpClient(new MockResponse($chunks))))->fetch('https://tienda.test/x');
    }
}
