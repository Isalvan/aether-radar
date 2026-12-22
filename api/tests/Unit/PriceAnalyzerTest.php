<?php

namespace App\Tests\Unit;

use App\Pricing\PriceAnalyzer;
use App\Pricing\PricePoint;
use App\Pricing\PriceReport;
use PHPUnit\Framework\TestCase;

final class PriceAnalyzerTest extends TestCase
{
    /** @param list<array{0: int, 1: int, 2?: int}> $history [días atrás, céntimos, «antes»] */
    private function analyze(array $history, ?int $target = null): PriceReport
    {
        $now = new \DateTimeImmutable('2026-12-22 12:00:00');
        $points = array_map(static fn (array $h): PricePoint => new PricePoint($h[1], $now->modify("-{$h[0]} days"), $h[2] ?? null), $history);

        return (new PriceAnalyzer())->analyze($points, $target, $now);
    }

    public function testSinPreciosNoOpina(): void
    {
        self::assertFalse($this->analyze([], 10000)->isGoodPrice());
    }

    public function testConPocoHistorialNoFijaObjetivo(): void
    {
        $report = $this->analyze([[5, 11900], [1, 9900]]);
        self::assertNull($report->goalMinor);
        self::assertFalse($report->isGoodPrice());
    }

    public function testElObjetivoDelUsuarioMandaAunqueNoHayaHistorial(): void
    {
        self::assertTrue($this->analyze([[0, 9900]], 10000)->isGoodPrice());
        self::assertFalse($this->analyze([[0, 10001]], 10000)->isGoodPrice());
    }

    public function testUnPrecioQueNuncaSeMueveNoEsOferta(): void
    {
        self::assertFalse($this->analyze([[60, 20000], [30, 20000], [0, 20000]])->isGoodPrice());
    }

    public function testUnaBajadaRealEsBuenPrecio(): void
    {
        $report = $this->analyze([[80, 30000], [2, 24000, 30000]]);
        self::assertTrue($report->isGoodPrice());
        self::assertSame(30000, $report->referenceMinor);
        self::assertFalse($report->doubtfulDiscount);
    }

    public function testSubirAntesDeRebajarNoEngana(): void
    {
        $report = $this->analyze([[89, 29900], [18, 39900], [3, 29900, 44900]]);
        self::assertSame(29900, $report->referenceMinor);
        self::assertTrue($report->doubtfulDiscount);
        self::assertFalse($report->isGoodPrice());
    }

    public function testLaMedianaPesaDiasYNoLecturas(): void
    {
        // Muchas lecturas caras en un solo día no tapan dos meses a 200 €.
        $report = $this->analyze([[60, 20000], [1, 30000], [1, 30000], [1, 30000], [1, 30000], [0, 30000]]);
        self::assertSame(20000, $report->medianMinor);
    }

    public function testMuchasLecturasSeguidasCuentanComoUnDia(): void
    {
        self::assertSame(20000, $this->analyze([[20, 20000], ...array_fill(0, 21, [0, 30000])])->medianMinor);
    }

    public function testCuentaElPrecioVigenteAlEmpezarLaVentana(): void
    {
        $report = $this->analyze([[200, 15000], [30, 25000], [0, 24000]]);
        self::assertSame(15000, $report->lowestMinor);
        self::assertFalse($report->isGoodPrice());
    }

    public function testIgnoraPreciosDeHaceMasDeNoventaDias(): void
    {
        self::assertSame(25000, $this->analyze([[200, 9000], [120, 25000], [0, 25000]])->lowestMinor);
    }
}
