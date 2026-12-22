<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Demo\DemoData;
use App\Dto\Session;
use App\Entity\Account;
use App\Security\AccountTokens;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** @implements ProcessorInterface<mixed, Session> */
final class DemoProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DemoData $data,
        private readonly RequestStack $requests,
        private readonly RateLimiterFactoryInterface $demoLimiter,
        private readonly ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Session
    {
        $ip = $this->requests->getCurrentRequest()?->getClientIp() ?? 'desconocida';
        if (!$this->demoLimiter->create($ip)->consume()->isAccepted()) {
            throw new TooManyRequestsHttpException(3600, 'Has abierto muchas demos seguidas. Prueba dentro de un rato.');
        }
        $now = $this->clock->now();
        $token = AccountTokens::generate();
        $account = new Account('Demo', Account::hashToken($token), $now, true, $now->modify('+24 hours'));
        $this->entityManager->persist($account);
        $this->data->seed($account);

        return new Session($account->getName(), true, true, $account->getExpiresAt(), $token);
    }
}
