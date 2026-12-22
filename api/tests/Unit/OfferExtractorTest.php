<?php

namespace App\Tests\Unit;

use App\Tracking\OfferExtractor;
use App\Tracking\PriceUnavailable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OfferExtractorTest extends TestCase
{
    private static function jsonLd(mixed $data): string
    {
        return '<html><head><script type="application/ld+json">'.json_encode($data).'</script></head></html>';
    }

    public function testJsonLdDentroDeUnGrafoConPrecioTachado(): void
    {
        $offer = (new OfferExtractor())->extract(self::jsonLd(['@graph' => [
            ['@type' => 'BreadcrumbList'],
            ['@type' => ['Product'], 'name' => 'Auriculares &amp; funda', 'image' => [['url' => 'https://img.test/a.jpg']], 'offers' => [
                '@type' => 'Offer', 'price' => '279.00', 'priceCurrency' => 'EUR',
                'priceSpecification' => [['@type' => 'UnitPriceSpecification', 'priceType' => 'https://schema.org/StrikethroughPrice', 'price' => 349]],
            ]],
        ]]));
        self::assertSame(27900, $offer->priceMinor);
        self::assertSame(34900, $offer->claimedOriginalMinor);
        self::assertSame('Auriculares & funda', $offer->name);
        self::assertSame('https://img.test/a.jpg', $offer->imageUrl);
    }

    public function testEntreVariasOfertasCogeLaMasBarata(): void
    {
        $offer = (new OfferExtractor())->extract(self::jsonLd([['@type' => 'Product', 'name' => 'X', 'offers' => [
            ['price' => 30, 'priceCurrency' => 'EUR'], ['price' => 25.5, 'priceCurrency' => 'EUR'],
        ]]]));
        self::assertSame(2550, $offer->priceMinor);
    }

    public function testElPrecioTachadoNuncaEsElPrecio(): void
    {
        $offer = (new OfferExtractor())->extract(self::jsonLd(['@type' => 'Product', 'offers' => ['priceSpecification' => [
            ['priceType' => 'https://schema.org/ListPrice', 'price' => 100, 'priceCurrency' => 'EUR'],
            ['price' => 80, 'priceCurrency' => 'EUR'],
        ]]]));
        self::assertSame(8000, $offer->priceMinor);
        self::assertSame(10000, $offer->claimedOriginalMinor);
    }

    public function testMetaetiquetas(): void
    {
        $offer = (new OfferExtractor())->extract('<meta property="og:title" content="Silla"><meta property="product:price:amount" content="89,90"><meta property="product:price:currency" content="EUR">');
        self::assertSame(8990, $offer->priceMinor);
        self::assertSame('Silla', $offer->name);
    }

    public function testElPrecioRebajadoMandaSobreElNormal(): void
    {
        self::assertSame(8990, (new OfferExtractor())->extract('<meta property="product:price:amount" content="120.00"><meta property="product:sale_price:amount" content="89.90">')->priceMinor);
    }

    public function testOfertasDentroDeUnConjunto(): void
    {
        $offer = (new OfferExtractor())->extract(self::jsonLd(['@type' => 'Product', 'offers' => ['@type' => 'AggregateOffer', 'lowPrice' => 50, 'priceCurrency' => 'EUR', 'offers' => [
            ['price' => 50, 'availability' => 'https://schema.org/OutOfStock'], ['price' => '79.90'],
        ]]]));
        self::assertSame(7990, $offer->priceMinor);
    }

    public function testMicrodatos(): void
    {
        self::assertSame(1995, (new OfferExtractor())->extract('<div itemscope><span itemprop="price">19,95 €</span></div>')->priceMinor);
    }

    public function testSaltaLoAgotadoYLasOtrasMonedas(): void
    {
        $offer = (new OfferExtractor())->extract(self::jsonLd(['@type' => 'Product', 'offers' => [
            ['price' => 10, 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/OutOfStock'],
            ['price' => 12, 'priceCurrency' => 'USD'],
            ['price' => 15, 'priceCurrency' => 'EUR', 'availability' => 'https://schema.org/InStock'],
        ]]));
        self::assertSame(1500, $offer->priceMinor);
    }

    /** @return iterable<string, array{string}> */
    public static function soldOut(): iterable
    {
        yield 'JSON-LD' => [self::jsonLd(['@type' => 'Product', 'offers' => ['price' => 10, 'priceCurrency' => 'EUR', 'availability' => 'http://schema.org/SoldOut']])];
        yield 'metaetiquetas' => ['<meta property="product:price:amount" content="89,90"><meta property="product:availability" content="out of stock">'];
        yield 'microdatos' => ['<span itemprop="price" content="19.95"></span><link itemprop="availability" href="https://schema.org/OutOfStock">'];
    }

    #[DataProvider('soldOut')]
    public function testDistingueLoAgotado(string $html): void
    {
        try {
            (new OfferExtractor())->extract($html);
            self::fail('Debía avisar de que está agotado.');
        } catch (PriceUnavailable $e) {
            self::assertTrue($e->soldOut);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function unreadable(): iterable
    {
        yield 'solo texto con un precio' => ['<p>Envío 4,99 €</p>'];
        yield 'otra moneda' => [self::jsonLd(['@type' => 'Product', 'offers' => ['price' => 20, 'priceCurrency' => 'USD']])];
        yield 'microdatos en dólares' => ['<span itemprop="price">49.99</span><span itemprop="priceCurrency">USD</span>'];
        yield 'oferta en dólares' => ['<meta property="product:sale_price:amount" content="49.99"><meta property="product:sale_price:currency" content="USD">'];
        yield 'símbolo de otra moneda' => ['<span itemprop="price">£49.99</span>'];
        yield 'JSON roto' => ['<script type="application/ld+json">{"@type":"Product",</script>'];
        yield 'vacía' => [''];
    }

    #[DataProvider('unreadable')]
    public function testSiNoEstaClaroNoSeInventaElPrecio(string $html): void
    {
        $this->expectException(PriceUnavailable::class);
        (new OfferExtractor())->extract($html);
    }
}
