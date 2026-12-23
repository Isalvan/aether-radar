<?php

namespace App\Tracking;

use App\Entity\Product;
use App\Security\AccountAccess;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;

/** Las tareas periódicas del radar. */
final class RadarSweep
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly MessageBusInterface $bus,
        private readonly ProductEvaluator $evaluator,
        private readonly AccountAccess $access,
        private readonly ClockInterface $clock,
    ) {
    }

    #[AsPeriodicTask(frequency: '10 minutes')]
    public function queueDueChecks(): void
    {
        $now = $this->clock->now();
        /** @var list<Product> $due */
        $due = $this->entityManager->createQuery('SELECT p FROM App\Entity\Product p WHERE p.nextCheckAt <= :now ORDER BY p.nextCheckAt ASC')
            ->setParameter('now', $now, 'datetime_immutable')->setMaxResults(200)->getResult();
        $ids = array_map(static fn (Product $p): string => $p->getId()->toRfc4122(), $due);
        // Se apartan una hora para no encolarlos otra vez si el worker va con retraso.
        $this->entityManager->createQuery('UPDATE App\Entity\Product p SET p.nextCheckAt = :later WHERE p.id IN (:ids)')
            ->setParameter('later', $now->modify('+1 hour'), 'datetime_immutable')->setParameter('ids', $ids)->execute();
        foreach ($ids as $id) {
            $this->bus->dispatch(new CheckPrice($id));
        }
    }

    /** Sin que cambie el precio cambian el dinero de Flowt y los días de historial: hay que volver a mirar. */
    #[AsPeriodicTask(frequency: '1 hour')]
    public function reviewOpen(): void
    {
        /** @var list<Product> $products */
        $products = $this->entityManager->createQuery('SELECT p, a FROM App\Entity\Product p JOIN p.owner a WHERE p.status IN (:open)')
            ->setParameter('open', [Product::WATCHING, Product::READY])->getResult();
        $allowed = [];
        foreach ($products as $product) {
            $owner = $product->getOwner();
            $allowed[$owner->getUserIdentifier()] ??= $this->access->allows($owner);
            if (!$allowed[$owner->getUserIdentifier()]) {
                continue;
            }
            $this->evaluator->evaluate($product);
        }
    }
}
