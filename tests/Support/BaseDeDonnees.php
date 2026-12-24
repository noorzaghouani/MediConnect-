<?php

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;

final class BaseDeDonnees
{
    private static bool $tablesCreees = false;

    public static function vider(EntityManagerInterface $entityManager): void
    {
        $connexion = $entityManager->getConnection();
        $entites = $entityManager->getMetadataFactory()->getAllMetadata();
        $sqlite = $connexion->getDatabasePlatform() instanceof SQLitePlatform;

        if (!$sqlite && !str_ends_with((string) $connexion->getDatabase(), '_test')) {
            throw new \LogicException('Les tests effacent toute la base : le nom de celle-ci doit finir par « _test ».');
        }

        if (!self::$tablesCreees) {
            $schema = new SchemaTool($entityManager);
            $schema->dropSchema($entites);
            $schema->createSchema($entites);
            self::$tablesCreees = true;

            return;
        }

        $clesEtrangeres = $sqlite ? 'PRAGMA foreign_keys = ' : 'SET FOREIGN_KEY_CHECKS = ';
        $connexion->executeStatement($clesEtrangeres.'0');
        $connexion->transactional(static function (Connection $connexion) use ($entites): void {
            foreach ($entites as $entite) {
                $connexion->executeStatement('DELETE FROM '.$entite->getTableName());
            }
        });
        $connexion->executeStatement($clesEtrangeres.'1');
    }
}
