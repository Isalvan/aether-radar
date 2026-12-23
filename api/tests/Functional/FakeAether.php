<?php

namespace App\Tests\Functional;

use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Un Aether de mentira con memoria. Rechaza lo que rechazaría el de verdad: sesiones cerradas,
 * escrituras sin XSRF o sin Origin, aplicaciones sin acceso y tokens que no ha emitido.
 */
final class FakeAether
{
    public const string API = 'https://api.aether.test';
    public const string RADAR = 'https://radar.aether.test';
    public const string SESSION = 'aetherbackend-session';

    public const string ME = 'GET /api/v1/auth/me';
    public const string ACCESS = 'GET /api/v1/applications/radar/access';
    public const string FLOWT_ACCESS = 'GET /api/v1/applications/flowt/access';
    public const string CSRF = 'GET /sanctum/csrf-cookie';
    public const string CREATE_TOKEN = 'POST /api/v1/account/mcp-tokens';
    public const string DELETE_TOKEN = 'DELETE /api/v1/account/mcp-tokens';

    /** @var array<string, array{name: string, apps: list<string>, euros: float}> apps: a las que tiene acceso */
    private array $users = [];

    /** @var array<string, string> valor de la cookie => sesión; Aether cambia el valor en cada respuesta y los anteriores siguen valiendo */
    private array $cookies = [];

    /** @var array<string, string> sesión => usuario */
    private array $sessions = [];

    /** @var array<string, list<string>> sesión => valores XSRF entregados */
    private array $xsrf = [];

    /** @var array<int|string, array{user: string, secret: string, expiresAt: \DateTimeImmutable}> */
    private array $tokens = [];

    /** @var array<string, int> petición => código que devuelve; 0 si no llega a responder */
    private array $failures = [];

    /** @var list<array{call: string, path: string, headers: array<string, string>, cookies: array<string, string>, json: mixed}> */
    private array $requests = [];

    /** @var list<string> tokens con los que se ha llamado a Flowt */
    private array $flowtCalls = [];
    private ?int $flowtFailure = null;
    private string $tokenLifetime = '+90 days';
    private int $counter = 0;

    /** @param list<string> $apps */
    public function user(string $id, string $name, array $apps = ['flowt', 'radar'], float $euros = 320): void
    {
        $this->users[$id] = ['name' => $name, 'apps' => $apps, 'euros' => $euros];
    }

    /** Devuelve el valor de la cookie de sesión. */
    public function login(string $userId): string
    {
        $session = 'sesion-'.++$this->counter;
        $this->sessions[$session] = $userId;
        $this->xsrf[$session] = [];

        return $this->rotate($session);
    }

    public function closeSessions(): void
    {
        $this->sessions = [];
    }

    public function grant(string $userId, string $app): void
    {
        $this->users[$userId]['apps'] = array_values(array_unique([...$this->users[$userId]['apps'], $app]));
    }

    public function revoke(string $userId, string $app): void
    {
        $this->users[$userId]['apps'] = array_values(array_diff($this->users[$userId]['apps'], [$app]));
    }

    public function setEuros(string $userId, float $euros): void
    {
        $this->users[$userId]['euros'] = $euros;
    }

    /** Con 0 la petición no llega a tener respuesta. */
    public function fail(string $call, int $status = 0): void
    {
        $this->failures[$call] = $status;
    }

    public function failAll(int $status = 0): void
    {
        foreach ([self::ME, self::ACCESS, self::FLOWT_ACCESS, self::CSRF, self::CREATE_TOKEN, self::DELETE_TOKEN] as $call) {
            $this->fail($call, $status);
        }
    }

    public function recover(): void
    {
        $this->failures = [];
        $this->flowtFailure = null;
    }

    /** Con 0 Flowt no llega a responder. */
    public function failFlowt(int $status = 0): void
    {
        $this->flowtFailure = $status;
    }

    /** Lo que durarán los tokens que se pidan a partir de ahora. */
    public function tokensLast(string $modifier): void
    {
        $this->tokenLifetime = $modifier;
    }

    public function forgetTokens(): void
    {
        $this->tokens = [];
    }

    /** @return list<string> */
    public function liveTokenIds(): array
    {
        return array_map(strval(...), array_keys($this->tokens));
    }

    /** @return list<string> */
    public function secrets(): array
    {
        return array_column($this->tokens, 'secret');
    }

    /** @return list<string> */
    public function flowtCalls(): array
    {
        return $this->flowtCalls;
    }

    /** @return list<array{call: string, path: string, headers: array<string, string>, cookies: array<string, string>, json: mixed}> */
    public function requests(?string $call = null): array
    {
        return array_values(array_filter($this->requests, static fn (array $request): bool => null === $call || $call === $request['call']));
    }

    public function client(): MockHttpClient
    {
        return new MockHttpClient($this->answer(...));
    }

    public function flowtClient(): MockHttpClient
    {
        return new MockHttpClient($this->answerFlowt(...));
    }

    /** @param array<string, mixed> $options */
    private function answer(string $method, string $url, array $options): ResponseInterface
    {
        if (!str_starts_with($url, self::API.'/')) {
            throw new \LogicException("A Aether se le llama con su dirección completa, no con $url.");
        }
        $path = (string) parse_url($url, \PHP_URL_PATH);
        $tokenId = 1 === preg_match('~^/api/v1/account/mcp-tokens/([^/]+)$~', $path, $match) ? $match[1] : null;
        [, $app, $asked] = 1 === preg_match('~^/api/v1/applications/([^/]+)/access/([^/]+)$~', $path, $match) ? $match : [null, null, null];
        $call = match (true) {
            null !== $asked => "$method /api/v1/applications/$app/access",
            null !== $tokenId => $method.' /api/v1/account/mcp-tokens',
            default => $method.' '.$path,
        };
        $headers = $this->headers($options);
        $cookies = $this->parseCookies($headers['cookie'] ?? '');
        $this->requests[] = [
            'call' => $call,
            'path' => $path,
            'headers' => $headers,
            'cookies' => $cookies,
            'json' => json_decode(\is_string($options['body'] ?? null) ? $options['body'] : '', true),
        ];

        if (isset($this->failures[$call])) {
            return $this->failure($this->failures[$call]);
        }
        if (null !== $asked && 'GET' === $method) {
            return new JsonMockResponse(['access' => \in_array($app, $this->users[$asked]['apps'] ?? [], true)]);
        }
        $session = $this->cookies[$cookies[self::SESSION] ?? ''] ?? null;
        $userId = $this->sessions[$session ?? ''] ?? null;
        if (self::CSRF === $call) {
            return new MockResponse('', ['http_code' => 204, 'response_headers' => $this->setCookies($session ?? 'anonima')]);
        }
        if (null === $session || null === $userId) {
            return new JsonMockResponse(['message' => 'Unauthenticated.'], ['http_code' => 401]);
        }
        if ('GET' !== $method && (!\in_array($headers['x-xsrf-token'] ?? '', $this->xsrf[$session], true) || self::RADAR !== ($headers['origin'] ?? ''))) {
            return new JsonMockResponse(['message' => 'CSRF token mismatch.'], ['http_code' => 419]);
        }

        return match ($call) {
            self::ME => new JsonMockResponse(
                ['user' => ['id' => $userId, 'name' => $this->users[$userId]['name'], 'email' => 'cuenta@aether.test', 'status' => 'active']],
                ['response_headers' => $this->setCookies($session)],
            ),
            self::CREATE_TOKEN => $this->createToken($userId, $this->requests[array_key_last($this->requests)]['json']),
            self::DELETE_TOKEN => $this->deleteToken($userId, (string) $tokenId),
            default => new JsonMockResponse(['message' => 'Not Found'], ['http_code' => 404]),
        };
    }

    private function createToken(string $userId, mixed $body): MockResponse
    {
        $application = \is_array($body) && \is_string($body['application'] ?? null) ? $body['application'] : '';
        if (!\in_array($application, $this->users[$userId]['apps'], true)) {
            return new JsonMockResponse(['message' => 'No tienes acceso a esta aplicación.'], ['http_code' => 403]);
        }
        $id = (string) ++$this->counter;
        $secret = $id.'|secreto-de-flowt-'.bin2hex(random_bytes(8));
        $expiresAt = new \DateTimeImmutable($this->tokenLifetime);
        $this->tokens[$id] = ['user' => $userId, 'secret' => $secret, 'expiresAt' => $expiresAt];

        return new JsonMockResponse(['data' => [
            'id' => $id,
            'name' => $body['name'] ?? '',
            'application' => $application,
            'write' => $body['write'] ?? false,
            'created_at' => (new \DateTimeImmutable())->format('Y-m-d\TH:i:s.u\Z'),
            'expires_at' => $expiresAt->format('Y-m-d\TH:i:s.u\Z'),
            'last_used_at' => null,
            'token' => $secret,
        ]], ['http_code' => 201]);
    }

    private function deleteToken(string $userId, string $id): MockResponse
    {
        if ($userId !== ($this->tokens[$id]['user'] ?? null)) {
            return new JsonMockResponse(['message' => 'El token no existe.'], ['http_code' => 404]);
        }
        unset($this->tokens[$id]);

        return new MockResponse('', ['http_code' => 204]);
    }

    /** @param array<string, mixed> $options */
    private function answerFlowt(string $method, string $url, array $options): ResponseInterface
    {
        $secret = preg_replace('/^Bearer /', '', $this->headers($options)['authorization'] ?? '');
        $this->flowtCalls[] = (string) $secret;
        if (null !== $this->flowtFailure) {
            return $this->failure($this->flowtFailure);
        }
        foreach ($this->tokens as $token) {
            if ($token['secret'] === $secret && $token['expiresAt'] > new \DateTimeImmutable()) {
                $user = $this->users[$token['user']];
                // El token sigue vivo, pero sin acceso a Flowt no abre nada.
                if (!\in_array('flowt', $user['apps'], true)) {
                    return new JsonMockResponse(['message' => 'No tienes acceso a esta aplicación.'], ['http_code' => 403]);
                }

                return new JsonMockResponse(['jsonrpc' => '2.0', 'id' => 1, 'result' => ['structuredContent' => ['items' => [
                    ['id' => 'w1', 'nombre' => 'Caprichos de '.$user['name'], 'saldo_acumulado' => $user['euros']],
                ]]]]);
            }
        }

        return new JsonMockResponse(['message' => 'Unauthenticated.'], ['http_code' => 401]);
    }

    private function failure(int $status): MockResponse
    {
        return 0 === $status ? new MockResponse('', ['error' => 'No hay conexión con el servidor.']) : new JsonMockResponse(['message' => 'Fallo simulado.'], ['http_code' => $status]);
    }

    private function rotate(string $session): string
    {
        // El «=» final viaja como «%3D», igual que en las cookies cifradas de Laravel.
        $value = $session.'-'.++$this->counter.'=';
        $this->cookies[$value] = $session;

        return $value;
    }

    /** @return array{set-cookie: list<string>} */
    private function setCookies(string $session): array
    {
        $xsrf = 'xsrf-'.++$this->counter.'=';
        $this->xsrf[$session][] = $xsrf;

        return ['set-cookie' => [
            'XSRF-TOKEN='.rawurlencode($xsrf).'; Path=/; Domain=.aether.test; Secure; SameSite=Lax',
            self::SESSION.'='.rawurlencode($this->rotate($session)).'; Path=/; Domain=.aether.test; Secure; HttpOnly; SameSite=Lax',
            'interna=no-debe-salir; Path=/; Domain=.aether.test',
        ]];
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, string>
     */
    private function headers(array $options): array
    {
        $headers = [];
        foreach (\is_array($options['headers'] ?? null) ? $options['headers'] : [] as $line) {
            [$name, $value] = explode(':', (string) $line, 2) + [1 => ''];
            $headers[strtolower($name)] = trim($value);
        }

        return $headers;
    }

    /** @return array<string, string> */
    private function parseCookies(string $header): array
    {
        $cookies = [];
        foreach (array_filter(array_map(trim(...), explode(';', $header))) as $pair) {
            [$name, $value] = explode('=', $pair, 2) + [1 => ''];
            $cookies[$name] = rawurldecode($value);
        }

        return $cookies;
    }
}
