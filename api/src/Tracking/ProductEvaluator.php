<?php

namespace App\Tracking;

use App\Dto\Signal;
use App\Entity\Alert;
use App\Entity\Product;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query\Parameter;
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
            // La web y el worker pueden evaluar a la vez: solo avisa quien consigue cambiar el estado.
            $won = $this->entityManager->createQuery('UPDATE App\Entity\Product p SET p.status = :ready WHERE p.id = :id AND p.status = :watching')
                ->setParameters(new ArrayCollection([
                    new Parameter('ready', Product::READY), new Parameter('watching', Product::WATCHING), new Parameter('id', $product->getId(), 'uuid'),
                ]))->execute();
            $this->workflow->apply($product, 'unlock');
            if (1 === $won) {
                $this->entityManager->persist(new Alert($product, $assessment->reason, (int) $product->getCurrentPriceMinor(), $this->clock->now()));
            }
        } elseif (!\in_array($assessment->signal, [Signal::Buy, Signal::MoneyUnknown], true) && $this->workflow->can($product, 'relock')) {
            $this->workflow->apply($product, 'relock');
        }
        $this->entityManager->flush();
    }
}
