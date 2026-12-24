<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261223180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Documents du patient et rappel des rendez-vous';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE document_medical (ajoute_le DATETIME NOT NULL, titre VARCHAR(100) NOT NULL, fichier VARCHAR(40) NOT NULL, id INT AUTO_INCREMENT NOT NULL, dossier_medical_id INT NOT NULL, INDEX IDX_D3B4A1867750B79F (dossier_medical_id), PRIMARY KEY (id)) DEFAULT CHARACTER SET utf8mb4');
        $this->addSql('ALTER TABLE document_medical ADD CONSTRAINT FK_D3B4A1867750B79F FOREIGN KEY (dossier_medical_id) REFERENCES dossier_medical (id)');
        $this->addSql('ALTER TABLE rendez_vous ADD rappel_envoye TINYINT DEFAULT 0 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE rendez_vous DROP rappel_envoye');
        $this->addSql('DROP TABLE document_medical');
    }
}
