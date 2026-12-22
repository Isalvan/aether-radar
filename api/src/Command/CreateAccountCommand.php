<?php

namespace App\Command;

use App\Entity\Account;
use App\Security\AccountTokens;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand('radar:account', 'Crea una cuenta, o renueva su token si ya existe')]
final class CreateAccountCommand
{
    public function __construct(private readonly EntityManagerInterface $entityManager, private readonly ClockInterface $clock)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Nombre de la cuenta')] string $name): int
    {
        $token = AccountTokens::generate();
        $account = $this->entityManager->getRepository(Account::class)->findOneBy(['name' => $name, 'demo' => false]);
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
