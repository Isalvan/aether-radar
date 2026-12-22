<?php

namespace App\Tracking;

use App\Dto\Signal;
use App\Entity\Alert;
use App\Entity\Product;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/** Guarda los cambios pendientes, vuelve a evaluar y avisa una sola vez por cada desbloqueo. */
final class ProductEvaluator
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductAssessor $assessor,
        #[Target('product')]
        private readonly WorkflowInterface $workflow,
        private readonly ClockInterface $clock,
    ) {
    }

    public function evaluate(Product $product): void
    {
        $this->entityManager->flush();
        $this->assessor->assess([$product]);
        $assessment = $product->getAssessment();
        if (null === $assessment) {
            return;
        }

        if (Signal::Buy === $assessment->signal && $this->workflow->can($product, 'unlock')) {
            $this->workflow->apply($product, 'unlock');
            $this->entityManager->persist(new Alert($product, $assessment->reason, (int) $product->getCurrentPriceMinor(), $this->clock->now()));
        } elseif (!\in_array($assessment->signal, [Signal::Buy, Signal::MoneyUnknown], true) && $this->workflow->can($product, 'relock')) {
            $this->workflow->apply($product, 'relock');
        }
        $this->entityManager->flush();
    }
}
