<?php

namespace App\Dto;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\State\HubCardProvider;

#[ApiResource(operations: [
    new Get(uriTemplate: '/hub-card', provider: HubCardProvider::class, name: 'hub_card', description: 'El cuadro de Radar en el Hub de Aether.'),
])]
final readonly class HubCard
{
    /** @param array<string, mixed> $data con el formato de docs/ecosistema/cuadro-del-hub.md, en aether-backend */
    public function __construct(
        #[ApiProperty(identifier: false)]
        public array $data,
    ) {
    }
}
