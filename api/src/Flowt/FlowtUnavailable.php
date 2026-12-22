<?php

namespace App\Flowt;

final class FlowtUnavailable extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $rejected = false)
    {
        parent::__construct($message);
    }
}
