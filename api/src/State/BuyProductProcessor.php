<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Dto\BuyProduct;
use App\Entity\Product;
use App\Security\AccountContext;
use App\Tracking\ProductAssessor;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * No apunta el gasto en Flowt: allí ya entra solo, por el correo del banco.
 *
 * @implements ProcessorInterface<BuyProduct, Product>
 */
final class BuyProductProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AccountContext $context,
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductAssessor $assessor,
        #[Target('product')]
        private readonly WorkflowInterface $workflow,
        private readonly ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Product
    {
        $product = $this->context->product($uriVariables);
        if (!$this->workflow->can($product, 'buy')) {
            throw new ConflictHttpException('Este producto ya está cerrado.');
        }
        $paid = $data->priceMinor ?? $product->getCurrentPriceMinor() ?? throw new UnprocessableEntityHttpException('Dime cuánto has pagado.');
        $this->workflow->apply($product, 'buy');
        $product->close($this->clock->now(), $paid);
        $this->entityManager->flush();
        $this->assessor->assess([$product]);

        return $product;
    }
}
