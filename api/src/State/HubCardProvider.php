<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Dto\HubCard;
use App\Dto\Signal;
use App\Entity\Product;
use App\Flowt\FlowtLink;
use App\Pricing\Money;
use App\Security\AccountContext;
use App\Tracking\ProductAssessor;
use Doctrine\ORM\EntityManagerInterface;

/** @implements ProviderInterface<HubCard> */
final class HubCardProvider implements ProviderInterface
{
    private const int MAX_NOTES = 3;
    private const array LOOK = [
        'background' => ['#fbf8ee'], 'ink' => '#171f33', 'button' => '#2445ce', 'button_ink' => '#fbf8ee',
        'title_font' => 'plain', 'size' => 'normal', 'art' => '/radar-hub.svg',
    ];

    public function __construct(
        private readonly AccountContext $context,
        private readonly EntityManagerInterface $entityManager,
        private readonly FlowtLink $flowt,
        private readonly ProductAssessor $assessor,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): HubCard
    {
        $account = $this->context->account();
        // Quien solo mira el Hub también necesita Flowt conectado para saber si le llega.
        $session = $this->context->aetherSession();
        if (null !== $session) {
            $this->flowt->ensure($account, $session);
        }
        $watched = $this->entityManager->getRepository(Product::class)->findBy(['owner' => $account, 'status' => [Product::WATCHING, Product::READY]], ['createdAt' => 'DESC']);
        $this->assessor->assess($watched);
        $buy = array_values(array_filter($watched, static fn (Product $p): bool => Signal::Buy === $p->getAssessment()?->signal));

        return new HubCard(['version' => 1, 'look' => self::LOOK]
            + ([] === $buy ? $this->nothing(\count($watched)) : $this->toBuy($buy))
            + ['action' => ['label' => 'Abrir', 'path' => '/']]);
    }

    /** @return array<string, mixed> */
    private function nothing(int $watched): array
    {
        return ['title' => 'Nada que comprar hoy', 'detail' => match ($watched) {
            0 => 'No vigilas ningún producto',
            1 => 'Vigilas 1 producto',
            default => "Vigilas $watched productos",
        }];
    }

    /**
     * @param non-empty-list<Product> $products
     *
     * @return array<string, mixed>
     */
    private function toBuy(array $products): array
    {
        $first = array_shift($products);

        return [
            'label' => 'Para comprar hoy',
            'title' => $first->getName(),
            'detail' => $this->price($first),
            'notes' => array_map(fn (Product $p): array => ['text' => $p->getName().', '.$this->price($p)], \array_slice($products, 0, self::MAX_NOTES)),
        ];
    }

    private function price(Product $product): string
    {
        return Money::format($product->getCurrentPriceMinor() ?? throw new \LogicException('No se compra sin precio.'));
    }
}
