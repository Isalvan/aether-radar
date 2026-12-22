<?php

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

final class BuyProduct
{
    /** Lo que has pagado. Si falta, vale el último precio visto. */
    #[Assert\Positive]
    #[Assert\LessThanOrEqual(100_000_000)]
    public ?int $priceMinor = null;
}
