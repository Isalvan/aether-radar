<?php

namespace App\Dto;

use Symfony\Component\Serializer\Attribute\Groups;

/** Lo que piensa el radar de un producto ahora mismo. Se calcula en cada lectura; no se guarda. */
#[Groups(['product:read'])]
final readonly class Assessment
{
    public function __construct(
        public Signal $signal,
        public string $reason,
        /** 0 = cómpralo ya; 1 = lejísimos. */
        public float $distance,
        public int $historyDays,
        public ?int $goalPriceMinor,
        public ?int $lowestMinor,
        public ?int $medianMinor,
        public ?int $claimedOriginalMinor,
        /** Precio más bajo de los 30 días anteriores a la rebaja actual. */
        public ?int $referenceMinor,
        public bool $doubtfulDiscount,
        public ?string $walletName,
        public ?int $availableMinor,
        public ?int $missingMinor,
    ) {
    }
}
