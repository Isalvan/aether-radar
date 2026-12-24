<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Index(name: 'reading_history_idx', columns: ['product_id', 'observed_at'])]
#[ApiResource(
    uriTemplate: '/products/{productId}/prices',
    description: 'Un precio visto en una fecha.',
    operations: [new GetCollection()],
    uriVariables: ['productId' => new Link(fromClass: Product::class, toProperty: 'product')],
    normalizationContext: ['groups' => ['reading:read'], 'skip_null_values' => false],
    order: ['observedAt' => 'ASC'],
    paginationEnabled: false,
)]
class PriceReading
{
    public const string SHOP = 'shop';
    public const string MANUAL = 'manual';
    public const string IDEALO = 'idealo';

    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Product $product,
        #[ORM\Column]
        #[Groups(['reading:read'])]
        private int $priceMinor,
        /** El «antes» que anuncia la tienda, si lo anuncia. */
        #[ORM\Column(nullable: true)]
        #[Groups(['reading:read'])]
        private ?int $claimedOriginalMinor,
        #[ORM\Column(length: 16)]
        #[Groups(['reading:read'])]
        private string $source,
        #[ORM\Column]
        #[Groups(['reading:read'])]
        private \DateTimeImmutable $observedAt,
    ) {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getProduct(): Product
    {
        return $this->product;
    }

    public function getPriceMinor(): int
    {
        return $this->priceMinor;
    }

    public function getClaimedOriginalMinor(): ?int
    {
        return $this->claimedOriginalMinor;
    }

    public function getSource(): string
    {
        return $this->source;
    }

    public function getObservedAt(): \DateTimeImmutable
    {
        return $this->observedAt;
    }
}
