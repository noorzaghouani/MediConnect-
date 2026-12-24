<?php

namespace App\Tests\Unit;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[TestDox('Règles de structure du code')]
final class StructureDuCodeTest extends TestCase
{
    private const int LIGNES_IDENTIQUES = 6;

    #[TestDox('Aucun bloc de code n’existe en deux exemplaires')]
    public function testPasDeCopierColler(): void
    {
        $vus = [];
        $copies = [];
        foreach (self::fichiers('src', 'templates', 'public/css', 'public/js', 'docker/scripts', 'tests') as $chemin => $contenu) {
            $lignes = self::lignesSignificatives($contenu);
            foreach (array_keys($lignes) as $position => $numero) {
                $bloc = \array_slice($lignes, $position, self::LIGNES_IDENTIQUES);
                if (\count($bloc) < self::LIGNES_IDENTIQUES) {
                    break;
                }
                $cle = implode("\n", $bloc);
                if (isset($vus[$cle])) {
                    $copies[] = "$chemin:$numero reprend $vus[$cle]";
                }
                $vus[$cle] ??= "$chemin:$numero";
            }
        }

        self::assertSame([], $copies, 'Mettez le bloc commun dans un service, un composant ou un gabarit partagé.');
    }

    #[TestDox('Les contrôleurs passent par les services et les dépôts, jamais directement par la base')]
    public function testControleursSansAccesALaBase(): void
    {
        foreach (self::fichiers('src/Controller') as $chemin => $contenu) {
            self::assertDoesNotMatchRegularExpression('/EntityManager|ManagerRegistry|getRepository|createQuery|flush\(/', $contenu, $chemin);
        }
    }

    #[TestDox('Les gabarits laissent toujours Twig échapper les données')]
    public function testAucuneDonneeNonEchappee(): void
    {
        foreach (self::fichiers('templates') as $chemin => $contenu) {
            self::assertDoesNotMatchRegularExpression('/\|\s*raw\b|autoescape/', $contenu, $chemin);
        }
    }

    private static function fichiers(string ...$dossiers): iterable
    {
        $racine = \dirname(__DIR__, 2).'/';
        foreach ($dossiers as $dossier) {
            $parcours = new \RecursiveDirectoryIterator($racine.$dossier, \FilesystemIterator::SKIP_DOTS);
            foreach (new \RecursiveIteratorIterator($parcours) as $fichier) {
                self::assertInstanceOf(\SplFileInfo::class, $fichier);
                yield substr($fichier->getPathname(), \strlen($racine)) => (string) file_get_contents($fichier->getPathname());
            }
        }
    }

    private static function lignesSignificatives(string $contenu): array
    {
        $lignes = [];
        foreach (explode("\n", $contenu) as $indice => $ligne) {
            $ligne = trim($ligne);
            if (1 === preg_match('/[a-z0-9]/i', $ligne) && 1 !== preg_match('~^(//|/?\*|\{#|#(?!\[)|use [\w\\\\]+;)~', $ligne)) {
                $lignes[$indice + 1] = $ligne;
            }
        }

        return $lignes;
    }
}
