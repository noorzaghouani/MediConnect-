<?php

namespace App\Tests\Functional;

use App\Entity\DossierMedical;
use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\DiplomeStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Inscription en ligne')]
final class InscriptionTest extends ParcoursTestCase
{
    private const string EMAIL = 'nouveau@example.test';

    public function testUnPatientSInscritEtArriveDansSonEspace(): void
    {
        $this->inscrire();
        self::assertFalse($this->compteCree()?->isAdresseConfirmee());
        self::assertSame(0, self::compter(DossierMedical::class));
        $this->ouvrirLeLienPuisSeConnecter();

        self::assertResponseRedirects('/patient/dashboard');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.profil-nom', 'Amina Ben Salah');

        $compte = $this->compteCree();
        self::assertInstanceOf(Patient::class, $compte);
        self::assertTrue($compte->isAdresseConfirmee());
        self::assertNotSame('Mot-de-passe-1', $compte->getPassword());
        self::assertSame(1, self::compter(DossierMedical::class));
    }

    public function testUnMedecinSInscritAvecSonDiplomePuisAttendSaValidation(): void
    {
        $specialite = $this->fabrique->specialite('Cardiologie');
        $this->inscrire(['role' => 'medecin', 'specialite' => (string) $specialite->getId(), 'diplome' => $this->diplome()]);
        $this->ouvrirLeLienPuisSeConnecter();

        self::assertResponseRedirects('/medecin/dashboard');
        $this->navigateur->followRedirect();
        self::assertResponseRedirects('/medecin/en-attente');

        $compte = $this->compteCree();
        self::assertInstanceOf(Medecin::class, $compte);
        self::assertFalse($compte->isEstVerifie());
        self::assertSame('Cardiologie', $compte->getSpecialite()?->getNom());

        $diplome = (string) $compte->getDiplome();
        self::assertNotNull(self::service(DiplomeStorage::class)->trouver($diplome));
        self::service(DiplomeStorage::class)->supprimer($diplome);
    }

    public static function saisiesRefusees(): iterable
    {
        yield 'nom vide' => [['nom' => ''], 'Le nom est obligatoire.'];
        yield 'nom avec du code' => [['nom' => '<b>Nom</b>'], 'Le nom ne peut contenir que des lettres'];
        yield 'téléphone invalide' => [['telephone' => 'abc'], 'Le téléphone doit être un numéro tunisien'];
        yield 'mineur' => [['dateNaissance' => (string) (idate('Y') - 5).'-01-01'], 'Vous devez avoir au moins 18 ans.'];
        yield 'email invalide' => [['email' => 'pas-une-adresse'], "n'est pas valide"];
        yield 'mot de passe faible' => [['password][first' => 'motdepasse', 'password][second' => 'motdepasse'], 'au moins 12 caractères'];
        yield 'mots de passe différents' => [['password][second' => 'Mot-de-passe-2'], 'Les mots de passe ne correspondent pas.'];
        yield 'médecin sans diplôme' => [['role' => 'medecin'], 'Le diplôme est obligatoire'];
        yield 'médecin sans spécialité' => [['role' => 'medecin'], 'La spécialité est obligatoire.'];
    }

    #[DataProvider('saisiesRefusees')]
    public function testSaisieRefusee(array $champs, string $message): void
    {
        $this->inscrire($champs);

        $this->assertSaisieRefusee($message);
        self::assertInputValueSame('inscription[prenom]', 'Amina', 'La saisie ne doit pas être perdue.');
        self::assertSame(0, self::compter(User::class));
    }

    #[TestDox('Une adresse déjà inscrite reçoit un email, mais le visiteur voit la même réponse que pour une nouvelle')]
    public function testUneAdresseDejaInscriteNEstPasReveleeAuVisiteur(): void
    {
        $adresse = (string) $this->fabrique->medecin()->getEmail();
        $reponses = [];
        foreach ([$adresse, self::EMAIL] as $email) {
            $this->inscrire(['email' => $email]);
            $recu = $this->emailEnvoyeA($email);
            self::assertSame($email === $adresse, str_contains($recu, 'Vous avez déjà un compte'));
            self::assertResponseRedirects('/login');
            $this->navigateur->followRedirect();
            $reponses[] = str_replace($email, '', $this->navigateur->getCrawler()->filter('.alert-success')->text());
        }

        self::assertSame($reponses[0], $reponses[1]);
        self::assertSame(2, self::compter(User::class));
    }

    public function testUnVisiteurNePeutPasSeCreerUnCompteAdministrateur(): void
    {
        $this->inscrire(['role' => 'administrateur']);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, self::compter(User::class));
    }

    private function inscrire(array $champs = []): void
    {
        $this->ouvrir('/register');
        $formulaire = $this->navigateur->getCrawler()->selectButton('Créer mon compte')->form();
        $formulaire->disableValidation();

        foreach ($champs + [
            'role' => 'patient',
            'genre' => 'femme',
            'nom' => 'Ben Salah',
            'prenom' => 'Amina',
            'telephone' => '+216 20 123 456',
            'dateNaissance' => '1990-05-12',
            'email' => self::EMAIL,
            'password][first' => 'Mot-de-passe-1',
            'password][second' => 'Mot-de-passe-1',
        ] as $champ => $valeur) {
            $formulaire["inscription[$champ]"] = $valeur;
        }
        $this->navigateur->submit($formulaire);
    }

    private function ouvrirLeLienPuisSeConnecter(): void
    {
        self::assertResponseRedirects('/login');
        $this->navigateur->request('GET', $this->lienEnvoyeA(self::EMAIL));
        self::assertResponseRedirects('/login');
        $this->navigateur->followRedirect();
        $this->navigateur->submitForm('Se connecter', ['_password' => 'Mot-de-passe-1']);
    }

    private function compteCree(): ?User
    {
        return self::service(UserRepository::class)->findOneBy(['email' => self::EMAIL]);
    }

    private function diplome(): string
    {
        $fichier = sys_get_temp_dir().'/diplome_mediconnect.pdf';
        file_put_contents($fichier, "%PDF-1.4\n%%EOF\n");

        return $fichier;
    }
}
