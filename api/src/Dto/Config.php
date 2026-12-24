<?php

namespace App\Dto;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\State\ConfigProvider;

#[ApiResource(operations: [
    new Get(uriTemplate: '/config', provider: ConfigProvider::class, name: 'config', description: 'Lo que necesita la web para saber cómo se entra.'),
])]
final readonly class Config
{
    public function __construct(
        #[ApiProperty(identifier: false)]
        public string $authMode,
        public string $publicUrl,
        public string $aetherApiUrl,
        public string $aetherHubUrl,
        public string $aetherXsrfCookie,
        public ?string $sentryDsn = null,
        public ?string $release = null,
        public ?bool $idealo = null,
    ) {
    }
}
