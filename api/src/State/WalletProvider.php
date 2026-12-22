<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Dto\Wallet;
use App\Flowt\FlowtUnavailable;
use App\Flowt\Wallets;
use App\Security\AccountContext;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** @implements ProviderInterface<Wallet> */
final class WalletProvider implements ProviderInterface
{
    public function __construct(private readonly AccountContext $context, private readonly Wallets $wallets)
    {
    }

    /** @return list<Wallet> */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        try {
            return $this->wallets->of($this->context->account());
        } catch (FlowtUnavailable $e) {
            // 424 y no 502: API Platform esconde el mensaje de los errores 5xx en producción.
            throw new HttpException(424, $e->getMessage(), $e);
        }
    }
}
