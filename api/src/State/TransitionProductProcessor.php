<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Product;
use App\Security\AccountContext;
use App\Tracking\CheckPrice;
use App\Tracking\ProductAssessor;
use App\Tracking\ProductEvaluator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Workflow\WorkflowInterface;

/** @implements ProcessorInterface<mixed, Product> */
final class TransitionProductProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AccountContext $context,
        private readonly ProductEvaluator $evaluator,
        private readonly ProductAssessor $assessor,
        private readonly EntityManagerInterface $entityManager,
        private readonly MessageBusInterface $bus,
        #[Target('product')]
        private readonly WorkflowInterface $workflow,
        private readonly ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Product
    {
        $product = $this->context->product($uriVariables);
        $transition = 'product_resume' === $operation->getName() ? 'resume' : 'discard';
        if (!$this->workflow->can($product, $transition)) {
            throw new ConflictHttpException('resume' === $transition ? 'Este producto ya se está vigilando.' : 'Este producto ya está cerrado.');
        }
        $this->workflow->apply($product, $transition);
        if ('resume' === $transition) {
            $product->reopen($this->clock->now());
        } else {
            $product->close($this->clock->now());
        }
        if ('resume' === $transition && null !== $product->getUrl()) {
            // El último precio puede tener meses: primero se vuelve a leer y luego se avisa.
            $this->entityManager->flush();
            $this->bus->dispatch(new CheckPrice($product->getId()->toRfc4122()));
            $this->assessor->assess([$product]);
        } else {
            $this->evaluator->evaluate($product);
        }

        return $product;
    }
}
