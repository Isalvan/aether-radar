<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'account')]
class Account implements UserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid')]
    private Uuid $id;

    /** Cifrado con sodium; nunca sale por la API. */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $flowtToken = null;

    /** El que hay que borrar en Aether al renovar; null si se puso a mano. */
    #[ORM\Column(length: 40, nullable: true)]
    private ?string $flowtTokenId = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $flowtTokenExpiresAt = null;

    public function __construct(
        #[ORM\Column(length: 80)]
        private string $name,
        /** Solo con AUTH_MODE=token. Las cuentas se buscan por él en la base de datos. @phpstan-ignore property.onlyWritten */
        #[ORM\Column(length: 64, unique: true, nullable: true)]
        private ?string $tokenHash,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
    ) {
        $this->id = Uuid::v7();
    }

    public static function hashToken(#[\SensitiveParameter] string $token): string
    {
        return hash('sha256', $token);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function rename(string $name): void
    {
        $this->name = $name;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function rotateToken(#[\SensitiveParameter] string $token): void
    {
        $this->tokenHash = self::hashToken($token);
    }

    public function getFlowtToken(): ?string
    {
        return $this->flowtToken;
    }

    public function getFlowtTokenId(): ?string
    {
        return $this->flowtTokenId;
    }

    /** Un token puesto a mano no dice cuándo caduca. */
    public function hasFlowtUntil(\DateTimeImmutable $moment): bool
    {
        return null !== $this->flowtToken && (null === $this->flowtTokenExpiresAt || $this->flowtTokenExpiresAt > $moment);
    }

    public function connectFlowt(string $encrypted, ?string $tokenId = null, ?\DateTimeImmutable $expiresAt = null): void
    {
        $this->flowtToken = $encrypted;
        $this->flowtTokenId = $tokenId;
        $this->flowtTokenExpiresAt = $expiresAt?->setTimezone(new \DateTimeZone(date_default_timezone_get()));
    }

    public function forgetFlowt(): void
    {
        $this->flowtToken = $this->flowtTokenId = $this->flowtTokenExpiresAt = null;
    }

    public function getRoles(): array
    {
        return ['ROLE_USER'];
    }

    public function eraseCredentials(): void
    {
    }

    public function getUserIdentifier(): string
    {
        return $this->id->toRfc4122();
    }
}
