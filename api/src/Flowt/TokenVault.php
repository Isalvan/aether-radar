<?php

namespace App\Flowt;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final class TokenVault
{
    private string $key;

    public function __construct(#[Autowire('%kernel.secret%')] #[\SensitiveParameter] string $secret)
    {
        if ('' === $secret) {
            throw new \LogicException('Falta APP_SECRET.');
        }
        $this->key = sodium_crypto_generichash('aether-radar/flowt-token', hash('sha256', $secret, true), \SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    public function encrypt(#[\SensitiveParameter] string $token): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce.sodium_crypto_secretbox($token, $nonce, $this->key));
    }

    /** Null si se cifró con otro APP_SECRET. */
    public function decrypt(string $encrypted): ?string
    {
        $raw = base64_decode($encrypted, true);
        if (false === $raw || \strlen($raw) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $token = sodium_crypto_secretbox_open(substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $this->key);

        return false === $token ? null : $token;
    }
}
