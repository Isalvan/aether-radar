<?php

namespace App\Flowt;

use App\Demo\DemoData;
use App\Dto\Wallet;
use App\Entity\Account;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/** Las huchas de una cuenta, con una caché corta para no llamar a Flowt en cada pantalla. */
final class Wallets
{
    private const int TTL = 120;

    public function __construct(
        private readonly FlowtClient $flowt,
        private readonly TokenVault $vault,
        private readonly CacheInterface $cache,
    ) {
    }

    /**
     * @return list<Wallet>
     *
     * @throws FlowtUnavailable
     */
    public function of(Account $account): array
    {
        if ($account->isDemo()) {
            return DemoData::wallets();
        }
        $encrypted = $account->getFlowtToken();
        if (null === $encrypted) {
            return [];
        }

        return $this->cache->get($this->key($account), function (ItemInterface $item) use ($encrypted): array {
            $item->expiresAfter(self::TTL);
            $token = $this->vault->decrypt($encrypted) ?? throw new FlowtUnavailable('Hay que volver a conectar Flowt.', true);

            return $this->flowt->wallets($token);
        });
    }

    public function forget(Account $account): void
    {
        $this->cache->delete($this->key($account));
    }

    private function key(Account $account): string
    {
        return 'wallets.'.$account->getUserIdentifier();
    }
}
