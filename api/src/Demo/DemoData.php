<?php

namespace App\Demo;

use App\Dto\Wallet;
use App\Entity\Account;
use App\Entity\PriceReading;
use App\Entity\Product;
use App\Tracking\ProductEvaluator;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Workflow\WorkflowInterface;

/** Datos inventados: un producto por cada respuesta posible del radar. */
final class DemoData
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ProductEvaluator $evaluator,
        #[Target('product')]
        private readonly WorkflowInterface $workflow,
        private readonly ClockInterface $clock,
    ) {
    }

    /** @return list<Wallet> */
    public static function wallets(): array
    {
        return [
            new Wallet('demo-caprichos', 'Caprichos', 32_000),
            new Wallet('demo-tecnologia', 'Tecnología', 54_000),
            new Wallet('demo-casa', 'Casa', 15_000),
        ];
    }

    public function seed(Account $account): void
    {
        // [días atrás, precio, «antes» anunciado]
        $this->add($account, 'Auriculares con cancelación de ruido', 'demo-caprichos', 0, null, [[88, 34900], [61, 32900], [40, 34900], [19, 31900], [2, 27900, 31900]]);
        $this->add($account, 'Monitor 27" 1440p', 'demo-tecnologia', 10_000, 25_000, [[80, 32900], [52, 29900], [30, 31900], [9, 24900]], true);
        $this->add($account, 'Cafetera espresso', 'demo-casa', 0, null, [[86, 28900], [57, 27900], [33, 28900], [4, 23900, 28900]]);
        // Subió dos semanas antes de «rebajarse»: el precio de ahora es el de siempre.
        $this->add($account, 'Robot aspirador', 'demo-tecnologia', 0, null, [[89, 29900], [18, 39900], [3, 29900, 44900]]);
        $this->add($account, 'Bici de gravel', 'demo-caprichos', 0, 95_000, [[75, 129900], [44, 119900], [12, 124900]]);
        $this->add($account, 'Teclado mecánico', 'demo-tecnologia', 0, null, [[5, 11900], [1, 10900]]);

        $bought = $this->add($account, 'Zapatillas de trail', 'demo-caprichos', 0, 9_000, [[70, 12900], [38, 8900]]);
        $this->workflow->apply($bought, 'buy');
        $bought->close($this->clock->now()->modify('-37 days'), 8_900);
        $discarded = $this->add($account, 'Dron con cámara', 'demo-tecnologia', 0, null, [[66, 45900], [41, 47900]]);
        $this->workflow->apply($discarded, 'discard');
        $discarded->close($this->clock->now()->modify('-20 days'));
        $this->entityManager->flush();
    }

    /** @param non-empty-list<array{0: int, 1: int, 2?: int}> $history */
    private function add(Account $account, string $name, string $walletId, int $reserve, ?int $target, array $history, bool $soldOut = false): Product
    {
        $now = $this->clock->now();
        $product = new Product($account, $name, null, $now->modify(\sprintf('-%d days', $history[0][0])));
        $product->setWalletId($walletId);
        $product->setReserveMinor($reserve);
        $product->setTargetPriceMinor($target);
        $this->entityManager->persist($product);
        foreach ($history as $step) {
            $product->priceSeen($step[1]);
            $this->entityManager->persist(new PriceReading($product, $step[1], $step[2] ?? null, PriceReading::DEMO, $now->modify(\sprintf('-%d days', $step[0]))));
        }
        if ($soldOut) {
            $product->checkedSoldOut($now);
        }
        $this->evaluator->evaluate($product);

        return $product;
    }
}
