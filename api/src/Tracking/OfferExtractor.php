<?php

namespace App\Tracking;

use App\Pricing\MoneyParser;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Lee el precio de los datos que la tienda publica para buscadores: JSON-LD, microdatos y metaetiquetas.
 * No busca «algo con un €» en el texto: suele acertar con los gastos de envío o con otro producto.
 */
final class OfferExtractor
{
    private const string NOT_EUROS = 'El precio no está en euros, y de momento solo vigilo euros.';
    private const string SOLD_OUT = 'Está agotado en la tienda.';

    public function extract(string $html): ShopOffer
    {
        $crawler = new Crawler($html);

        return $this->fromJsonLd($crawler)
            ?? $this->fromMarkup($crawler)
            ?? throw new PriceUnavailable('No encuentro el precio en esta página. Apúntalo a mano.');
    }

    private function fromJsonLd(Crawler $crawler): ?ShopOffer
    {
        foreach ($crawler->filter('script[type="application/ld+json"]') as $script) {
            $data = json_decode(trim($script->textContent), true, 64);
            if (!\is_array($data)) {
                continue;
            }
            foreach ($this->products($data) as $product) {
                $offer = $this->cheapestOffer($product['offers'] ?? null);
                if (null === $offer) {
                    continue;
                }

                return new ShopOffer($offer[0], $this->text($product['name'] ?? null), $this->image($product['image'] ?? null), $this->claimed($offer[1], $offer[0]));
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $node
     *
     * @return iterable<array<mixed>>
     */
    private function products(array $node, int $depth = 0): iterable
    {
        if ($depth > 6) {
            return;
        }
        if ($this->isType($node, 'Product')) {
            yield $node;
        }
        foreach (array_is_list($node) ? $node : [$node['@graph'] ?? null, $node['mainEntity'] ?? null, $node['hasVariant'] ?? null] as $child) {
            if (\is_array($child)) {
                yield from $this->products($child, $depth + 1);
            }
        }
    }

    /** @return array{int, array<mixed>}|null */
    private function cheapestOffer(mixed $offers): ?array
    {
        if (!\is_array($offers)) {
            return null;
        }
        $best = null;
        $problem = null;
        foreach (array_is_list($offers) ? $offers : [$offers] as $offer) {
            if (!\is_array($offer)) {
                continue;
            }
            $specifications = $this->specifications($offer);
            $active = array_values(array_filter($specifications, fn (array $s): bool => !$this->isListPrice($s)))[0] ?? [];
            $currency = $offer['priceCurrency'] ?? $active['priceCurrency'] ?? 'EUR';
            $price = MoneyParser::toMinor($offer['price'] ?? $offer['lowPrice'] ?? $active['price'] ?? null);
            if (null === $price) {
                continue;
            }
            if (!$this->isEuro($currency)) {
                $problem ??= self::NOT_EUROS;
                continue;
            }
            // Un precio que no se puede pagar no es una oportunidad.
            if ($this->isSoldOut($offer['availability'] ?? null)) {
                $problem = self::SOLD_OUT;
                continue;
            }
            if (null === $best || $price < $best[0]) {
                $best = [$price, $offer];
            }
        }

        if (null === $best && null !== $problem) {
            throw new PriceUnavailable($problem, self::SOLD_OUT === $problem);
        }

        return $best;
    }

    private function isSoldOut(mixed $availability): bool
    {
        return \is_string($availability) && 1 === preg_match('/(OutOfStock|SoldOut|Discontinued|out of stock|^oos)$/i', trim($availability));
    }

    /** @param array<mixed> $offer */
    private function claimed(array $offer, int $price): ?int
    {
        foreach ($this->specifications($offer) as $specification) {
            $original = $this->isListPrice($specification) ? MoneyParser::toMinor($specification['price'] ?? null) : null;
            if (null !== $original && $original > $price) {
                return $original;
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $offer
     *
     * @return list<array<mixed>>
     */
    private function specifications(array $offer): array
    {
        $specifications = $offer['priceSpecification'] ?? [];
        if (!\is_array($specifications)) {
            return [];
        }

        return array_values(array_filter(array_is_list($specifications) ? $specifications : [$specifications], is_array(...)));
    }

    /** @param array<mixed> $specification */
    private function isListPrice(array $specification): bool
    {
        $type = $specification['priceType'] ?? '';

        return \is_string($type) && 1 === preg_match('/(StrikethroughPrice|ListPrice|SRP|MSRP)$/', $type);
    }

    private function fromMarkup(Crawler $crawler): ?ShopOffer
    {
        $price = MoneyParser::toMinor($this->attribute($crawler, 'meta[property="product:sale_price:amount"], meta[property="product:price:amount"], meta[property="og:price:amount"]'));
        $currency = $this->attribute($crawler, 'meta[property="product:price:currency"], meta[property="og:price:currency"]');
        if (null === $price) {
            $node = $crawler->filter('[itemprop="price"]')->first();
            if (0 === $node->count()) {
                return null;
            }
            $price = MoneyParser::toMinor($node->attr('content') ?? $node->text());
            $currency = $this->attribute($crawler, '[itemprop="priceCurrency"]');
        }
        if (null === $price) {
            return null;
        }
        if (!$this->isEuro($currency ?? 'EUR')) {
            throw new PriceUnavailable(self::NOT_EUROS);
        }
        $availability = $crawler->filter('[itemprop="availability"]')->first();
        if ($this->isSoldOut($this->attribute($crawler, 'meta[property="product:availability"], meta[property="og:availability"]'))
            || (0 < $availability->count() && $this->isSoldOut($availability->attr('href') ?? $availability->attr('content')))) {
            throw new PriceUnavailable(self::SOLD_OUT, true);
        }
        $original = MoneyParser::toMinor($this->attribute($crawler, 'meta[property="product:original_price:amount"]'));

        return new ShopOffer(
            $price,
            $this->text($this->attribute($crawler, 'meta[property="og:title"]')),
            $this->image($this->attribute($crawler, 'meta[property="og:image"]')),
            null !== $original && $original > $price ? $original : null,
        );
    }

    private function attribute(Crawler $crawler, string $selector): ?string
    {
        $node = $crawler->filter($selector)->first();

        return 0 === $node->count() ? null : $node->attr('content');
    }

    /** @param array<mixed> $node */
    private function isType(array $node, string $type): bool
    {
        $types = array_filter((array) ($node['@type'] ?? []), is_string(...));

        return [] !== array_filter($types, static fn (string $t): bool => $t === $type || str_ends_with($t, '/'.$type));
    }

    private function isEuro(mixed $currency): bool
    {
        return \is_string($currency) && \in_array(strtoupper(trim($currency)), ['EUR', '€'], true);
    }

    private function text(mixed $value): ?string
    {
        if (!\is_string($value)) {
            return null;
        }
        $clean = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode($value, \ENT_QUOTES | \ENT_HTML5)));

        return '' === $clean ? null : mb_substr($clean, 0, 200);
    }

    private function image(mixed $value): ?string
    {
        while (\is_array($value)) {
            $value = $value['url'] ?? $value['contentUrl'] ?? array_values($value)[0] ?? null;
        }

        return \is_string($value) && str_starts_with($value, 'https://') && \strlen($value) <= 1000 ? $value : null;
    }
}
