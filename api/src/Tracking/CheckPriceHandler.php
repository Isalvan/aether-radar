<?php

namespace App\Tracking;

use App\Entity\PriceReading;
use App\Entity\Product;
use App\Security\AccountAccess;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

#[AsMessageHandler]
final class CheckPriceHandler
{
    public const int MIN_MINUTES = 5;

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly PageFetcher $fetcher,
        private readonly OfferExtractor $extractor,
        private readonly ProductEvaluator $evaluator,
        private readonly LockFactory $locks,
        private readonly AccountAccess $access,
        private readonly ClockInterface $clock,
    ) {
    }

    public function __invoke(CheckPrice $message): void
    {
        $lock = $this->locks->createLock('check-price-'.$message->productId, 60);
        if (!$lock->acquire()) {
            return;
        }
        try {
            $this->check($message->productId);
        } finally {
            $lock->release();
        }
    }

    private function check(string $id): void
    {
        $product = $this->entityManager->find(Product::class, $id);
        $now = $this->clock->now();
        // Un mensaje repetido no debe volver a llamar a la tienda ni duplicar la lectura.
        if (null === $product || !$product->isOpen() || null === $product->getUrl() || $product->getLastCheckedAt() > $now->modify(\sprintf('-%d minutes', self::MIN_MINUTES))) {
            return;
        }
        // Se queda como está; RadarSweep lo vuelve a encolar dentro de una hora.
        if (!$this->access->allows($product->getOwner())) {
            return;
        }

        try {
            $offer = $this->extractor->extract($this->fetcher->fetch($product->getUrl()));
        } catch (PriceUnavailable $e) {
            if ($e->soldOut) {
                $product->checkedSoldOut($now);
                $this->evaluator->evaluate($product);
            } else {
                $product->checkFailed($e->getMessage(), $now);
                $this->entityManager->flush();
            }

            return;
        }

        if ($product->getName() === $product->getStore() && null !== $offer->name) {
            $product->setName($offer->name);
        }
        if (null !== $offer->imageUrl) {
            $product->setImageUrl($offer->imageUrl);
        }
        $product->priceSeen($offer->priceMinor);
        $product->checkSucceeded($now);
        $this->entityManager->persist(new PriceReading($product, $offer->priceMinor, $offer->claimedOriginalMinor, PriceReading::SHOP, $now));
        $this->evaluator->evaluate($product);
    }
}
