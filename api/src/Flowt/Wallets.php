<?php

namespace App\Flowt;

use App\Aether\Aether;
use App\Aether\AetherUnavailable;
use App\Dto\Wallet;
use App\Entity\Account;
use App\Security\AuthMode;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/** Las huchas de una cuenta, con una caché corta para no llamar a Flowt en cada pantalla. Cambiar de token cambia la clave. */
final class Wallets
{
    private const int TTL = 120;

    public function __construct(
        private readonly FlowtClient $flowt,
        private readonly TokenVault $vault,
        private readonly CacheInterface $cache,
        private readonly AuthMode $mode,
        private readonly Aether $aether,
    ) {
    }

    /**
     * @return list<Wallet>
     *
     * @throws FlowtUnavailable
     */
    public function of(Account $account): array
    {
        $encrypted = $account->getFlowtToken();
        if (null === $encrypted) {
            return [];
        }
        // Se mira antes que la caché: sin Flowt no se enseña ni el último saldo conocido.
        try {
            if ($this->mode->isAether() && !$this->aether->hasAccess($account->getId(), 'flowt')) {
                throw new FlowtUnavailable('Tu cuenta de Aether no tiene acceso a Flowt.', true);
            }
        } catch (AetherUnavailable) {
            throw new FlowtUnavailable('Flowt no responde ahora mismo.');
        }

        return $this->cache->get('wallets.'.hash('xxh128', $account->getUserIdentifier().$encrypted), function (ItemInterface $item) use ($encrypted): array {
            $item->expiresAfter(self::TTL);
            $token = $this->vault->decrypt($encrypted) ?? throw new FlowtUnavailable('Hay que volver a conectar Flowt.', true);

            return $this->flowt->wallets($token);
        });
    }
}
