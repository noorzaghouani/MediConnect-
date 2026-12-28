<?php

namespace App\Tests\Unit;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

#[TestDox('Traductions')]
final class TraductionsTest extends TestCase
{
    #[TestDox('Chaque texte d’une page ou d’un email a sa traduction anglaise')]
    public function testAucunTexteSansAnglais(): void
    {
        $racine = \dirname(__DIR__, 2);
        $anglais = Yaml::parseFile("$racine/translations/messages.en.yaml");
        $oublies = [];

        $gabarits = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$racine/templates", \FilesystemIterator::SKIP_DOTS));
        foreach ($gabarits as $gabarit) {
            preg_match_all('/([\'"])((?:(?!\1)[^\\\\]|\\\\.)*)\1\|trans/', (string) file_get_contents((string) $gabarit), $textes);
            foreach ($textes[2] as $texte) {
                if (!isset($anglais[stripslashes($texte)])) {
                    $oublies[] = $gabarit->getFilename().' : '.$texte;
                }
            }
        }

        self::assertSame([], $oublies);
    }
}
