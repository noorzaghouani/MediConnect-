<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261222140000 extends AbstractMigration
{
    private const string LIGNE_ORDONNANCE = '/^\d+\.\h*(?<medicament>\S.*)\n\h*- Posologie:\h*(?<posologie>\S.*)\n\h*- Fréquence:\h*(?<frequence>\S.*)\n\h*- Durée:\h*(?<duree>\d+)\h*jours?$/u';

    public function getDescription(): string
    {
        return "Lien rendez-vous/créneau, lignes d'ordonnance, désactivation des comptes, fin des suppressions en cascade";
    }

    public function up(Schema $schema): void
    {
        $this->exigerMariaDb();
        $this->verifierLaStructure();
        $this->verifierLesDonnees();

        $this->migrerLesComptes();
        $this->migrerLesCreneaux();
        $this->migrerLesConsultations();
        $this->migrerLesOrdonnances();

        $this->addSql('DROP TABLE IF EXISTS messenger_messages');
    }

    public function down(Schema $schema): void
    {
        $this->exigerMariaDb();

        $this->addSql(<<<'SQL'
            CREATE TABLE messenger_messages (
              id BIGINT AUTO_INCREMENT NOT NULL,
              body LONGTEXT NOT NULL,
              headers LONGTEXT NOT NULL,
              queue_name VARCHAR(190) NOT NULL,
              created_at DATETIME NOT NULL,
              available_at DATETIME NOT NULL,
              delivered_at DATETIME DEFAULT NULL,
              INDEX IDX_75EA56E0FB7336F0E3BD61CE16BA31DBBF396750 (queue_name, available_at, delivered_at, id),
              PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);

        $this->addSql(<<<'SQL'
            UPDATE ordonnance o
            JOIN (
              SELECT
                numerotees.ordonnance_id,
                GROUP_CONCAT(
                  CONCAT(
                    numerotees.rang, '. ', numerotees.medicament,
                    '\n   - Posologie: ', numerotees.posologie,
                    '\n   - Fréquence: ', numerotees.frequence,
                    '\n   - Durée: ', numerotees.duree_jours, ' jours'
                  )
                  ORDER BY numerotees.rang SEPARATOR '\n\n'
                ) AS texte
              FROM (
                SELECT l.*, ROW_NUMBER() OVER (PARTITION BY l.ordonnance_id ORDER BY l.id) AS rang
                FROM ligne_ordonnance l
              ) numerotees
              GROUP BY numerotees.ordonnance_id
            ) lignes ON lignes.ordonnance_id = o.id
            SET o.contenu = lignes.texte
        SQL);
        $this->addSql('DROP TABLE ligne_ordonnance');
        $this->addSql("UPDATE ordonnance SET contenu = '' WHERE contenu IS NULL");
        $this->addSql('ALTER TABLE ordonnance ADD consultation_id INT DEFAULT NULL, CHANGE contenu contenu LONGTEXT NOT NULL');
        $this->addSql('ALTER TABLE ordonnance ADD CONSTRAINT FK_924B326C62FF6CDF FOREIGN KEY (consultation_id) REFERENCES consultation (id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_924B326C62FF6CDF ON ordonnance (consultation_id)');

        $this->remplacerCleMedecin('consultation', 'FK_964685A64F31A84', ' ON DELETE CASCADE');
        $this->remplacerCleMedecin('rendez_vous', 'FK_65E8AA0A4F31A84', ' ON DELETE CASCADE');
        $this->addSql('ALTER TABLE disponibilite ADD est_disponible TINYINT DEFAULT 1 NOT NULL');
        $this->addSql('UPDATE disponibilite d JOIN rendez_vous r ON r.disponibilite_id = d.id SET d.est_disponible = 0');
        $this->addSql('ALTER TABLE disponibilite CHANGE est_disponible est_disponible TINYINT NOT NULL');
        $this->addSql('ALTER TABLE rendez_vous DROP FOREIGN KEY FK_65E8AA0A2B9D6493');
        $this->addSql('DROP INDEX UNIQ_65E8AA0A2B9D6493 ON rendez_vous');
        $this->addSql('ALTER TABLE rendez_vous DROP disponibilite_id, ADD motif LONGTEXT DEFAULT NULL, ADD notes LONGTEXT DEFAULT NULL, CHANGE duree duree INT DEFAULT 30 NOT NULL');
        $this->addSql('DROP INDEX uniq_disponibilite_medecin_debut ON disponibilite');

        $this->addSql("UPDATE users SET genre = '' WHERE genre IS NULL");
        $this->addSql('ALTER TABLE users DROP actif, CHANGE genre genre VARCHAR(10) NOT NULL');
    }

    private function exigerMariaDb(): void
    {
        $this->abortIf(
            !$this->connection->getDatabasePlatform() instanceof MariaDBPlatform,
            'Cette migration ne peut être exécutée que sur MariaDB.'
        );
    }

    private function verifierLaStructure(): void
    {
        $absentes = array_diff(
            ['FK_65E8AA0A4F31A84', 'FK_924B326C62FF6CDF', 'FK_964685A64F31A84'],
            $this->connection->fetchFirstColumn('SELECT constraint_name FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE()')
        );

        $this->abortIf([] !== $absentes, \sprintf(
            "Migration arrêtée avant toute modification : cette base n'a pas été créée par les migrations, il lui manque des clés étrangères (%s).",
            implode(', ', $absentes)
        ));
    }

    private function verifierLesDonnees(): void
    {
        $controles = [
            "SELECT COUNT(*) FROM rendez_vous WHERE statut NOT IN ('en_attente', 'confirme', 'annule', 'termine')" => 'des rendez-vous ont un statut inconnu',
            "SELECT COUNT(*) FROM rendez_vous WHERE COALESCE(motif, '') NOT IN ('', 'Consultation standard')" => 'des rendez-vous ont un motif, colonne qui sera supprimée',
            "SELECT COUNT(*) FROM rendez_vous WHERE COALESCE(notes, '') <> ''" => 'des rendez-vous ont des notes, colonne qui sera supprimée',
        ];

        if ($this->connection->createSchemaManager()->tablesExist(['messenger_messages'])) {
            $controles['SELECT COUNT(*) FROM messenger_messages'] = 'la table messenger_messages contient des messages, elle sera supprimée';
        }

        foreach ($controles as $requete => $constat) {
            $nombre = (int) $this->connection->fetchOne($requete);
            $this->abortIf($nombre > 0, \sprintf('Migration arrêtée avant toute modification : %s (%d).', $constat, $nombre));
        }
    }

    private function migrerLesComptes(): void
    {
        $this->addSql('ALTER TABLE users ADD actif TINYINT DEFAULT 1 NOT NULL, CHANGE genre genre VARCHAR(10) DEFAULT NULL');

        $this->addSql(<<<'SQL'
            UPDATE users SET genre = CASE
              WHEN LOWER(genre) IN ('homme', 'h', 'm') THEN 'homme'
              WHEN LOWER(genre) IN ('femme', 'f') THEN 'femme'
              ELSE NULL
            END
        SQL);
    }

    private function migrerLesCreneaux(): void
    {
        $doublons = (int) $this->connection->fetchOne('SELECT COUNT(*) - COUNT(DISTINCT medecin_id, date_debut) FROM disponibilite');
        $this->warnIf($doublons > 0, \sprintf('%d créneau(x) en double seront fusionnés.', $doublons));

        $this->addSql(<<<'SQL'
            DELETE doublon FROM disponibilite doublon
            JOIN disponibilite garde
              ON garde.medecin_id = doublon.medecin_id
              AND garde.date_debut = doublon.date_debut
              AND garde.id < doublon.id
        SQL);
        $this->addSql('CREATE UNIQUE INDEX uniq_disponibilite_medecin_debut ON disponibilite (medecin_id, date_debut)');

        $this->addSql(<<<'SQL'
            INSERT INTO disponibilite (medecin_id, date_debut, date_fin, est_disponible)
            SELECT r.medecin_id, r.date_heure, MIN(DATE_ADD(r.date_heure, INTERVAL r.duree MINUTE)), 0
            FROM rendez_vous r
            LEFT JOIN disponibilite d ON d.medecin_id = r.medecin_id AND d.date_debut = r.date_heure
            WHERE r.statut IN ('en_attente', 'confirme') AND d.id IS NULL
            GROUP BY r.medecin_id, r.date_heure
        SQL);

        $this->addSql('ALTER TABLE rendez_vous ADD disponibilite_id INT DEFAULT NULL');
        $this->addSql(<<<'SQL'
            UPDATE rendez_vous r
            JOIN disponibilite d ON d.medecin_id = r.medecin_id AND d.date_debut = r.date_heure
            JOIN (
              SELECT
                id,
                ROW_NUMBER() OVER (
                  PARTITION BY medecin_id, date_heure
                  ORDER BY statut = 'en_attente', id
                ) AS rang
              FROM rendez_vous
              WHERE statut <> 'annule'
            ) priorite ON priorite.id = r.id AND priorite.rang = 1
            SET r.disponibilite_id = d.id
        SQL);
        $this->addSql('ALTER TABLE rendez_vous ADD CONSTRAINT FK_65E8AA0A2B9D6493 FOREIGN KEY (disponibilite_id) REFERENCES disponibilite (id)');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_65E8AA0A2B9D6493 ON rendez_vous (disponibilite_id)');

        $this->addSql('ALTER TABLE disponibilite DROP est_disponible');
        $this->addSql('ALTER TABLE rendez_vous DROP motif, DROP notes, CHANGE duree duree INT NOT NULL');
        $this->remplacerCleMedecin('rendez_vous', 'FK_65E8AA0A4F31A84', '');
    }

    private function migrerLesConsultations(): void
    {
        $this->remplacerCleMedecin('consultation', 'FK_964685A64F31A84', '');

        $this->addSql(<<<'SQL'
            INSERT INTO dossier_medical (patient_id, date_creation)
            SELECT p.id, NOW() FROM patient p
            LEFT JOIN dossier_medical d ON d.patient_id = p.id
            WHERE d.id IS NULL
        SQL);
    }

    private function migrerLesOrdonnances(): void
    {
        $this->addSql(<<<'SQL'
            UPDATE ordonnance o JOIN consultation c ON c.id = o.consultation_id
            SET o.medecin_id = c.medecin_id
            WHERE o.medecin_id IS NULL
        SQL);
        $this->addSql('ALTER TABLE ordonnance DROP FOREIGN KEY FK_924B326C62FF6CDF');
        $this->addSql('DROP INDEX UNIQ_924B326C62FF6CDF ON ordonnance');
        $this->addSql('ALTER TABLE ordonnance DROP consultation_id, CHANGE contenu contenu LONGTEXT DEFAULT NULL');

        $this->addSql(<<<'SQL'
            CREATE TABLE ligne_ordonnance (
              id INT AUTO_INCREMENT NOT NULL,
              medicament VARCHAR(255) NOT NULL,
              posologie VARCHAR(255) NOT NULL,
              frequence VARCHAR(255) NOT NULL,
              duree_jours INT NOT NULL,
              ordonnance_id INT NOT NULL,
              INDEX IDX_71E7DC712BF23B8F (ordonnance_id),
              PRIMARY KEY (id)
            ) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB
        SQL);
        $this->addSql('ALTER TABLE ligne_ordonnance ADD CONSTRAINT FK_71E7DC712BF23B8F FOREIGN KEY (ordonnance_id) REFERENCES ordonnance (id)');

        $conservees = 0;
        foreach ($this->connection->iterateKeyValue('SELECT id, contenu FROM ordonnance ORDER BY id') as $id => $contenu) {
            $lignes = self::decouper((string) $contenu);
            if ([] === $lignes) {
                ++$conservees;

                continue;
            }

            foreach ($lignes as $ligne) {
                $this->addSql(
                    'INSERT INTO ligne_ordonnance (ordonnance_id, medicament, posologie, frequence, duree_jours) VALUES (?, ?, ?, ?, ?)',
                    [$id, ...$ligne]
                );
            }
            $this->addSql('UPDATE ordonnance SET contenu = NULL WHERE id = ?', [$id]);
        }
        $this->warnIf($conservees > 0, \sprintf('%d ordonnance(s) au texte non reconnu gardent leur texte d\'origine.', $conservees));
    }

    private static function decouper(string $contenu): array
    {
        $lignes = [];
        foreach (preg_split('/\n\s*\n/', trim(str_replace("\r\n", "\n", $contenu))) ?: [] as $bloc) {
            if (1 !== preg_match(self::LIGNE_ORDONNANCE, trim($bloc), $champs)) {
                return [];
            }

            $ligne = [trim($champs['medicament']), trim($champs['posologie']), trim($champs['frequence']), (int) $champs['duree']];
            if (max(array_map(mb_strlen(...), \array_slice($ligne, 0, 3))) > 255) {
                return [];
            }
            $lignes[] = $ligne;
        }

        return $lignes;
    }

    private function remplacerCleMedecin(string $table, string $cle, string $suppression): void
    {
        $this->addSql(\sprintf('ALTER TABLE %s DROP FOREIGN KEY %s', $table, $cle));
        $this->addSql(\sprintf('ALTER TABLE %s ADD CONSTRAINT %s FOREIGN KEY (medecin_id) REFERENCES medecin (id)%s', $table, $cle, $suppression));
    }
}
