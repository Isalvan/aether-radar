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

    public function __construct(
        #[ORM\Column(length: 80)]
        private string $name,
        /** Las cuentas se buscan por él en la base de datos. @phpstan-ignore property.onlyWritten */
        #[ORM\Column(length: 64, unique: true)]
        private string $tokenHash,
        #[ORM\Column]
        private \DateTimeImmutable $createdAt,
        #[ORM\Column]
        private bool $demo = false,
        #[ORM\Column(nullable: true)]
        private ?\DateTimeImmutable $expiresAt = null,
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

    public function isDemo(): bool
    {
        return $this->demo;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function isExpired(\DateTimeImmutable $now): bool
    {
        return null !== $this->expiresAt && $this->expiresAt <= $now;
    }

    public function rotateToken(#[\SensitiveParameter] string $token): void
    {
        $this->tokenHash = self::hashToken($token);
    }

    public function getFlowtToken(): ?string
    {
        return $this->flowtToken;
    }

    public function setFlowtToken(?string $encrypted): void
    {
        $this->flowtToken = $encrypted;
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
