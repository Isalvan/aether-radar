<?php

namespace App\Flowt;

use App\Dto\Wallet;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Lee las huchas por el servidor MCP de Flowt: es la única puerta de aether-backend que acepta
 * tokens personales, y con el permiso flowt:read no se puede mover dinero.
 */
final class FlowtClient
{
    public function __construct(
        private readonly HttpClientInterface $client,
        #[Autowire('%env(FLOWT_MCP_URL)%')]
        private readonly string $endpoint,
    ) {
    }

    /** @return list<Wallet> */
    public function wallets(#[\SensitiveParameter] string $token): array
    {
        try {
            $response = $this->client->request('POST', $this->endpoint, [
                'auth_bearer' => $token,
                'headers' => ['Accept' => 'application/json, text/event-stream'],
                'json' => ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'list_huchas', 'arguments' => new \stdClass()]],
                'timeout' => 5,
                'max_duration' => 8,
                'max_redirects' => 0,
            ]);
            $status = $response->getStatusCode();
            if (401 === $status || 403 === $status) {
                throw new FlowtUnavailable('Flowt no acepta el token. Crea uno nuevo y vuelve a conectarlo.', true);
            }
            $data = $response->toArray();
        } catch (ExceptionInterface) {
            throw new FlowtUnavailable('Flowt no responde ahora mismo.');
        }

        $result = $data['result'] ?? null;
        $items = \is_array($result) && true !== ($result['isError'] ?? false) ? $this->items($result) : null;
        if (!\is_array($items)) {
            throw new FlowtUnavailable('Flowt ha dado una respuesta que no entiendo.');
        }

        $wallets = [];
        foreach ($items as $item) {
            if (!\is_array($item) || !\is_string($item['id'] ?? null) || !\is_string($item['nombre'] ?? null) || !is_numeric($item['saldo_acumulado'] ?? null)) {
                throw new FlowtUnavailable('Flowt ha dado una respuesta que no entiendo.');
            }
            if (false === ($item['activa'] ?? true) || true === ($item['es_interno'] ?? false)) {
                continue;
            }
            $wallets[] = new Wallet($item['id'], $item['nombre'], (int) round((float) $item['saldo_acumulado'] * 100));
        }

        return $wallets;
    }

    /**
     * Flowt manda los datos como JSON dentro de «content»; «structuredContent» es la forma nueva del protocolo.
     *
     * @param array<mixed> $result
     */
    private function items(array $result): mixed
    {
        $text = $result['content'][0]['text'] ?? null;
        $data = $result['structuredContent'] ?? (\is_string($text) ? json_decode($text, true) : null);

        return \is_array($data) ? ($data['items'] ?? null) : null;
    }
}
