<?php

namespace App\Tests\Functional;

use App\Flowt\FlowtClient;
use App\Tracking\CheckPrice;
use App\Tracking\CheckPriceHandler;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/** La API con un Aether, un Flowt y unas tiendas simulados. El navegador guarda las cookies como uno de verdad. */
abstract class AetherCase extends WebTestCase
{
    protected const string ANA = '01990000-0000-7000-8000-00000000000a';
    protected const string EVA = '01990000-0000-7000-8000-00000000000e';

    protected KernelBrowser $client;
    protected FakeAether $aether;

    protected function setUp(): void
    {
        $this->client = static::createClient(server: ['HTTP_HOST' => 'radar.aether.test', 'HTTPS' => 'on']);
        // Conserva el contenedor entre peticiones para que duren los servicios simulados.
        $this->client->disableReboot();
        $this->db()->executeStatement('TRUNCATE account CASCADE');
        $this->forgetCache();
        static::getContainer()->get('cache.rate_limiter')->clear();

        $this->aether = new FakeAether();
        $this->aether->user(self::ANA, 'Ana');
        $this->aether->user(self::EVA, 'Eva', euros: 75);
        static::getContainer()->set('app.aether_client', $this->aether->client());
        static::getContainer()->set(FlowtClient::class, new FlowtClient($this->aether->flowtClient(), 'https://flowt.test/mcp'));
    }

    protected function db(): Connection
    {
        return static::getContainer()->get(EntityManagerInterface::class)->getConnection();
    }

    /** Como si hubiera pasado el tiempo que Radar recuerda una sesión o unas huchas. */
    protected function forgetCache(): void
    {
        static::getContainer()->get('cache.app')->clear();
    }

    protected function useCookie(string $value): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set(new Cookie(FakeAether::SESSION, $value, null, '/', '.aether.test', true, true));
    }

    protected function enter(string $userId): void
    {
        $this->useCookie($this->aether->login($userId));
    }

    /** Abre Radar como lo hace la web: con la cookie y pidiendo primero la cuenta. */
    protected function open(string $userId): mixed
    {
        $this->enter($userId);
        $me = $this->api('GET', '/me');
        self::assertResponseIsSuccessful();

        return $me;
    }

    /** @param array<string, mixed>|null $body */
    protected function api(string $method, string $path, ?array $body = null, ?string $origin = FakeAether::RADAR, ?string $bearer = null): mixed
    {
        static::getContainer()->get(EntityManagerInterface::class)->clear();
        $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'PATCH' === $method ? 'application/merge-patch+json' : 'application/json'];
        if (null !== $origin && 'GET' !== $method) {
            $server['HTTP_ORIGIN'] = $origin;
        }
        if (null !== $bearer) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$bearer;
        }
        $this->client->request($method, '/api'.$path, server: $server, content: null === $body ? '' : json_encode($body, \JSON_THROW_ON_ERROR));

        return json_decode($this->content(), true);
    }

    protected function content(): string
    {
        return (string) $this->client->getResponse()->getContent();
    }

    protected function accounts(): int
    {
        return (int) $this->db()->fetchOne('SELECT count(*) FROM account');
    }

    protected function shopSells(string $euros): MockHttpClient
    {
        $page = '<script type="application/ld+json">{"@type":"Product","name":"Cascos","offers":{"price":"'.$euros.'","priceCurrency":"EUR"}}</script>';
        $shop = new MockHttpClient(static fn (): MockResponse => new MockResponse($page));
        static::getContainer()->set('app.shop_client', $shop);

        return $shop;
    }

    protected function queue(): InMemoryTransport
    {
        $transport = static::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);

        return $transport;
    }

    /** Hace el trabajo pendiente como el worker y devuelve cuántos mensajes había. */
    protected function work(): int
    {
        $messages = $this->queue()->getSent();
        $this->queue()->reset();
        foreach ($messages as $envelope) {
            $message = $envelope->getMessage();
            self::assertInstanceOf(CheckPrice::class, $message);
            static::getContainer()->get(EntityManagerInterface::class)->clear();
            static::getContainer()->get(CheckPriceHandler::class)($message);
        }

        return \count($messages);
    }
}
