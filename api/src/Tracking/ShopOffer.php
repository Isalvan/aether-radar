<?php

namespace App\Tracking;

final readonly class ShopOffer
{
    public function __construct(
        public int $priceMinor,
        public ?string $name = null,
        public ?string $imageUrl = null,
        public ?int $claimedOriginalMinor = null,
    ) {
    }
}
