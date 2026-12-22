<?php

namespace App\Pricing;

final readonly class PriceReport
{
    public function __construct(
        public ?int $currentMinor,
        public int $historyDays,
        /** Precio a partir del cual compensa comprar; null si aún no se sabe. */
        public ?int $goalMinor,
        public ?int $lowestMinor,
        public ?int $medianMinor,
        public ?int $claimedOriginalMinor,
        public ?int $referenceMinor,
        public bool $doubtfulDiscount,
    ) {
    }

    public function isGoodPrice(): bool
    {
        return null !== $this->currentMinor && null !== $this->goalMinor && $this->currentMinor <= $this->goalMinor;
    }
}
