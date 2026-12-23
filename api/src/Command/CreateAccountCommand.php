<?php

namespace App\Command;

use App\Entity\Account;
use App\Security\AccountTokens;
use App\Security\AuthMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('radar:account', 'Crea una cuenta, o renueva su token si ya existe')]
final class CreateAccountCommand
{
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly ClockInterface $clock, private readonly AuthMode $mode)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Nombre de la cuenta')] string $name): int
    {
        if ($this->mode->isAether()) {
            $io->error('Con AUTH_MODE=aether se entra con la cuenta de Aether, no con un token.');

            return Command::FAILURE;
        }
        $token = AccountTokens::generate();
        $account = $this->entityManager->getRepository(Account::class)->findOneBy(['name' => $name]);
        if (null === $account) {
            $this->entityManager->persist(new Account($name, Account::hashToken($token), $this->clock->now()));
        } else {
            $account->rotateToken($token);
        }
        $this->entityManager->flush();
        $io->success(null === $account ? 'Cuenta creada.' : 'Token renovado; el anterior ya no vale.');
        $io->writeln($token);
        $io->note('Guárdalo ahora: no se puede volver a ver.');

        return Command::SUCCESS;
    }
}
