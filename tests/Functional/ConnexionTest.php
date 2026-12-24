<?php

namespace App\Tests\Functional;

use App\Entity\Patient;
use App\Entity\User;
use App\Tests\Support\Fabrique;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Connexion et déconnexion')]
final class ConnexionTest extends ParcoursTestCase
{
    public function testChaqueCompteArriveDansSonEspace(): void
    {
        foreach ([
            '/admin/dashboard' => $this->fabrique->administrateur(),
            '/medecin/dashboard' => $this->fabrique->medecin(),
            '/patient/dashboard' => $this->fabrique->patient(),
        ] as $espace => $compte) {
            $this->seConnecter($compte);
            if (!$compte instanceof Patient) {
                self::assertResponseRedirects('/login/code');
                $code = $this->codeEnvoyeA((string) $compte->getEmail());
                $this->navigateur->followRedirect();
                $this->envoyer('Valider', ['code' => ['code' => $code]]);
            }
            self::assertResponseRedirects($espace);
            $this->navigateur->followRedirect();
            self::assertResponseIsSuccessful();
            $this->navigateur->request('GET', '/logout');
            self::assertResponseRedirects();
            self::assertResponseHeaderSame('Clear-Site-Data', '"cache"');
        }
        $this->navigateur->request('GET', '/patient/dashboard');
        self::assertResponseRedirects('/login');
    }

    #[TestDox('Le mot de passe seul n’ouvre ni l’espace d’un médecin ni celui de l’administrateur')]
    public function testLeCodeEstObligatoire(): void
    {
        foreach ([
            '/admin/dashboard' => $this->fabrique->administrateur(),
            '/medecin/dashboard' => $this->fabrique->medecin(),
        ] as $espace => $compte) {
            $this->seConnecter($compte);
            $faux = \sprintf('%06d', ((int) $this->codeEnvoyeA((string) $compte->getEmail()) + 1) % 1_000_000);

            $this->ouvrir('/login/code');
            $this->envoyer('Valider', ['code' => ['code' => $faux]]);
            $this->assertSaisieRefusee('Code incorrect.');
            $this->navigateur->request('GET', $espace);
            self::assertResponseRedirects('/login');
        }
    }

    public function testLeVisiteurRevientALaPageDemandee(): void
    {
        $this->navigateur->request('GET', '/patient/ordonnances');
        $this->seConnecter($this->fabrique->patient());

        self::assertStringEndsWith('/patient/ordonnances', (string) $this->navigateur->getResponse()->headers->get('Location'));
    }

    public function testLeRefusNeDitPasSiLAdresseExiste(): void
    {
        $messages = [];
        foreach ([$this->fabrique->patient()->getEmail(), 'inconnu@example.test'] as $email) {
            $this->seConnecter((string) $email, 'mauvais');
            $this->navigateur->followRedirect();
            $messages[] = $this->navigateur->getCrawler()->filter('.alert-danger')->text();
        }

        self::assertSame($messages[0], $messages[1]);
    }

    public function testUneAdresseVideEstRefusee(): void
    {
        $this->seConnecter('', 'mot de passe');
        $this->navigateur->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'Identifiants invalides');
    }

    #[TestDox('Une empreinte aux anciens réglages est remplacée à la connexion, avec le même mot de passe')]
    public function testRenforcementDeLEmpreinte(): void
    {
        $ancienne = password_hash(Fabrique::MOT_DE_PASSE, \PASSWORD_BCRYPT, ['cost' => 5]);
        $patient = $this->fabrique->patient()->setPassword($ancienne);
        self::entityManager()->flush();

        $this->seConnecter($patient);

        $nouvelle = (string) self::relire($patient)->getPassword();
        self::assertNotSame($ancienne, $nouvelle);
        self::assertTrue(password_verify(Fabrique::MOT_DE_PASSE, $nouvelle));
    }

    public function testLesEssaisRepetesSontBloques(): void
    {
        $patient = $this->fabrique->patient();
        for ($essai = 1; $essai <= 5; ++$essai) {
            $this->seConnecter($patient, 'mauvais');
        }
        $this->seConnecter($patient);
        $this->navigateur->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'Trop de tentatives de connexion');
    }

    public function testUnCompteDesactiveNeSeConnectePas(): void
    {
        $patient = $this->fabrique->patient()->setActif(false);
        self::entityManager()->flush();

        $this->seConnecter($patient);
        $this->navigateur->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'Ce compte est désactivé');
    }

    public function testDesactiverUnCompteFermeSaSessionOuverte(): void
    {
        $patient = $this->fabrique->patient();
        $this->ouvrir('/patient/dashboard', $patient);

        self::relire($patient)->setActif(false);
        self::entityManager()->flush();
        $this->navigateur->request('GET', '/patient/dashboard');

        self::assertResponseRedirects('/login');
    }

    public function testLaSessionChangeDIdentifiantALaConnexion(): void
    {
        $this->ouvrir('/login');
        $avant = $this->navigateur->getCookieJar()->get('MOCKSESSID')?->getValue();
        $this->seConnecter($this->fabrique->patient());

        self::assertNotNull($avant);
        self::assertNotSame($avant, $this->navigateur->getCookieJar()->get('MOCKSESSID')?->getValue());
    }

    private function seConnecter(User|string $compte, string $motDePasse = Fabrique::MOT_DE_PASSE): void
    {
        $this->ouvrir('/login');
        $this->navigateur->submitForm('Se connecter', [
            'email' => $compte instanceof User ? $compte->getEmail() : $compte,
            '_password' => $motDePasse,
        ]);
    }
}
