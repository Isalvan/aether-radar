<?php

namespace App\Dto;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\State\SessionProvider;

#[ApiResource(operations: [
    new Get(uriTemplate: '/me', provider: SessionProvider::class, name: 'me', description: 'La cuenta que ha entrado.'),
])]
final readonly class Session
{
    public function __construct(
        #[ApiProperty(identifier: false)]
        public string $name,
        public bool $flowtConnected,
    ) {
    }
}
