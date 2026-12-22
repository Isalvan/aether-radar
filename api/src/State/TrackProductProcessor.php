<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Dto\TrackProduct;
use App\Entity\PriceReading;
use App\Entity\Product;
use App\Security\AccountContext;
use App\Tracking\CheckPrice;
use App\Tracking\ProductEvaluator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Messenger\MessageBusInterface;

/** @implements ProcessorInterface<TrackProduct, Product> */
final class TrackProductProcessor implements ProcessorInterface
{
    private const int MAX_PRODUCTS = 100;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly AccountContext $context,
        private readonly ProductEvaluator $evaluator,
        private readonly MessageBusInterface $bus,
        private readonly ClockInterface $clock,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Product
    {
        $account = $this->context->account();
        $url = '' === trim((string) $data->url) ? null : trim((string) $data->url);
        if (null !== $url && $account->isDemo()) {
            // Si no, cualquiera podría usar el servidor para visitar webs.
            throw new AccessDeniedHttpException('En la demo no se leen tiendas. Prueba con un nombre y un precio.');
        }
        if ($this->entityManager->getRepository(Product::class)->count(['owner' => $account]) >= self::MAX_PRODUCTS) {
            throw new UnprocessableEntityHttpException('Ya vigilas 100 productos. Borra alguno antes.');
        }

        $now = $this->clock->now();
        $name = trim((string) $data->name);
        $product = new Product($account, $name, $url, $now);
        if ('' === $name) {
            // Provisional: la primera lectura pone el nombre que dé la tienda.
            $product->setName((string) $product->getStore());
        }
        $product->setTargetPriceMinor($data->targetPriceMinor);
        $product->setWalletId('' === $data->walletId ? null : $data->walletId);
        $product->setReserveMinor($data->reserveMinor);
        $this->entityManager->persist($product);
        if (null !== $data->priceMinor) {
            $product->priceSeen($data->priceMinor);
            $this->entityManager->persist(new PriceReading($product, $data->priceMinor, null, PriceReading::MANUAL, $now));
        }
        $this->evaluator->evaluate($product);
        if (null !== $url) {
            $this->bus->dispatch(new CheckPrice($product->getId()->toRfc4122()));
        }

        return $product;
    }
}
