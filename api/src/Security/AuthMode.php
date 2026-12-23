<?php

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** «aether»: se entra con la cuenta de Aether. «token»: para quien se instala su propio Radar. */
final readonly class AuthMode
{
    public function __construct(#[Autowire('%env(AUTH_MODE)%')] public string $value)
    {
        if (!\in_array($value, ['aether', 'token'], true)) {
            throw new \LogicException('AUTH_MODE solo puede ser «aether» o «token».');
        }
    }

    public function isAether(): bool
    {
        return 'aether' === $this->value;
    }
}
