<?php

namespace App\Pricing;

final class Money
{
    public static function format(int $minor): string
    {
        return number_format($minor / 100, 0 === $minor % 100 ? 0 : 2, ',', '.').' €';
    }
}
