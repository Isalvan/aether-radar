<?php

namespace App\Dto;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use App\State\WalletProvider;

#[ApiResource(
    description: 'Hucha de Flowt, solo lectura.',
    operations: [new GetCollection(provider: WalletProvider::class, paginationEnabled: false)],
)]
final readonly class Wallet
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public string $id,
        public string $name,
        public int $balanceMinor,
    ) {
    }
}
