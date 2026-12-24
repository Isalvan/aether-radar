<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Dto\Config;
use App\Security\AuthMode;
use App\Tracking\IdealoClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** @implements ProviderInterface<Config> */
final class ConfigProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthMode $mode,
        private readonly IdealoClient $idealo,
        #[Autowire('%env(DEFAULT_URI)%')]
        private readonly string $publicUrl,
        #[Autowire('%env(AETHER_API_URL)%')]
        private readonly string $apiUrl,
        #[Autowire('%env(AETHER_HUB_URL)%')]
        private readonly string $hubUrl,
        #[Autowire('%env(AETHER_XSRF_COOKIE)%')]
        private readonly string $xsrfCookie,
        #[Autowire('%env(SENTRY_DSN)%')]
        private readonly string $sentryDsn,
        #[Autowire('%env(default::SENTRY_RELEASE)%')]
        private readonly ?string $release,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Config
    {
        // Con la clave de Sentry solo se pueden enviar avisos: puede verla el navegador. Sin ella no se menciona.
        $sentryDsn = $this->sentryDsn ?: null;

        return new Config($this->mode->value, $this->publicUrl, $this->apiUrl, $this->hubUrl, $this->xsrfCookie, $sentryDsn, $sentryDsn ? $this->release : null, $this->idealo->enabled() ?: null);
    }
}
