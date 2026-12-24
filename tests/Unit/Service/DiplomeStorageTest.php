<?php

namespace App\Tests\Unit\Service;

use App\Service\DiplomeStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validation;

#[TestDox('Rangement des diplômes')]
final class DiplomeStorageTest extends TestCase
{
    private const string PDF = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF\n";
    private const string PNG = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR\0\0\0\x01\0\0\0\x01\x08\x06\0\0\0\x1f\x15\xc4\x89";
    private const string JPG = "\xff\xd8\xff\xe0\0\x10JFIF\0\x01\x01\0\0\x01\0\x01\0\0\xff\xd9";

    private string $dossier;
    private DiplomeStorage $diplomes;

    protected function setUp(): void
    {
        $this->dossier = sys_get_temp_dir().'/mediconnect_'.bin2hex(random_bytes(6));
        mkdir($this->dossier.'/diplomes', recursive: true);
        $this->diplomes = new DiplomeStorage(Validation::createValidator(), $this->dossier.'/diplomes');
    }

    protected function tearDown(): void
    {
        foreach ([...glob($this->dossier.'/diplomes/*') ?: [], ...glob($this->dossier.'/*.*') ?: []] as $fichier) {
            unlink($fichier);
        }
        rmdir($this->dossier.'/diplomes');
        rmdir($this->dossier);
    }

    public function testUnDiplomeEstRangeSousUnNomImpossibleADeviner(): void
    {
        $premier = $this->diplomes->enregistrer($this->fichier('diplome.pdf', self::PDF));
        $second = $this->diplomes->enregistrer($this->fichier('diplome.pdf', self::PDF));

        self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.pdf$/', $premier);
        self::assertNotSame($premier, $second);
        self::assertStringEqualsFile((string) $this->diplomes->trouver($premier), self::PDF);
    }

    public static function fichiers(): iterable
    {

        yield 'PDF' => ['diplome.pdf', self::PDF, true];
        yield 'PNG' => ['diplome.png', self::PNG, true];
        yield 'JPG' => ['diplome.jpg', self::JPG, true];
        yield 'extension en majuscules' => ['DIPLOME.PDF', self::PDF, true];
        yield 'exactement 5 Mo' => ['diplome.pdf', str_pad(self::PDF, 5_000_000), true];
        yield 'plus de 5 Mo' => ['diplome.pdf', str_pad(self::PDF, 5_000_001), false];
        yield 'fichier vide' => ['diplome.pdf', '', false];
        yield 'script PHP' => ['diplome.php', '<?php echo 1;', false];
        yield 'script PHP renommé en PDF' => ['diplome.pdf', '<?php echo 1;', false];
        yield 'page HTML renommée en image' => ['diplome.png', '<!DOCTYPE html><html><body></body></html>', false];
        yield 'PDF à l’extension trompeuse' => ['diplome.exe', self::PDF, false];
    }

    #[DataProvider('fichiers')]
    public function testSeulsUnPdfOuUneImageSontAcceptes(string $nom, string $contenu, bool $accepte): void
    {
        try {
            $this->diplomes->enregistrer($this->fichier($nom, $contenu));
            self::assertTrue($accepte, "$nom aurait dû être refusé.");
        } catch (ValidationFailedException $refus) {
            self::assertFalse($accepte, $refus->getMessage());
            self::assertSame([], glob($this->dossier.'/diplomes/*'));
        }
    }

    public function testUnNomFalsifieNeFaitPasSortirDuDossier(): void
    {
        file_put_contents($this->dossier.'/secret.txt', 'secret');

        self::assertNull($this->diplomes->trouver('../secret.txt'));
        $this->diplomes->supprimer('../secret.txt');
        self::assertFileExists($this->dossier.'/secret.txt');
    }

    public function testUnDiplomeSupprimeNExistePlus(): void
    {
        $nom = $this->diplomes->enregistrer($this->fichier('diplome.pdf', self::PDF));
        $this->diplomes->supprimer($nom);

        self::assertNull($this->diplomes->trouver($nom));
        $this->diplomes->supprimer($nom);
    }

    private function fichier(string $nom, string $contenu): UploadedFile
    {
        $chemin = $this->dossier.'/envoi.'.bin2hex(random_bytes(4));
        file_put_contents($chemin, $contenu);

        return new UploadedFile($chemin, $nom, 'application/pdf', test: true);
    }
}
