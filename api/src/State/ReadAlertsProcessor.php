<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Security\AccountContext;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** @implements ProcessorInterface<mixed, null> */
final class ReadAlertsProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AccountContext $context,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $this->entityManager->createQuery('UPDATE App\Entity\Alert a SET a.readAt = :now WHERE a.readAt IS NULL AND a.product IN (SELECT p.id FROM App\Entity\Product p WHERE p.owner = :owner)')
            ->setParameter('now', $this->clock->now(), 'datetime_immutable')
            ->setParameter('owner', $this->context->account()->getId(), 'uuid')
            ->execute();

        return null;
    }
}
