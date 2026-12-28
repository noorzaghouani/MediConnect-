<?php

namespace App\Tests\Functional;

use App\Tests\Support\Fabrique;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Profil et mot de passe')]
final class ProfilTest extends ParcoursTestCase
{
    private const string NOUVEAU = 'Nouveau-Mot-2';

    public function testChacunModifieSesCoordonneesDepuisSonEspace(): void
    {
        foreach ([
            '/admin/dashboard' => $this->fabrique->administrateur(),
            '/patient/dashboard' => $this->fabrique->patient(),
        ] as $espace => $compte) {
            $this->ouvrir($espace, $compte);
            $this->envoyer('Enregistrer Tout', ['profil' => ['nom' => "D'Été-Ben", 'telephone' => '00216 71 234 567']]);
            self::assertResponseRedirects($espace);
            $this->assertMessage('Profil mis à jour avec succès !');
            self::assertSame("D'Été-Ben", self::relire($compte)->getNom());
        }
    }

    #[TestDox('Un médecin validé garde le nom et la spécialité vérifiés avec son diplôme, et change le reste')]
    public function testIdentiteDUnMedecinValide(): void
    {
        $medecin = $this->fabrique->medecin('Benali', specialite: $this->fabrique->specialite('Cardiologie'));
        $chirurgie = $this->fabrique->specialite('Chirurgie');

        $this->ouvrir('/medecin/dashboard', $medecin);
        $this->envoyer('Enregistrer Tout', ['profil' => [
            'nom' => 'Pirate',
            'prenom' => 'Autre',
            'specialite' => $chirurgie->getId(),
            'telephone' => '+21671234567',
        ]]);
        $this->assertMessage('Profil mis à jour avec succès !');

        $medecin = self::relire($medecin);
        self::assertSame('Prenom Benali', $medecin->getNomComplet());
        self::assertSame('Cardiologie', $medecin->getLibelleSpecialite());
        self::assertSame('+21671234567', $medecin->getTelephone());
    }

    public function testUnPatientNeChangeNiSonEmailNiSonRole(): void
    {
        $patient = $this->fabrique->patient();

        foreach (['email' => 'pirate@example.test', 'roles' => ['ROLE_ADMIN'], 'actif' => '0'] as $champ => $valeur) {
            $this->ouvrir('/patient/dashboard', $patient);
            $this->envoyer('Enregistrer Tout', ['profil' => [$champ => $valeur]]);
            self::assertResponseStatusCodeSame(422, $champ);
        }
        $enBase = self::relire($patient);
        self::assertSame($patient->getEmail(), $enBase->getEmail());
        self::assertSame(['ROLE_PATIENT', 'ROLE_USER'], $enBase->getRoles());
        self::assertTrue($enBase->isActif());
    }

    public static function espacesAvecAdresse(): iterable
    {
        yield 'médecin' => ['medecin', '/medecin/dashboard'];
        yield 'administrateur' => ['administrateur', '/admin/dashboard'];
    }

    #[DataProvider('espacesAvecAdresse')]
    public function testUneNouvelleAdresseEstConfirmeeParUnCode(string $role, string $espace): void
    {
        $compte = $this->fabrique->{$role}();
        $ancienne = $compte->getEmail();

        $this->ouvrir($espace, $compte);
        $this->changerAdresse('nouvelle@example.test', '');
        $this->assertSaisieRefusee('Mot de passe actuel incorrect.');

        $this->ouvrir($espace);
        $this->changerAdresse('nouvelle@example.test', Fabrique::MOT_DE_PASSE);
        self::assertResponseRedirects('/profil/adresse');
        self::assertSame($ancienne, self::relire($compte)->getEmail());
        $code = $this->codeEnvoyeA('nouvelle@example.test');

        $this->navigateur->followRedirect();
        $this->envoyer('Valider', ['code' => ['code' => $code]]);
        self::assertSame('nouvelle@example.test', self::relire($compte)->getEmail());
        $this->ouvrir($espace);
    }

    public function testUneAdresseDejaPriseNEstJamaisDonnee(): void
    {
        $administrateur = $this->fabrique->administrateur();
        $ancienne = $administrateur->getEmail();
        $prise = $this->fabrique->patient()->getEmail();

        $this->ouvrir('/admin/dashboard', $administrateur);
        $this->changerAdresse($prise, Fabrique::MOT_DE_PASSE);
        $code = $this->codeEnvoyeA($prise);
        $this->navigateur->followRedirect();
        $this->envoyer('Valider', ['code' => ['code' => $code]]);

        self::assertSame($ancienne, self::relire($administrateur)->getEmail());
        $this->ouvrir('/admin/dashboard');
    }

    public static function changementsRefuses(): iterable
    {
        $actuel = Fabrique::MOT_DE_PASSE;

        yield 'sans le mot de passe actuel' => ['', self::NOUVEAU, self::NOUVEAU, 'Mot de passe actuel incorrect.'];
        yield 'mauvais mot de passe actuel' => ['Autre-Mot-12', self::NOUVEAU, self::NOUVEAU, 'Mot de passe actuel incorrect.'];
        yield 'confirmation différente' => [$actuel, self::NOUVEAU, 'Autre-Mot-123', 'Les mots de passe ne correspondent pas.'];
        yield 'mot de passe trop faible' => [$actuel, 'motdepasse', 'motdepasse', 'au moins 12 caractères'];
    }

    #[DataProvider('changementsRefuses')]
    public function testChangementDeMotDePasseRefuse(string $actuel, string $nouveau, string $confirmation, string $message): void
    {
        $patient = $this->fabrique->patient();
        $this->ouvrir('/patient/dashboard', $patient);
        $this->changerMotDePasse($actuel, $nouveau, $confirmation);

        $this->assertSaisieRefusee($message);
        self::assertSame($patient->getPassword(), self::relire($patient)->getPassword());
    }

    public function testLeNouveauMotDePasseRemplaceLAncienPartout(): void
    {
        $patient = $this->fabrique->patient();
        $this->ouvrir('/patient/dashboard', $patient);
        $autreAppareil = clone $this->navigateur->getCookieJar();
        $this->changerMotDePasse(Fabrique::MOT_DE_PASSE, self::NOUVEAU, self::NOUVEAU);
        $this->assertMessage('Profil mis à jour avec succès !');

        $empreinte = (string) self::relire($patient)->getPassword();
        self::assertTrue(password_verify(self::NOUVEAU, $empreinte));
        self::assertFalse(password_verify(Fabrique::MOT_DE_PASSE, $empreinte));

        $this->navigateur->getCookieJar()->clear();
        foreach ($autreAppareil->all() as $temoin) {
            $this->navigateur->getCookieJar()->set($temoin);
        }
        $this->navigateur->request('GET', '/patient/dashboard');
        self::assertResponseRedirects('/login');
    }

    private function changerAdresse(string $nouvelle, string $motDePasse): void
    {
        $this->envoyer('Enregistrer Tout', ['profil' => ['email' => $nouvelle, 'motDePasseActuel' => $motDePasse]]);
    }

    private function changerMotDePasse(string $actuel, string $nouveau, string $confirmation): void
    {
        $this->envoyer('Enregistrer Tout', ['profil' => [
            'motDePasseActuel' => $actuel,
            'nouveauMotDePasse' => ['first' => $nouveau, 'second' => $confirmation],
        ]]);
    }
}
