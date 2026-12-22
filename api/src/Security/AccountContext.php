<?php

namespace App\Security;

use App\Entity\Account;
use App\Entity\Product;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Uid\Uuid;

final class AccountContext
{
    public function __construct(private readonly Security $security, private readonly EntityManagerInterface $entityManager)
    {
    }

    public function account(): Account
    {
        $user = $this->security->getUser();

        return $user instanceof Account ? $user : throw new UnauthorizedHttpException('Bearer', 'Hace falta un token.');
    }

    /** @param array<string, mixed> $uriVariables */
    public function product(array $uriVariables): Product
    {
        $id = $uriVariables['id'] ?? null;
        $id = $id instanceof Uuid ? $id->toRfc4122() : $id;
        $product = \is_string($id) && Uuid::isValid($id) ? $this->entityManager->find(Product::class, $id) : null;
        if (null === $product || !$product->getOwner()->getId()->equals($this->account()->getId())) {
            throw new NotFoundHttpException('No encuentro ese producto.');
        }

        return $product;
    }
}
