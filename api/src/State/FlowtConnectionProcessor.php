<?php

namespace App\State;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Dto\FlowtConnection;
use App\Flowt\FlowtClient;
use App\Flowt\FlowtUnavailable;
use App\Flowt\TokenVault;
use App\Flowt\Wallets;
use App\Security\AccountContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** @implements ProcessorInterface<FlowtConnection|null, null> */
final class FlowtConnectionProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly AccountContext $context,
        private readonly EntityManagerInterface $entityManager,
        private readonly FlowtClient $flowt,
        private readonly TokenVault $vault,
        private readonly Wallets $wallets,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $account = $this->context->account();
        if ($account->isDemo()) {
            throw new AccessDeniedHttpException('La demo usa huchas inventadas.');
        }
        if ($operation instanceof DeleteOperationInterface || null === $data) {
            $account->setFlowtToken(null);
        } else {
            try {
                $this->flowt->wallets($data->token);
            } catch (FlowtUnavailable $e) {
                throw new HttpException($e->rejected ? 422 : 424, $e->getMessage(), $e);
            }
            $account->setFlowtToken($this->vault->encrypt($data->token));
        }
        $this->entityManager->flush();
        $this->wallets->forget($account);

        return null;
    }
}
