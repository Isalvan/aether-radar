<?php

namespace App\Tracking;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Lee idealo.es a través de Apify, para cuando una tienda no deja leer su precio. Sin token, no se usa. */
final class IdealoClient
{
    private const string ENDPOINT = 'https://api.apify.com/v2/acts/apimy~idealo-scraper/run-sync-get-dataset-items';

    /** Las únicas tiendas que cuentan (RADAR-PRECIO-1). El nombre ha de ser exacto: «Amazon Marketplace (ES)» no es Amazon. */
    private const array SHOPS = ['amazon.es' => 'Amazon', 'mediamarkt.es' => 'MediaMarkt', 'pccomponentes.com' => 'PcComponentes', 'fnac.es' => 'Fnac'];

    public function __construct(
        #[Autowire(service: 'app.apify_client')]
        private readonly HttpClientInterface $http,
        #[Autowire('%env(APIFY_TOKEN)%')]
        private readonly string $token,
    ) {
    }

    public function enabled(): bool
    {
        return '' !== $this->token;
    }

    /**
     * @return array{priceMinor: int, shop: string}|null null si ninguna de las cuatro tiendas lo vende
     *
     * @throws PriceUnavailable si no se ha podido leer idealo
     */
    public function cheapest(string $ref): ?array
    {
        try {
            $rows = $this->http->request('POST', self::ENDPOINT, [
                'auth_bearer' => $this->token,
                'json' => [
                    'country' => 'es', ctype_digit($ref) ? 'eans' : 'urls' => [$ref],
                    'includeOffers' => true, 'onlyPriceChanges' => false, 'includeSpecifications' => false, 'includeVariants' => false,
                ],
            ])->toArray();
        } catch (ExceptionInterface) {
            // El motivo puede llevar datos de la petición: no se enseña ni se guarda.
            throw new PriceUnavailable('No he podido leer idealo. Lo vuelvo a intentar más adelante.');
        }

        $best = null;
        foreach ($rows as $row) {
            if (!\is_array($row) || 'product' !== ($row['type'] ?? null) || !\is_array($row['offers'] ?? null)) {
                continue;
            }
            foreach ($row['offers'] as $offer) {
                $found = \is_array($offer) ? $this->accept($offer) : null;
                if (null !== $found && (null === $best || $found['priceMinor'] < $best['priceMinor'])) {
                    $best = $found;
                }
            }
        }

        return $best;
    }

    /**
     * @param array<array-key, mixed> $offer
     *
     * @return array{priceMinor: int, shop: string}|null
     */
    private function accept(array $offer): ?array
    {
        $shopName = \is_string($offer['shopName'] ?? null) ? strtolower($offer['shopName']) : '';
        $shop = self::SHOPS[$shopName] ?? null;
        $seller = \is_string($offer['marketplaceSeller'] ?? null) ? strtolower(trim($offer['marketplaceSeller'])) : '';
        // PcComponentes llega marcado como marketplace con él mismo de vendedor: eso no es un tercero.
        if (null === $shop || ('' !== $seller && $seller !== strtolower($shop) && $seller !== $shopName)) {
            return null;
        }
        if (!empty($offer['usedOrRefurbished']) || !empty($offer['packagingIssue'])) {
            return null;
        }
        // totalPrice ya incluye el envío.
        $total = $offer['totalPrice'] ?? null;
        if (!\is_int($total) && !\is_float($total)) {
            return null;
        }
        $minor = (int) round($total * 100);

        return $minor > 0 && $minor <= 100_000_000 ? ['priceMinor' => $minor, 'shop' => $shop] : null;
    }
}
