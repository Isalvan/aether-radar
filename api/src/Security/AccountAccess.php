<?php

namespace App\Security;

use App\Aether\Aether;
use App\Aether\AetherUnavailable;
use App\Entity\Account;

/** Si Radar puede trabajar para una cuenta sin que esté delante. Lo decide Aether. */
final class AccountAccess
{
    public function __construct(private readonly AuthMode $mode, private readonly Aether $aether)
    {
    }

    public function allows(Account $account): bool
    {
        try {
            return !$this->mode->isAether() || $this->aether->hasAccess($account->getId());
        } catch (AetherUnavailable) {
            // Ante la duda no se trabaja: ya se hará en la siguiente vuelta.
            return false;
        }
    }
}
