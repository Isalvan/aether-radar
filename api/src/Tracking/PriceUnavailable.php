<?php

namespace App\Tracking;

/** El mensaje se enseña tal cual al usuario. */
final class PriceUnavailable extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $soldOut = false)
    {
        parent::__construct($message);
    }
}
