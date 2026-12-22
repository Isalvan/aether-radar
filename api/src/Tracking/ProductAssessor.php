<?php

namespace App\Tracking;

use App\Dto\Assessment;
use App\Dto\Signal;
use App\Dto\Wallet;
use App\Entity\PriceReading;
use App\Entity\Product;
use App\Flowt\FlowtUnavailable;
use App\Flowt\Wallets;
use App\Pricing\Money;
use App\Pricing\PriceAnalyzer;
use App\Pricing\PricePoint;
use App\Pricing\PriceReport;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;

/** Junta el precio y el dinero de Flowt en una sola respuesta: ¿lo compro ya? */
final class ProductAssessor
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly Wallets $wallets,
        private readonly PriceAnalyzer $analyzer,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @param list<Product> $products todos del mismo propietario */
    public function assess(array $products): void
    {
        if ([] === $products) {
            return;
        }
        $points = $this->history($products);
        $wallets = null;
        $flowtError = null;
        if ([] !== array_filter($products, static fn (Product $p): bool => null !== $p->getWalletId())) {
            try {
                $wallets = $this->wallets->of($products[0]->getOwner());
            } catch (FlowtUnavailable $e) {
                $flowtError = $e->getMessage();
            }
        }

        foreach ($products as $product) {
            $report = $this->analyzer->analyze($points[$product->getId()->toRfc4122()] ?? [], $product->getTargetPriceMinor(), $this->clock->now());
            $product->setAssessment($this->decide($product, $report, $wallets, $flowtError));
        }
    }

    /** @param list<Wallet>|null $wallets null si Flowt no ha respondido */
    private function decide(Product $product, PriceReport $report, ?array $wallets, ?string $flowtError): Assessment
    {
        $wallet = null;
        foreach ($wallets ?? [] as $candidate) {
            if ($candidate->id === $product->getWalletId()) {
                $wallet = $candidate;
            }
        }
        $price = $report->currentMinor;
        $linked = null !== $product->getWalletId();
        $available = null === $wallet ? null : $wallet->balanceMinor - $product->getReserveMinor();
        $missing = null === $available || null === $price ? null : max(0, $price - $available);
        $goodPrice = $report->isGoodPrice();
        $moneyShort = null !== $missing && $missing > 0;

        $signal = match (true) {
            $product->isSoldOut() => Signal::SoldOut,
            null === $price, null === $report->goalMinor => Signal::Learning,
            $goodPrice && $linked && null === $wallet => Signal::MoneyUnknown,
            $goodPrice && !$moneyShort => Signal::Buy,
            $goodPrice => Signal::WaitMoney,
            $moneyShort => Signal::WaitBoth,
            default => Signal::WaitPrice,
        };

        $walletName = $wallet->name ?? '';
        $reason = match ($signal) {
            Signal::SoldOut => 'No queda en la tienda. Te aviso si vuelve a buen precio.',
            Signal::Learning => null === $price
                ? 'Todavía no he visto ningún precio.'
                : \sprintf('Me faltan %d días de historial para saber si %s es buen precio.', max(1, PriceAnalyzer::MIN_HISTORY_DAYS - $report->historyDays), Money::format($price)),
            Signal::MoneyUnknown => 'El precio es bueno, pero no sé si te llega: '.($flowtError ?? 'esa hucha ya no está en Flowt.'),
            Signal::Buy => \sprintf('Está a %s%s.', Money::format((int) $price), $linked ? \sprintf(' y en %s tienes %s', $walletName, Money::format((int) $available)) : ', un buen precio'),
            Signal::WaitMoney => \sprintf('El precio es bueno, pero te faltan %s en %s.', Money::format((int) $missing), $walletName),
            Signal::WaitPrice => \sprintf('Espera a que baje de %s a %s.', Money::format((int) $price), Money::format((int) $report->goalMinor)),
            Signal::WaitBoth => \sprintf('Tiene que bajar a %s y te faltan %s en %s.', Money::format((int) $report->goalMinor), Money::format((int) $missing), $walletName),
        };

        return new Assessment(
            $signal,
            $reason,
            $this->distance($signal, $price, $report->goalMinor, $missing),
            $report->historyDays,
            $report->goalMinor,
            $report->lowestMinor,
            $report->medianMinor,
            $report->claimedOriginalMinor,
            $report->referenceMinor,
            $report->doubtfulDiscount,
            $wallet?->name,
            $available,
            $missing,
        );
    }

    private function distance(Signal $signal, ?int $price, ?int $goal, ?int $missing): float
    {
        if (\in_array($signal, [Signal::Learning, Signal::SoldOut], true) || null === $price || null === $goal) {
            return 1.0;
        }
        // Un precio un 50 % por encima del objetivo ya está en el borde del radar.
        $priceGap = max(0.0, ($price - $goal) / $goal) * 2;
        $moneyGap = null === $missing ? 0.0 : $missing / $price;

        return round(min(1.0, max($priceGap, $moneyGap)), 3);
    }

    /**
     * @param list<Product> $products
     *
     * @return array<string, list<PricePoint>>
     */
    private function history(array $products): array
    {
        /** @var list<PriceReading> $readings */
        $readings = $this->entityManager->createQueryBuilder()
            ->select('r')->from(PriceReading::class, 'r')
            ->where('r.product IN (:products)')
            ->orderBy('r.observedAt', 'ASC')->addOrderBy('r.id', 'ASC')
            ->setParameter('products', array_map(static fn (Product $p): string => $p->getId()->toRfc4122(), $products))
            ->getQuery()->getResult();

        $points = [];
        foreach ($readings as $reading) {
            $points[$reading->getProduct()->getId()->toRfc4122()][] = new PricePoint($reading->getPriceMinor(), $reading->getObservedAt(), $reading->getClaimedOriginalMinor());
        }

        return $points;
    }
}
