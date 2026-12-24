<?php

namespace App\Tests\Unit\Service;

use App\Service\SecretsDeVault;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[TestDox('Secrets écrits par Vault')]
final class SecretsDeVaultTest extends TestCase
{
    public function testLesSecretsDuFichierDeviennentDesVariables(): void
    {
        $fichier = tempnam(sys_get_temp_dir(), 'vault');
        file_put_contents($fichier, '{"APP_SECRET": "a\\"b\\\\c", "MAILER_DSN": "smtp://serveur?x=1\\u0026y=2"}');

        try {
            self::assertSame(
                ['APP_SECRET' => 'a"b\\c', 'MAILER_DSN' => 'smtp://serveur?x=1&y=2'],
                new SecretsDeVault($fichier)->loadEnvVars(),
            );
        } finally {
            unlink($fichier);
        }
    }

    public function testSansVaultRienNeChange(): void
    {
        self::assertSame([], new SecretsDeVault(sys_get_temp_dir().'/absent.json')->loadEnvVars());
    }
}
