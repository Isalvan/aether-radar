<?php

namespace App\Aether;

use Symfony\Component\HttpFoundation\Cookie;

final readonly class Identity
{
    /** @param list<Cookie> $cookies las que alargan la sesión en el navegador */
    public function __construct(public string $id, public string $name, public array $cookies = [])
    {
    }

    /** @param list<Cookie> $cookies */
    public function renewedBy(array $cookies): self
    {
        return new self($this->id, $this->name, $cookies);
    }
}
