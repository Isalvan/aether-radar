<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Dto\Session;
use App\Security\AccountContext;

/** @implements ProviderInterface<Session> */
final class SessionProvider implements ProviderInterface
{
    public function __construct(private readonly AccountContext $context)
    {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Session
    {
        $account = $this->context->account();

        return new Session($account->getName(), $account->isDemo(), $account->isDemo() || null !== $account->getFlowtToken(), $account->getExpiresAt());
    }
}
