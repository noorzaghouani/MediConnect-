<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223010000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Confirmation de l'adresse email à l'inscription";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD adresse_confirmee TINYINT DEFAULT 1 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP adresse_confirmee');
    }
}
