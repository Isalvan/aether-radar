<?php

namespace App\Security;

use App\Entity\Account;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;

final class AccountTokens implements AccessTokenHandlerInterface
{
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly ClockInterface $clock)
    {
    }

    public static function generate(): string
    {
        return 'radar_'.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        $account = $this->entityManager->getRepository(Account::class)->findOneBy(['tokenHash' => Account::hashToken($accessToken)]);
        if (null === $account || $account->isExpired($this->clock->now())) {
            throw new BadCredentialsException('Token no válido.');
        }

        return new UserBadge($account->getUserIdentifier(), static fn (): Account => $account);
    }
}
