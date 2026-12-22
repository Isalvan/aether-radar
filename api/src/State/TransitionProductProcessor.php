<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Product;
use App\Security\AccountContext;
use App\Tracking\ProductEvaluator;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Workflow\WorkflowInterface;

/** @implements ProcessorInterface<mixed, Product> */
final class TransitionProductProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AccountContext $context,
        private readonly ProductEvaluator $evaluator,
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
        $this->evaluator->evaluate($product);

        return $product;
    }
}
