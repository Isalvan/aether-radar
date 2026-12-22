<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Dto\ManualPrice;
use App\Entity\PriceReading;
use App\Entity\Product;
use App\Security\AccountContext;
use App\Tracking\ProductEvaluator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** @implements ProcessorInterface<ManualPrice, Product> */
final class ManualPriceProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AccountContext $context,
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductEvaluator $evaluator,
        private readonly ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Product
    {
        $product = $this->context->product($uriVariables);
        if (!$product->isOpen()) {
            throw new ConflictHttpException('Este producto ya no se vigila.');
        }
        $price = (int) $data->priceMinor;
        $product->priceSeen($price);
        $this->entityManager->persist(new PriceReading($product, $price, null, PriceReading::MANUAL, $this->clock->now()));
        $this->evaluator->evaluate($product);

        return $product;
    }
}
