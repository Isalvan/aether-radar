<?php

namespace App\Tracking;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DomCrawler\UriResolver;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Baja una página elegida por el usuario. El cliente «shop» rechaza las direcciones de red privada. */
final class PageFetcher
{
    private const int MAX_BYTES = 5_000_000;
    private const int MAX_REDIRECTS = 4;

    public function __construct(
        #[Autowire(service: 'app.shop_client')]
        private readonly HttpClientInterface $client,
    ) {
    }

    public function fetch(string $url, int $redirects = 0): string
    {
        $parts = parse_url($url);
        if (!\is_array($parts) || !\in_array($parts['scheme'] ?? '', ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass']) || !\in_array($parts['port'] ?? 443, [80, 443], true)) {
            throw new PriceUnavailable('Ese enlace no se puede vigilar.');
        }

        try {
            $response = $this->client->request('GET', $url);
            $status = $response->getStatusCode();
            $location = $response->getHeaders(false)['location'][0] ?? null;
            if (\in_array($status, [301, 302, 303, 307, 308], true) && null !== $location && $redirects < self::MAX_REDIRECTS) {
                $response->cancel();

                return $this->fetch(UriResolver::resolve($location, $url), $redirects + 1);
            }
            if (\in_array($status, [401, 403, 429, 503], true)) {
                throw new PriceUnavailable('La tienda no deja leer el precio automáticamente. Apúntalo a mano.');
            }
            if (404 === $status || 410 === $status) {
                throw new PriceUnavailable('La página del producto ya no existe.');
            }
            if ($status >= 300) {
                throw new PriceUnavailable(\sprintf('La tienda ha respondido con un error (%d).', $status));
            }

            $html = '';
            foreach ($this->client->stream($response) as $chunk) {
                $html .= $chunk->getContent();
                if (\strlen($html) > self::MAX_BYTES) {
                    $response->cancel();
                    throw new PriceUnavailable('La página es demasiado grande para leerla.');
                }
            }

            return $html;
        } catch (TransportExceptionInterface) {
            throw new PriceUnavailable('No he podido conectar con la tienda.');
        }
    }
}
