<?php

namespace App\Pricing;

final readonly class PricePoint
{
    public function __construct(
        public int $priceMinor,
        public \DateTimeImmutable $at,
        public ?int $claimedOriginalMinor = null,
    ) {
    }
}
