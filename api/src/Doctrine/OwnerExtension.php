<?php

namespace App\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Alert;
use App\Entity\PriceReading;
use App\Entity\Product;
use App\Security\AccountContext;
use Doctrine\ORM\QueryBuilder;

/** Cada cuenta ve solo lo suyo; lo ajeno da 404, igual que lo que no existe. */
final class OwnerExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    public function __construct(private readonly AccountContext $context)
    {
    }

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->restrict($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->restrict($queryBuilder, $queryNameGenerator, $resourceClass);
    }

    private function restrict(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $names, string $resourceClass): void
    {
        $product = $queryBuilder->getRootAliases()[0];
        if (\in_array($resourceClass, [PriceReading::class, Alert::class], true)) {
            $root = $product;
            $product = $names->generateJoinAlias('owned_product');
            $queryBuilder->innerJoin($root.'.product', $product)->addSelect($product);
        } elseif (Product::class !== $resourceClass) {
            return;
        }
        $parameter = $names->generateParameterName('owner');
        $queryBuilder->andWhere(\sprintf('%s.owner = :%s', $product, $parameter))
            ->setParameter($parameter, $this->context->account()->getId(), 'uuid');
    }
}
