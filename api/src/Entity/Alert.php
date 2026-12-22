<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use App\State\ReadAlertsProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Index(name: 'alert_recent_idx', columns: ['product_id', 'created_at'])]
#[ApiResource(
    description: 'Aviso de que ha llegado el momento de comprar algo.',
    operations: [
        new GetCollection(paginationItemsPerPage: 30),
        new Post(uriTemplate: '/alerts/read', status: 204, input: false, output: false, read: false, processor: ReadAlertsProcessor::class, name: 'alerts_read', description: 'Marca todos los avisos como leídos.'),
    ],
    normalizationContext: ['groups' => ['alert:read'], 'skip_null_values' => false],
    order: ['createdAt' => 'DESC'],
)]
class Alert
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    #[Groups(['alert:read'])]
    private Uuid $id;

    #[ORM\Column(nullable: true)]
    #[Groups(['alert:read'])]
    private ?\DateTimeImmutable $readAt = null; // @phpstan-ignore property.unusedType (lo rellena un UPDATE en bloque)

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        #[Groups(['alert:read'])]
        private Product $product,
        #[ORM\Column(length: 300)]
        #[Groups(['alert:read'])]
        private string $message,
        #[ORM\Column]
        #[Groups(['alert:read'])]
        private int $priceMinor,
        #[ORM\Column]
        #[Groups(['alert:read'])]
        private \DateTimeImmutable $createdAt,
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

    public function getMessage(): string
    {
        return $this->message;
    }

    public function getPriceMinor(): int
    {
        return $this->priceMinor;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getReadAt(): ?\DateTimeImmutable
    {
        return $this->readAt;
    }
}
