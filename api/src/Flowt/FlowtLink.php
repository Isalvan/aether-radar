<?php

namespace App\Flowt;

use App\Aether\Aether;
use App\Aether\AetherUnavailable;
use App\Entity\Account;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

/** Conecta Radar con Flowt sin pedir nada: las dos son de Aether y Radar solo pide leer. */
final class FlowtLink
{
    private const string RENEW_BEFORE = '+30 days';

    public function __construct(
        private readonly Aether $aether,
        private readonly TokenVault $vault,
        private readonly EntityManagerInterface $entityManager,
        private readonly LockFactory $locks,
        private readonly ClockInterface $clock,
    ) {
    }

    /** Conecta o desconecta según lo que tenga la cuenta en Aether. Si no se puede saber, sigue como estaba. */
    public function ensure(Account $account, #[\SensitiveParameter] string $session): void
    {
        try {
            $current = $account->hasFlowtUntil($this->clock->now()->modify(self::RENEW_BEFORE)) && $this->aether->hasAccess($account->getId(), 'flowt');
        } catch (AetherUnavailable) {
            return;
        }
        if (!$current) {
            $this->replace($account, $session, $account->getFlowtToken());
        }
    }

    /** @param string|null $old el token cifrado que ya no sirve; si otra petición lo ha cambiado, no se cambia otra vez */
    public function replace(Account $account, #[\SensitiveParameter] string $session, ?string $old): void
    {
        $lock = $this->locks->createLock('flowt-link-'.$account->getUserIdentifier(), 60);
        $lock->acquire(true);
        try {
            $this->entityManager->refresh($account);
            if ($account->getFlowtToken() !== $old) {
                return;
            }
            $oldId = $account->getFlowtTokenId();
            $grant = $this->aether->grantFlowt($session);
            if (null === $grant) {
                $account->forgetFlowt();
            } else {
                $account->connectFlowt($this->vault->encrypt($grant->token), $grant->id, $grant->expiresAt);
            }
            $this->entityManager->flush();
            if (null !== $oldId) {
                $this->aether->revokeFlowt($session, $oldId);
            }
        } catch (AetherUnavailable) {
            // Radar funciona sin huchas; se vuelve a intentar la próxima vez que se abra.
        } finally {
            $lock->release();
        }
    }
}
