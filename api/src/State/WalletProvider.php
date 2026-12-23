<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Dto\Wallet;
use App\Flowt\FlowtLink;
use App\Flowt\FlowtUnavailable;
use App\Flowt\Wallets;
use App\Security\AccountContext;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** @implements ProviderInterface<Wallet> */
final class WalletProvider implements ProviderInterface
{
    public function __construct(private readonly AccountContext $context, private readonly Wallets $wallets, private readonly FlowtLink $link)
    {
    }

    /** @return list<Wallet> */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        try {
            return $this->read();
        } catch (FlowtUnavailable $e) {
            // 424 y no 502: API Platform esconde el mensaje de los errores 5xx en producción.
            throw new HttpException(424, $e->getMessage(), $e);
        }
    }

    /** @return list<Wallet> */
    private function read(): array
    {
        $account = $this->context->account();
        $token = $account->getFlowtToken();
        try {
            return $this->wallets->of($account);
        } catch (FlowtUnavailable $e) {
            $session = $this->context->aetherSession();
            if (!$e->rejected || null === $session) {
                throw $e;
            }
            $this->link->replace($account, $session, $token);
            if ($account->getFlowtToken() === $token) {
                throw $e;
            }

            return $this->wallets->of($account);
        }
    }
}
