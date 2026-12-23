<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Dto\Config;
use App\Security\AuthMode;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** @implements ProviderInterface<Config> */
final class ConfigProvider implements ProviderInterface
{
    public function __construct(
        private readonly AuthMode $mode,
        #[Autowire('%env(DEFAULT_URI)%')]
        private readonly string $publicUrl,
        #[Autowire('%env(AETHER_API_URL)%')]
        private readonly string $apiUrl,
        #[Autowire('%env(AETHER_HUB_URL)%')]
        private readonly string $hubUrl,
        #[Autowire('%env(AETHER_XSRF_COOKIE)%')]
        private readonly string $xsrfCookie,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Config
    {
        return new Config($this->mode->value, $this->publicUrl, $this->apiUrl, $this->hubUrl, $this->xsrfCookie);
    }
}
