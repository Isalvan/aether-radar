<?php

namespace App\Pricing;

/**
 * Decide si un precio es bueno mirando solo el historial propio, sin fiarse del «antes» de la tienda.
 */
final class PriceAnalyzer
{
    public const int WINDOW_DAYS = 90;
    public const int MIN_HISTORY_DAYS = 14;
    private const int REFERENCE_DAYS = 30;

    /** @param list<PricePoint> $points en orden cronológico */
    public function analyze(array $points, ?int $targetMinor, \DateTimeImmutable $now): PriceReport
    {
        if ([] === $points) {
            return new PriceReport(null, 0, $targetMinor, null, null, null, null, false);
        }

        $current = $points[array_key_last($points)];
        $from = $now->modify(\sprintf('-%d days', self::WINDOW_DAYS));
        $historyDays = max(0, (int) $points[0]->at->diff($now)->days);
        $lowest = $this->lowest($points, $from);
        $median = $this->median($this->dailyPrices($points, $from, $now));

        $goal = $targetMinor;
        if (null === $goal && $historyDays >= self::MIN_HISTORY_DAYS) {
            // Cerca del mínimo y, además, por debajo de lo habitual: un precio que nunca se mueve no es una oferta.
            $goal = min((int) round($lowest * 1.02), (int) round($median * 0.95));
        }

        $reference = $this->referencePrice($points);
        $claimed = $current->claimedOriginalMinor;

        return new PriceReport(
            $current->priceMinor,
            $historyDays,
            $goal,
            $lowest,
            $median,
            $claimed,
            $reference,
            null !== $claimed && null !== $reference && $claimed > $reference * 1.05,
        );
    }

    /**
     * El precio que había a esta misma hora cada día. Así pesan los días y no las lecturas.
     *
     * @param non-empty-list<PricePoint> $points
     *
     * @return non-empty-list<int>
     */
    private function dailyPrices(array $points, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $i = \count($points) - 1;
        $daily = [$points[$i]->priceMinor];
        for ($at = $to->modify('-1 day'); $at >= $from; $at = $at->modify('-1 day')) {
            while ($i >= 0 && $points[$i]->at > $at) {
                --$i;
            }
            if ($i < 0) {
                break;
            }
            $daily[] = $points[$i]->priceMinor;
        }

        return $daily;
    }

    /**
     * El más bajo desde esa fecha, contando el que ya estaba puesto entonces.
     *
     * @param non-empty-list<PricePoint> $points
     */
    private function lowest(array $points, \DateTimeImmutable $from): int
    {
        $lowest = $points[array_key_last($points)]->priceMinor;
        for ($i = \count($points) - 2; $i >= 0 && $points[$i + 1]->at > $from; --$i) {
            $lowest = min($lowest, $points[$i]->priceMinor);
        }

        return $lowest;
    }

    /**
     * El precio más bajo de los 30 días anteriores al cambio que dejó el precio actual.
     * Es el criterio de la directiva europea para anunciar una rebaja.
     *
     * @param non-empty-list<PricePoint> $points
     */
    private function referencePrice(array $points): ?int
    {
        $i = \count($points) - 1;
        $current = $points[$i]->priceMinor;
        while ($i > 0 && $points[$i - 1]->priceMinor === $current) {
            --$i;
        }
        if (0 === $i) {
            return null;
        }
        $changedAt = $points[$i]->at;
        if ($points[0]->at > $changedAt->modify(\sprintf('-%d days', self::MIN_HISTORY_DAYS))) {
            return null;
        }

        return $this->lowest(\array_slice($points, 0, $i), $changedAt->modify(\sprintf('-%d days', self::REFERENCE_DAYS)));
    }

    /** @param non-empty-list<int> $prices */
    private function median(array $prices): int
    {
        sort($prices);
        $middle = intdiv(\count($prices), 2);

        return 1 === \count($prices) % 2 ? $prices[$middle] : (int) round(($prices[$middle - 1] + $prices[$middle]) / 2);
    }
}
