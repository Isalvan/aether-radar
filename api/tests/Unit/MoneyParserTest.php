<?php

namespace App\Tests\Unit;

use App\Pricing\MoneyParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyParserTest extends TestCase
{
    /** @return iterable<string, array{mixed, ?int}> */
    public static function prices(): iterable
    {
        yield 'español' => ['1.299,95 €', 129995];
        yield 'inglés' => ['1,299.95', 129995];
        yield 'miles sin decimales' => ['1.299 €', 129900];
        yield 'entero' => ['1299', 129900];
        yield 'un decimal' => ['19.9', 1990];
        yield 'muchos decimales' => ['19.9000', 1990];
        yield 'espacio duro' => ["1\u{00A0}299,00 €", 129900];
        yield 'número' => [0.29, 29];
        yield 'float traicionero' => [19.99, 1999];
        yield 'con texto' => ['Ahora 45,50 €', 4550];
        yield 'cero' => ['0,00 €', null];
        yield 'vacío' => ['', null];
        yield 'sin número' => ['Consultar', null];
        yield 'lista' => [[12], null];
        yield 'negativo' => ['-19,99 €', null];
        yield 'menos de un euro' => ['0.500', 50];
        yield 'dos precios en dos líneas' => ["19,95\n29,95", 1995];
        yield 'absurdo' => ['99999999999', null];
    }

    #[DataProvider('prices')]
    public function testConvierteACentimos(mixed $value, ?int $expected): void
    {
        self::assertSame($expected, MoneyParser::toMinor($value));
    }
}
