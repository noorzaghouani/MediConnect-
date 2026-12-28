<?php

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\Langue;
use App\Tests\Support\Fabrique;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Le site en anglais et en français')]
final class LangueTest extends ParcoursTestCase
{
    public function testUnNouveauVisiteurVoitLAnglais(): void
    {
        $this->navigateur->getCookieJar()->clear();

        foreach (['/' => 'Your Health', '/login' => 'Welcome', '/register' => 'Create your account'] as $adresse => $titre) {
            $this->ouvrir($adresse);
            self::assertSelectorExists('html[lang="en"]');
            self::assertSelectorTextContains('h1', $titre);
        }
    }

    public function testLeBoutonChangeLaLangueEtElleEstGardee(): void
    {
        $this->navigateur->getCookieJar()->clear();
        $this->ouvrir('/login');
        $this->choisir(Langue::Francais);

        self::assertResponseRedirects('http://localhost/login');
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('h1', 'Bienvenue');
        $this->ouvrir('/register');
        self::assertSelectorTextContains('h1', 'Créer votre compte');

        $this->choisir(Langue::Anglais);
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('h1', 'Create your account');
    }

    public function testLeChoixEstEnregistreSurLeCompte(): void
    {
        $patient = $this->fabrique->patient();
        $this->ouvrir('/patient/dashboard', $patient);
        $this->choisir(Langue::Anglais);

        self::assertSame(Langue::Anglais, self::relire($patient)->getLangue());
        $this->navigateur->followRedirect();
        self::assertSelectorTextContains('.sidebar', 'My medical record');
    }

    public function testLaLangueChoisieAvantLaConnexionSuitLeCompte(): void
    {
        $patient = $this->fabrique->patient()->setLangue(Langue::Anglais);
        self::entityManager()->flush();

        $this->seConnecter($patient);

        self::assertSame(Langue::Francais, self::relire($patient)->getLangue());
    }

    public function testSurUnNouvelAppareilLaLangueDuCompteRevient(): void
    {
        $patient = $this->fabrique->patient();
        $this->navigateur->getCookieJar()->clear();

        $this->seConnecter($patient);

        self::assertSame('fr', $this->navigateur->getCookieJar()->get(Langue::TEMOIN)?->getValue());
    }

    public function testChacunRecoitSesEmailsDansSaLangue(): void
    {
        $patient = $this->fabrique->patient()->setLangue(Langue::Anglais);
        $medecin = $this->fabrique->medecin();
        $rendezVous = $this->fabrique->rendezVous($patient, $medecin, 'tomorrow 10:00');
        $this->ouvrir('/medecin/dashboard', $medecin);

        $this->cliquer("/medecin/confirm/{$rendezVous->getId()}");

        $email = $this->emailEnvoyeA($patient->getUserIdentifier());
        self::assertStringContainsString('lang="en"', $email);
        self::assertStringContainsString('Appointment confirmed', $email);
        self::assertStringContainsString('is expecting you:', $email);
        self::assertMatchesRegularExpression('/(Mon|Tues|Wednes|Thurs|Fri|Satur|Sun)day \d{1,2} \w+ \d{4} at 10:00/', $email);
        $this->assertMessage('Rendez-vous confirmé avec succès.');
    }

    private function choisir(Langue $langue): void
    {
        $this->navigateur->submit($this->navigateur->getCrawler()->selectButton(strtoupper($langue->value))->form());
    }

    private function seConnecter(User $compte): void
    {
        $this->ouvrir('/login');
        $this->navigateur->submit($this->navigateur->getCrawler()->filter('form[action="/login"]')->form(), [
            'email' => $compte->getUserIdentifier(),
            '_password' => Fabrique::MOT_DE_PASSE,
        ]);
    }
}
