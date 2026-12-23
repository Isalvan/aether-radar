<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Dto\Session;
use App\Flowt\FlowtLink;
use App\Security\AccountContext;
use Psr\Clock\ClockInterface;

/** @implements ProviderInterface<Session> */
final class SessionProvider implements ProviderInterface
{
    public function __construct(
        private readonly AccountContext $context,
        private readonly FlowtLink $flowt,
        private readonly ClockInterface $clock,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Session
    {
        $account = $this->context->account();

        $session = $this->context->aetherSession();
        if (null !== $session) {
            $this->flowt->ensure($account, $session);
        }

        return new Session($account->getName(), $account->hasFlowtUntil($this->clock->now()));
    }
}
