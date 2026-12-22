<?php

namespace App\Tests\Unit;

use App\Flowt\FlowtClient;
use App\Flowt\FlowtUnavailable;
use App\Flowt\TokenVault;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpClient\Response\MockResponse;

final class FlowtClientTest extends TestCase
{
    /** @return iterable<string, array{bool}> */
    public static function shapes(): iterable
    {
        yield 'texto con JSON, como responde Flowt' => [false];
        yield 'structuredContent' => [true];
    }

    #[DataProvider('shapes')]
    public function testLeeLasHuchasActivas(bool $structured): void
    {
        $data = ['items' => [
            ['id' => 'a', 'nombre' => 'Caprichos', 'saldo_acumulado' => 320.29, 'activa' => true, 'es_interno' => false],
            ['id' => 'b', 'nombre' => 'Vieja', 'saldo_acumulado' => 5, 'activa' => false, 'es_interno' => false],
            ['id' => 'c', 'nombre' => 'Interna', 'saldo_acumulado' => 5, 'activa' => true, 'es_interno' => true],
        ]];
        $result = $structured ? ['structuredContent' => $data] : ['resultType' => 'complete', 'content' => [['type' => 'text', 'text' => json_encode($data)]], 'isError' => false];
        $response = new JsonMockResponse(['jsonrpc' => '2.0', 'id' => 1, 'result' => $result]);
        $wallets = (new FlowtClient(new MockHttpClient($response), 'https://flowt.test/mcp'))->wallets('secreto');

        self::assertCount(1, $wallets);
        self::assertSame(32029, $wallets[0]->balanceMinor);
        self::assertContains('Authorization: Bearer secreto', $response->getRequestOptions()['headers']);
        self::assertSame('list_huchas', json_decode($response->getRequestOptions()['body'], true)['params']['name']);
    }

    public function testDistingueUnTokenRechazadoDeUnaCaida(): void
    {
        foreach ([401 => true, 500 => false] as $status => $rejected) {
            try {
                (new FlowtClient(new MockHttpClient(new MockResponse('{}', ['http_code' => $status])), 'https://flowt.test/mcp'))->wallets('x');
                self::fail('Tenía que fallar');
            } catch (FlowtUnavailable $e) {
                self::assertSame($rejected, $e->rejected);
            }
        }
    }

    public function testElTokenGuardadoSoloSeAbreConLaMismaClave(): void
    {
        $encrypted = (new TokenVault('uno'))->encrypt('secreto');
        self::assertStringNotContainsString('secreto', (string) base64_decode($encrypted, true));
        self::assertSame('secreto', (new TokenVault('uno'))->decrypt($encrypted));
        self::assertNull((new TokenVault('dos'))->decrypt($encrypted));
    }
}
