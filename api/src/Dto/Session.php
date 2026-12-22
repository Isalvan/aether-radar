<?php

namespace App\Dto;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;
use App\State\DemoProcessor;
use App\State\SessionProvider;

#[ApiResource(operations: [
    new Get(uriTemplate: '/me', provider: SessionProvider::class, name: 'me', description: 'La cuenta del token.'),
    new Post(uriTemplate: '/demo', input: false, read: false, processor: DemoProcessor::class, name: 'demo', description: 'Crea una cuenta de prueba con datos inventados que caduca en 24 horas.'),
], normalizationContext: ['skip_null_values' => false])]
final readonly class Session
{
    public function __construct(
        #[ApiProperty(identifier: false)]
        public string $name,
        public bool $demo,
        public bool $flowtConnected,
        public ?\DateTimeImmutable $expiresAt = null,
        /** Solo al crear la demo. */
        public ?string $token = null,
    ) {
    }
}
