<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Product;
use App\Tracking\ProductEvaluator;

/** @implements ProcessorInterface<Product, Product> */
final class UpdateProductProcessor implements ProcessorInterface
{
    public function __construct(private readonly ProductEvaluator $evaluator)
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Product
    {
        $this->evaluator->evaluate($data);

        return $data;
    }
}
