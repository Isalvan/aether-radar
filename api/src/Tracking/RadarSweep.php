<?php

namespace App\Tracking;

use App\Entity\Account;
use App\Entity\Product;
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
        foreach ($due as $product) {
            // Se aparta una hora para no encolarlo otra vez si el worker va con retraso.
            $this->entityManager->createQuery('UPDATE App\Entity\Product p SET p.nextCheckAt = :later WHERE p.id = :id')
                ->setParameter('later', $now->modify('+1 hour'), 'datetime_immutable')->setParameter('id', $product->getId(), 'uuid')->execute();
            $this->bus->dispatch(new CheckPrice($product->getId()->toRfc4122()));
        }
    }

    /** El dinero cambia en Flowt sin que cambie el precio, así que hay que volver a mirar. */
    #[AsPeriodicTask(frequency: '1 hour')]
    public function reviewMoney(): void
    {
        /** @var list<Product> $products */
        $products = $this->entityManager->createQuery('SELECT p FROM App\Entity\Product p JOIN p.owner a WHERE a.demo = false AND p.walletId IS NOT NULL AND p.status IN (:open)')
            ->setParameter('open', [Product::WATCHING, Product::READY])->getResult();
        foreach ($products as $product) {
            $this->evaluator->evaluate($product);
        }
    }

    #[AsPeriodicTask(frequency: '1 hour')]
    public function removeExpiredDemos(): void
    {
        $this->entityManager->createQuery('DELETE FROM '.Account::class.' a WHERE a.demo = true AND a.expiresAt <= :now')
            ->setParameter('now', $this->clock->now(), 'datetime_immutable')->execute();
    }
}
