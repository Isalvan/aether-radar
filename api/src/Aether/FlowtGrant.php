<?php

namespace App\Aether;

/** Un permiso para leer Flowt en nombre de una cuenta. */
final readonly class FlowtGrant
{
    public function __construct(public string $id, #[\SensitiveParameter] public string $token, public \DateTimeImmutable $expiresAt)
    {
    }
}
