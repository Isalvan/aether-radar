<?php

namespace App\Security;

use App\Aether\Aether;
use App\Aether\AetherUnavailable;
use App\Entity\Account;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Uid\Uuid;

/** Entra quien trae la sesión de Aether, compartida por todas sus aplicaciones. */
final class AetherAuthenticator extends AbstractAuthenticator
{
    private const string COOKIES = '_aether_cookies';

    public function __construct(
        private readonly AuthMode $mode,
        private readonly Aether $aether,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
        #[Autowire('%env(AETHER_SESSION_COOKIE)%')]
        private readonly string $cookie,
    ) {
    }

    public function supports(Request $request): bool
    {
        return $this->mode->isAether();
    }

    public function authenticate(Request $request): SelfValidatingPassport
    {
        $session = $request->cookies->getString($this->cookie) ?: throw new BadCredentialsException('Entra con tu cuenta de Aether.');
        // La cookie llega desde cualquier web de Aether: solo se aceptan cambios pedidos desde Radar.
        if (!$request->isMethodSafe() && $request->headers->get('Origin') !== $this->aether->origin()) {
            throw new AccessDeniedHttpException('Esa petición no viene de Radar.');
        }
        try {
            $identity = $this->aether->identify($session) ?? throw new BadCredentialsException('La sesión de Aether no vale.');
            $request->attributes->set(self::COOKIES, $identity->cookies);
            $id = Uuid::fromString($identity->id);
            if (!$this->aether->hasAccess($id)) {
                throw new AccessDeniedHttpException('Tu cuenta de Aether no tiene acceso a Radar.');
            }
        } catch (AetherUnavailable $e) {
            throw new ServiceUnavailableHttpException(null, $e->getMessage(), $e);
        }

        $account = $this->account($id, mb_substr($identity->name, 0, 80));

        return new SelfValidatingPassport(new UserBadge($account->getUserIdentifier(), static fn (): Account => $account));
    }

    private function account(Uuid $id, string $name): Account
    {
        $account = $this->entityManager->find(Account::class, $id);
        if (null === $account) {
            // La web abre con varias peticiones a la vez: gana la primera.
            $this->entityManager->getConnection()->executeStatement('INSERT INTO account (id, name, created_at) VALUES (?, ?, ?) ON CONFLICT (id) DO NOTHING', [$id->toRfc4122(), $name, $this->clock->now()->format('Y-m-d H:i:s')]);
            $account = $this->entityManager->find(Account::class, $id) ?? throw new \LogicException('No se ha podido crear la cuenta.');
        }
        if ($account->getName() !== $name) {
            $account->rename($name);
            $this->entityManager->flush();
        }

        return $account;
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): Response
    {
        return new JsonResponse(['detail' => 'Entra con tu cuenta de Aether.'], Response::HTTP_UNAUTHORIZED);
    }

    #[AsEventListener]
    public function renewSession(ResponseEvent $event): void
    {
        foreach ($event->getRequest()->attributes->get(self::COOKIES) ?? [] as $cookie) {
            $event->getResponse()->headers->setCookie($cookie);
        }
    }
}
