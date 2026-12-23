<?php

namespace App\Tests\Functional;

use App\Entity\Account;
use App\Security\AccountTokens;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Una instalación propia, donde se entra con token. */
abstract class ApiCase extends WebTestCase
{
    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $_SERVER['AUTH_MODE'] = $_ENV['AUTH_MODE'] = 'token';
        $this->client = static::createClient();
        // Conserva el contenedor entre peticiones para que duren las tiendas y el Flowt simulados.
        $this->client->disableReboot();
        $this->em()->getConnection()->executeStatement('TRUNCATE account CASCADE');
        static::getContainer()->get('cache.app')->clear();
        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        $_SERVER['AUTH_MODE'] = $_ENV['AUTH_MODE'] = 'aether';
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function account(string $name = 'Ana'): string
    {
        $token = AccountTokens::generate();
        $this->em()->persist(new Account($name, Account::hashToken($token), new \DateTimeImmutable()));
        $this->em()->flush();

        return $token;
    }

    /** @param array<string, mixed>|null $body */
    protected function api(string $method, string $path, ?string $token = null, ?array $body = null): mixed
    {
        $this->em()->clear();
        $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'PATCH' === $method ? 'application/merge-patch+json' : 'application/json'];
        if (null !== $token) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }
        $this->client->request($method, '/api'.$path, server: $server, content: null === $body ? '' : json_encode($body, \JSON_THROW_ON_ERROR));

        return json_decode((string) $this->client->getResponse()->getContent(), true);
    }

    protected function shopReturns(MockResponse ...$responses): void
    {
        static::getContainer()->set('app.shop_client', new MockHttpClient($responses));
    }
}
