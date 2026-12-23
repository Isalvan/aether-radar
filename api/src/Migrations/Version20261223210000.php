<?php

declare(strict_types=1);

namespace App\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223210000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Cuentas de Aether, conexión automática con Flowt y demo fuera del servidor.';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('DELETE FROM account WHERE demo');
        $this->addSql('ALTER TABLE account DROP demo, DROP expires_at');
        $this->addSql('ALTER TABLE account ALTER token_hash DROP NOT NULL');
        $this->addSql('ALTER TABLE account ADD flowt_token_id VARCHAR(40) DEFAULT NULL, ADD flowt_token_expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE account DROP flowt_token_id, DROP flowt_token_expires_at');
        // Las cuentas de Aether no tienen token: sin él no se podría volver atrás.
        $this->addSql("UPDATE account SET token_hash = 'sin-token-' || id WHERE token_hash IS NULL");
        $this->addSql('ALTER TABLE account ALTER token_hash SET NOT NULL');
        $this->addSql('ALTER TABLE account ADD demo BOOLEAN DEFAULT false NOT NULL, ADD expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE account ALTER demo DROP DEFAULT');
    }
}
