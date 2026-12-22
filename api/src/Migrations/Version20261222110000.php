<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222110000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Recuerda qué productos están agotados.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product ADD sold_out BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product DROP sold_out');
    }
}
