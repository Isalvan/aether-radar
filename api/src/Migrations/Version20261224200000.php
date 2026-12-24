<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261224200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Precios de idealo para las tiendas que bloquean la lectura.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product ADD idealo_ref VARCHAR(500) DEFAULT NULL, ADD idealo_checked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL, ADD pending_drop BOOLEAN DEFAULT false NOT NULL, ADD price_source VARCHAR(16) DEFAULT NULL, ADD price_shop VARCHAR(32) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE product DROP idealo_ref, DROP idealo_checked_at, DROP pending_drop, DROP price_source, DROP price_shop');
    }
}
