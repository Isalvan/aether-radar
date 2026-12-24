<?php

namespace App\Dto;

use App\Entity\Product;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

final class TrackProduct
{
    #[Assert\Length(max: 2000)]
    #[Assert\Url(protocols: ['http', 'https'], requireTld: true, message: 'Pega un enlace completo, con https://.', tldMessage: 'Ese enlace no es de una tienda.')]
    public ?string $url = null;

    #[Assert\Length(max: 200)]
    public ?string $name = null;

    #[Assert\Length(max: 500)]
    #[Assert\Regex(pattern: Product::IDEALO_REF, message: Product::IDEALO_HELP)]
    public ?string $idealoRef = null;

    #[Assert\Positive]
    #[Assert\LessThanOrEqual(100_000_000)]
    public ?int $priceMinor = null;

    #[Assert\Positive]
    #[Assert\LessThanOrEqual(100_000_000)]
    public ?int $targetPriceMinor = null;

    #[Assert\Length(max: 64)]
    public ?string $walletId = null;

    #[Assert\PositiveOrZero]
    #[Assert\LessThanOrEqual(100_000_000)]
    public int $reserveMinor = 0;

    #[Assert\Callback]
    public function hasSomethingToTrack(ExecutionContextInterface $context): void
    {
        if ('' !== trim((string) $this->url)) {
            return;
        }
        if ('' === trim((string) $this->name)) {
            $context->buildViolation('Pon un enlace o un nombre.')->atPath('name')->addViolation();
        }
        if (null === $this->priceMinor && '' === trim((string) $this->idealoRef)) {
            $context->buildViolation('Sin enlace, hace falta el precio actual.')->atPath('priceMinor')->addViolation();
        }
    }
}
