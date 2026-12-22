<?php

namespace App\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Entity\Product;
use App\Tracking\ProductAssessor;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** @implements ProviderInterface<Product> */
final class ProductProvider implements ProviderInterface
{
    /**
     * @param ProviderInterface<Product> $collection
     * @param ProviderInterface<Product> $item
     */
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.collection_provider')]
        private readonly ProviderInterface $collection,
        #[Autowire(service: 'api_platform.doctrine.orm.state.item_provider')]
        private readonly ProviderInterface $item,
        private readonly ProductAssessor $assessor,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            /** @var iterable<Product> $found */
            $found = $this->collection->provide($operation, $uriVariables, $context) ?? [];
            $products = iterator_to_array($found, false);
            $this->assessor->assess($products);

            return $products;
        }
        $product = $this->item->provide($operation, $uriVariables, $context);
        if ($product instanceof Product) {
            $this->assessor->assess([$product]);
        }

        return $product;
    }
}
