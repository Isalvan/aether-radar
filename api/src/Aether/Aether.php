<?php

namespace App\Aether;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/** El backend de Aether: de quién es una sesión, quién puede usar Radar y los permisos para leer Flowt. */
final class Aether
{
    private const int IDENTITY_TTL = 60;
    private const int TOKEN_DAYS = 90;

    public function __construct(
        #[Autowire(service: 'app.aether_client')]
        private readonly HttpClientInterface $client,
        private readonly CacheItemPoolInterface $cache,
        #[Autowire('%env(AETHER_API_URL)%')]
        private readonly string $api,
        #[Autowire('%env(AETHER_APP_KEY)%')]
        private readonly string $app,
        #[Autowire('%env(AETHER_SESSION_COOKIE)%')]
        private readonly string $sessionCookie,
        #[Autowire('%env(AETHER_XSRF_COOKIE)%')]
        private readonly string $xsrfCookie,
        #[Autowire('%env(DEFAULT_URI)%')]
        private readonly string $publicUrl,
    ) {
    }

    /**
     * @return Identity|null null si la sesión no vale
     *
     * @throws AetherUnavailable
     */
    public function identify(#[\SensitiveParameter] string $session): ?Identity
    {
        $item = $this->cache->getItem('aether.session.'.hash('sha256', $session));
        $known = $item->get();
        if ($item->isHit() && $known instanceof Identity) {
            return $known;
        }

        $response = $this->request('GET', '/api/v1/auth/me', $session);
        if (401 === $this->status($response)) {
            return null;
        }
        $user = $this->data($response, 200)['user'] ?? null;
        if (!\is_array($user) || !\is_string($user['id'] ?? null) || !Uuid::isValid($user['id']) || !\is_string($user['name'] ?? null)) {
            throw new AetherUnavailable('Aether ha dado una respuesta que no entiendo.');
        }
        $identity = new Identity($user['id'], $user['name']);
        $this->cache->save($item->set($identity)->expiresAfter(self::IDENTITY_TTL));

        // Aether alarga la sesión en cada uso, pero solo si el navegador recibe la cookie nueva.
        return $identity->renewedBy(array_values(array_filter($this->cookies($response), fn (Cookie $c): bool => \in_array($c->getName(), [$this->sessionCookie, $this->xsrfCookie], true))));
    }

    /**
     * Sin caché: al quitar una aplicación en el Hub se corta en la siguiente petición.
     *
     * @param string|null $app null para Radar
     *
     * @throws AetherUnavailable
     */
    public function hasAccess(Uuid $user, ?string $app = null): bool
    {
        $access = $this->data($this->request('GET', '/api/v1/applications/'.($app ?? $this->app).'/access/'.$user->toRfc4122()), 200)['access'] ?? null;

        return \is_bool($access) ? $access : throw new AetherUnavailable('Aether ha dado una respuesta que no entiendo.');
    }

    /**
     * @return FlowtGrant|null null si esa cuenta no tiene Flowt
     *
     * @throws AetherUnavailable
     */
    public function grantFlowt(#[\SensitiveParameter] string $session): ?FlowtGrant
    {
        $response = $this->write('POST', '/api/v1/account/mcp-tokens', $session, [
            'application' => 'flowt', 'name' => 'Aether Radar', 'write' => false, 'expires_in_days' => self::TOKEN_DAYS,
        ]);
        if (403 === $this->status($response)) {
            return null;
        }
        $grant = $this->data($response, 201)['data'] ?? null;
        try {
            if (\is_array($grant) && \is_string($grant['token'] ?? null) && \is_scalar($grant['id'] ?? null) && \is_string($grant['expires_at'] ?? null)) {
                return new FlowtGrant((string) $grant['id'], $grant['token'], new \DateTimeImmutable($grant['expires_at']));
            }
        } catch (\DateMalformedStringException) {
        }
        throw new AetherUnavailable('Aether ha dado una respuesta que no entiendo.');
    }

    /** @throws AetherUnavailable */
    public function revokeFlowt(#[\SensitiveParameter] string $session, string $id): void
    {
        $this->status($this->write('DELETE', '/api/v1/account/mcp-tokens/'.rawurlencode($id), $session));
    }

    /** @param array<string, mixed>|null $body */
    private function write(string $method, string $path, #[\SensitiveParameter] string $session, ?array $body = null): ResponseInterface
    {
        $response = $this->request('GET', '/sanctum/csrf-cookie', $session);
        if ($this->status($response) >= 300) {
            throw new AetherUnavailable('Aether no responde ahora mismo.');
        }
        $xsrf = '';
        foreach ($this->cookies($response) as $cookie) {
            $value = rawurldecode((string) $cookie->getValue());
            if ($cookie->getName() === $this->sessionCookie) {
                $session = $value;
            } elseif ($cookie->getName() === $this->xsrfCookie) {
                $xsrf = $value;
            }
        }

        return $this->request($method, $path, $session, ['X-XSRF-TOKEN' => $xsrf, 'Origin' => $this->origin()], $body);
    }

    public function origin(): string
    {
        return preg_replace('~^(\w+://[^/]+).*$~', '$1', $this->publicUrl) ?? '';
    }

    /**
     * @param array<string, string>     $headers
     * @param array<string, mixed>|null $body
     */
    private function request(string $method, string $path, #[\SensitiveParameter] ?string $session = null, array $headers = [], ?array $body = null): ResponseInterface
    {
        $headers['Accept'] = 'application/json';
        if (null !== $session) {
            $headers['Cookie'] = $this->sessionCookie.'='.rawurlencode($session);
        }
        try {
            return $this->client->request($method, rtrim($this->api, '/').$path, ['headers' => $headers] + (null === $body ? [] : ['json' => $body]));
        } catch (ExceptionInterface $e) {
            throw new AetherUnavailable('Aether no responde ahora mismo.', previous: $e);
        }
    }

    private function status(ResponseInterface $response): int
    {
        try {
            return $response->getStatusCode();
        } catch (ExceptionInterface $e) {
            throw new AetherUnavailable('Aether no responde ahora mismo.', previous: $e);
        }
    }

    /** @return array<mixed> */
    private function data(ResponseInterface $response, int $expected): array
    {
        if ($expected !== $this->status($response)) {
            throw new AetherUnavailable('Aether no responde ahora mismo.');
        }
        try {
            return $response->toArray();
        } catch (ExceptionInterface $e) {
            throw new AetherUnavailable('Aether no responde ahora mismo.', previous: $e);
        }
    }

    /** @return list<Cookie> */
    private function cookies(ResponseInterface $response): array
    {
        return array_map(static fn (string $raw): Cookie => Cookie::fromString($raw), $response->getHeaders(false)['set-cookie'] ?? []);
    }
}
