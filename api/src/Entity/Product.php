<?php

namespace App\Entity;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Dto\Assessment;
use App\Dto\BuyProduct;
use App\Dto\ManualPrice;
use App\Dto\TrackProduct;
use App\State\BuyProductProcessor;
use App\State\CheckProductProcessor;
use App\State\ManualPriceProcessor;
use App\State\ProductProvider;
use App\State\TrackProductProcessor;
use App\State\TransitionProductProcessor;
use App\State\UpdateProductProcessor;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Index(name: 'product_due_idx', columns: ['next_check_at'])]
#[ApiResource(
    description: 'Algo que quieres comprar y que el radar vigila.',
    operations: [
        new GetCollection(provider: ProductProvider::class, paginationEnabled: false),
        new Get(provider: ProductProvider::class),
        new Post(input: TrackProduct::class, processor: TrackProductProcessor::class),
        new Patch(denormalizationContext: ['groups' => ['product:write']], provider: ProductProvider::class, processor: UpdateProductProcessor::class),
        new Delete(),
        new Post(uriTemplate: '/products/{id}/check', status: 202, input: false, read: false, processor: CheckProductProcessor::class, name: 'product_check', description: 'Pide leer el precio ahora.'),
        new Post(uriTemplate: '/products/{id}/prices', status: 200, input: ManualPrice::class, read: false, processor: ManualPriceProcessor::class, name: 'product_price', description: 'Apunta un precio a mano.'),
        new Post(uriTemplate: '/products/{id}/buy', status: 200, input: BuyProduct::class, read: false, processor: BuyProductProcessor::class, name: 'product_buy', description: 'Marca el producto como comprado. No mueve dinero en Flowt.'),
        new Post(uriTemplate: '/products/{id}/discard', status: 200, input: false, read: false, processor: TransitionProductProcessor::class, name: 'product_discard', description: 'Ya no lo quieres.'),
        new Post(uriTemplate: '/products/{id}/resume', status: 200, input: false, read: false, processor: TransitionProductProcessor::class, name: 'product_resume', description: 'Vuelve a vigilarlo.'),
    ],
    normalizationContext: ['groups' => ['product:read'], 'skip_null_values' => false],
)]
class Product
{
    public const string WATCHING = 'watching';
    public const string READY = 'ready';
    public const string BOUGHT = 'bought';
    public const string DISCARDED = 'discarded';

    public const string IDEALO_REF = '#^(\d{8,14}|https://www\.idealo\.es/precios/\d+(/\S*)?)$#D';
    public const string IDEALO_HELP = 'Pega el enlace de un producto de idealo.es o su código de barras.';

    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    #[Groups(['product:read', 'alert:read'])]
    private Uuid $id;

    #[ORM\Column(length: 16)]
    #[Groups(['product:read'])]
    private string $status = self::WATCHING;

    #[ORM\Column(length: 1000, nullable: true)]
    #[Groups(['product:read'])]
    private ?string $imageUrl = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Positive]
    #[Assert\LessThanOrEqual(100_000_000)]
    #[Groups(['product:read', 'product:write'])]
    #[ApiProperty(description: 'Precio objetivo en céntimos. Sin él, el radar decide con el historial.')]
    private ?int $targetPriceMinor = null;

    #[ORM\Column(length: 64, nullable: true)]
    #[Assert\Length(max: 64)]
    #[Groups(['product:read', 'product:write'])]
    #[ApiProperty(description: 'Hucha de Flowt de la que saldría el dinero.')]
    private ?string $walletId = null;

    #[ORM\Column]
    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(100_000_000)]
    #[Groups(['product:read', 'product:write'])]
    #[ApiProperty(description: 'Lo que quieres dejar sin tocar en la hucha, en céntimos.')]
    private int $reserveMinor = 0;

    #[ORM\Column(nullable: true)]
    #[Groups(['product:read'])]
    private ?int $currentPriceMinor = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['product:read'])]
    private ?int $boughtPriceMinor = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['product:read'])]
    private ?\DateTimeImmutable $closedAt = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['product:read'])]
    private ?\DateTimeImmutable $lastCheckedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $nextCheckAt = null;

    #[ORM\Column(length: 200, nullable: true)]
    #[Groups(['product:read'])]
    private ?string $lastError = null;

    /** La tienda ha dicho que no queda. El último precio se conserva, pero ya no sirve para comprar. */
    #[ORM\Column(options: ['default' => false])]
    private bool $soldOut = false;

    #[ORM\Column]
    private int $failures = 0;

    #[ORM\Column(length: 500, nullable: true)]
    #[Assert\Length(max: 500)]
    #[Assert\Regex(pattern: self::IDEALO_REF, message: self::IDEALO_HELP)]
    #[Groups(['product:read', 'product:write'])]
    #[ApiProperty(description: 'Enlace de idealo.es o código de barras, para cuando la tienda no deja leer.')]
    private ?string $idealoRef = null;

    /** Último intento, haya salido bien o mal: idealo se lee como mucho una vez al día. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $idealoCheckedAt = null;

    /** La última lectura de idealo bajaba más de un 40 % y espera a que otra lo confirme. */
    #[ORM\Column(options: ['default' => false])]
    private bool $pendingDrop = false;

    #[ORM\Column(length: 16, nullable: true)]
    #[Groups(['product:read'])]
    private ?string $priceSource = null;

    #[ORM\Column(length: 32, nullable: true)]
    #[Groups(['product:read'])]
    private ?string $priceShop = null;

    #[Groups(['product:read'])]
    private ?Assessment $assessment = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private Account $owner,
        #[ORM\Column(length: 200)]
        #[Assert\NotBlank]
        #[Assert\Length(max: 200)]
        #[Groups(['product:read', 'product:write', 'alert:read'])]
        private string $name,
        #[ORM\Column(type: 'text', nullable: true)]
        #[Groups(['product:read'])]
        private ?string $url,
        #[ORM\Column]
        #[Groups(['product:read'])]
        private \DateTimeImmutable $createdAt,
    ) {
        $this->id = Uuid::v7();
        $this->nextCheckAt = null === $url ? null : $createdAt;
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getOwner(): Account
    {
        return $this->owner;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): void
    {
        $this->name = $name;
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    #[Groups(['product:read'])]
    public function getStore(): ?string
    {
        $host = null === $this->url ? null : parse_url($this->url, \PHP_URL_HOST);

        return \is_string($host) ? preg_replace('/^www\./', '', strtolower($host)) : null;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    /** Solo lo llama el workflow «product». */
    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    public function isOpen(): bool
    {
        return \in_array($this->status, [self::WATCHING, self::READY], true);
    }

    public function getImageUrl(): ?string
    {
        return $this->imageUrl;
    }

    public function setImageUrl(?string $imageUrl): void
    {
        $this->imageUrl = $imageUrl;
    }

    public function getTargetPriceMinor(): ?int
    {
        return $this->targetPriceMinor;
    }

    public function setTargetPriceMinor(?int $targetPriceMinor): void
    {
        $this->targetPriceMinor = $targetPriceMinor;
    }

    public function getWalletId(): ?string
    {
        return $this->walletId;
    }

    public function setWalletId(?string $walletId): void
    {
        $this->walletId = $walletId;
    }

    public function getReserveMinor(): int
    {
        return $this->reserveMinor;
    }

    public function setReserveMinor(int $reserveMinor): void
    {
        $this->reserveMinor = $reserveMinor;
    }

    public function getCurrentPriceMinor(): ?int
    {
        return $this->currentPriceMinor;
    }

    public function getBoughtPriceMinor(): ?int
    {
        return $this->boughtPriceMinor;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLastCheckedAt(): ?\DateTimeImmutable
    {
        return $this->lastCheckedAt;
    }

    public function getNextCheckAt(): ?\DateTimeImmutable
    {
        return $this->nextCheckAt;
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    public function getAssessment(): ?Assessment
    {
        return $this->assessment;
    }

    public function setAssessment(Assessment $assessment): void
    {
        $this->assessment = $assessment;
    }

    public function priceSeen(int $priceMinor, string $source, ?string $shop = null): void
    {
        $this->currentPriceMinor = $priceMinor;
        $this->priceSource = $source;
        $this->priceShop = $shop;
        $this->pendingDrop = false;
        $this->soldOut = false;
    }

    public function getPriceSource(): ?string
    {
        return $this->priceSource;
    }

    public function getPriceShop(): ?string
    {
        return $this->priceShop;
    }

    public function getIdealoRef(): ?string
    {
        return $this->idealoRef;
    }

    public function setIdealoRef(?string $idealoRef): void
    {
        $idealoRef = '' === $idealoRef ? null : $idealoRef;
        if ($idealoRef === $this->idealoRef) {
            return;
        }
        $this->idealoRef = $idealoRef;
        $this->pendingDrop = false;
        if (null !== $idealoRef && $this->isOpen()) {
            $this->nextCheckAt ??= $this->createdAt;
        } elseif (null === $this->url) {
            $this->nextCheckAt = null;
        }
    }

    public function canReadIdealo(\DateTimeImmutable $now): bool
    {
        return null === $this->idealoCheckedAt || $this->idealoCheckedAt <= $now->modify('-1 day');
    }

    public function idealoAttempted(\DateTimeImmutable $now): void
    {
        $this->idealoCheckedAt = $now;
    }

    /** Ya se ha leído idealo hoy: se deja todo como está hasta mañana. */
    public function waitForIdealo(\DateTimeImmutable $now): void
    {
        $this->lastCheckedAt = $now;
        $this->nextCheckAt = ($this->idealoCheckedAt ?? $now)->modify('+1 day');
    }

    /** RADAR-PRECIO-6: una bajada de más del 40 % solo vale si la lectura siguiente la repite. */
    public function holdsDrop(int $priceMinor): bool
    {
        if ($this->pendingDrop || null === $this->currentPriceMinor || $priceMinor * 10 >= $this->currentPriceMinor * 6) {
            return false;
        }
        $this->pendingDrop = true;

        return true;
    }

    public function isSoldOut(): bool
    {
        return $this->soldOut;
    }

    public function checkedSoldOut(\DateTimeImmutable $now): void
    {
        $this->checkSucceeded($now);
        $this->soldOut = true;
    }

    public function checkSucceeded(\DateTimeImmutable $now): void
    {
        $this->lastCheckedAt = $now;
        $this->lastError = null;
        $this->failures = 0;
        $this->nextCheckAt = $now->modify('+1 day');
    }

    /** Un fallo no borra el último precio; espacia los intentos hasta una semana. */
    public function checkFailed(string $reason, \DateTimeImmutable $now): void
    {
        $this->lastCheckedAt = $now;
        $this->lastError = mb_substr($reason, 0, 200);
        ++$this->failures;
        $this->nextCheckAt = $now->modify(\sprintf('+%d days', min(7, $this->failures)));
    }

    public function close(\DateTimeImmutable $now, ?int $boughtPriceMinor = null): void
    {
        $this->closedAt = $now;
        $this->boughtPriceMinor = $boughtPriceMinor;
        $this->nextCheckAt = null;
    }

    public function reopen(\DateTimeImmutable $now): void
    {
        $this->closedAt = null;
        $this->boughtPriceMinor = null;
        $this->lastError = null;
        $this->failures = 0;
        $this->nextCheckAt = null === $this->url && null === $this->idealoRef ? null : $now;
    }
}
