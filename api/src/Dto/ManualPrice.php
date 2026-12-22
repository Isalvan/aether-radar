<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class ManualPrice
{
    #[Assert\NotNull]
    #[Assert\Positive]
    #[Assert\LessThanOrEqual(100_000_000)]
    public ?int $priceMinor = null;
}
