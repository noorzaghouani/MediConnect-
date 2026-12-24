<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222190000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Index des rendez-vous par médecin et par date';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE INDEX idx_rendez_vous_medecin_date ON rendez_vous (medecin_id, date_heure)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX idx_rendez_vous_medecin_date ON rendez_vous');
    }
}
