<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261228120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Langue choisie par chaque compte';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE users ADD langue VARCHAR(2) DEFAULT 'en' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP langue');
    }
}
