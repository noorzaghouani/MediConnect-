<?php

namespace App\Tests\Integration\Command;

use App\Command\Dev\CreateDemoUsersCommand;
use App\Command\Dev\ResetPasswordsCommand;
use App\Command\Dev\SeedDisponibilitesCommand;
use App\Entity\Administrateur;
use App\Entity\Disponibilite;
use App\Entity\Speciality;
use App\Entity\User;
use App\Repository\AdministrateurRepository;
use App\Repository\MedecinRepository;
use App\Repository\SpecialityRepository;
use App\Repository\UserRepository;
use App\Service\DisponibiliteService;
use App\Service\InscriptionService;
use App\Service\MotDePasseService;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[BackupGlobals(true)]
#[TestDox('Commandes')]
final class CommandesTest extends IntegrationTestCase
{
    public function testLesSpecialitesNeSontAjouteesQuUneFois(): void
    {
        $this->fabrique->specialite('Cardiologie');

        $commande = $this->lancer('app:load-specialities');
        $commande->assertCommandIsSuccessful();
        self::assertStringContainsString('24 spécialité(s) ajoutée(s)', $commande->getDisplay());

        self::assertStringContainsString('0 spécialité(s) ajoutée(s)', $this->lancer('app:load-specialities')->getDisplay());
        self::assertSame(25, self::compter(Speciality::class));
    }

    public function testLePremierAdministrateurVientDeLEnvironnement(): void
    {
        $_SERVER['ADMIN_EMAIL'] = 'chef@example.test';
        $_SERVER['ADMIN_PASSWORD'] = 'Mot-de-passe-1';

        $this->lancer('app:create-admin')->assertCommandIsSuccessful();
        self::assertNotNull(self::service(AdministrateurRepository::class)->findOneBy(['email' => 'chef@example.test']));

        $this->lancer('app:create-admin')->assertCommandIsSuccessful();
        self::assertSame(1, self::compter(Administrateur::class));
    }

    public function testUnMotDePasseAdministrateurFaibleEstRefuse(): void
    {
        $_SERVER['ADMIN_PASSWORD'] = 'admin';

        self::assertSame(Command::FAILURE, $this->lancer('app:create-admin')->getStatusCode());
        self::assertSame(0, self::compter(Administrateur::class));
    }

    public function testSansMotDePasseAucunCompteParDefautNEstCree(): void
    {
        $commande = $this->lancer('app:create-admin');

        $commande->assertCommandIsSuccessful();
        self::assertStringContainsString('Aucun administrateur', $commande->getDisplay());
        self::assertSame(0, self::compter(Administrateur::class));
    }

    #[TestDox('Les comptes de démonstration reçoivent un mot de passe tiré au hasard, affiché une seule fois')]
    public function testComptesDeDemonstration(): void
    {
        $commande = new CreateDemoUsersCommand(
            self::service(UserRepository::class),
            self::service(SpecialityRepository::class),
            self::service(InscriptionService::class),
        );
        self::assertSame(Command::FAILURE, $this->lancer($commande)->getStatusCode(), 'Le médecin a besoin d’une spécialité.');

        $this->fabrique->specialite('Médecine générale');
        $resultat = $this->lancer($commande);
        $resultat->assertCommandIsSuccessful();
        self::assertMatchesRegularExpression('/medecin@mediconnect\.com\s+Demo-[0-9a-f]{12}!/', $resultat->getDisplay());

        self::assertStringContainsString('existent déjà', $this->lancer($commande)->getDisplay());
        self::assertSame(3, self::compter(User::class));
    }

    #[TestDox('Mots de passe oubliés sur un poste : tous les comptes sont listés et reçoivent le même, tiré au hasard')]
    public function testMotsDePasseOublies(): void
    {
        $this->fabrique->administrateur();
        $this->fabrique->medecin(verifie: false);
        $this->fabrique->patient()->setActif(false);
        $utilisateurs = self::service(UserRepository::class);

        $resultat = $this->lancer(new ResetPasswordsCommand($utilisateurs, self::service(MotDePasseService::class)));

        $resultat->assertCommandIsSuccessful();
        $motDePasse = preg_match('/^ +(Local-[0-9a-f]{12}!)\s*$/m', $resultat->getDisplay(), $trouve) ? $trouve[1] : '';
        foreach (['Administrateur', 'Médecin, en attente de validation', 'Désactivé'] as $etat) {
            self::assertStringContainsString($etat, $resultat->getDisplay());
        }
        foreach ($utilisateurs->findAll() as $compte) {
            self::assertStringContainsString($compte->getUserIdentifier(), $resultat->getDisplay());
            self::assertTrue(self::service(UserPasswordHasherInterface::class)->isPasswordValid($compte, $motDePasse));
        }
    }

    public function testLesCreneauxDeDemonstrationNeSontOuvertsQuUneFois(): void
    {
        $this->fabrique->medecin();
        $this->fabrique->medecin(verifie: false);
        $commande = new SeedDisponibilitesCommand(self::service(MedecinRepository::class), self::service(DisponibiliteService::class));

        self::assertStringContainsString('147 créneau(x) créé(s)', $this->lancer($commande)->getDisplay());
        self::assertStringContainsString('0 créneau(x) créé(s)', $this->lancer($commande)->getDisplay());
        self::assertSame(147, self::compter(Disponibilite::class));
    }

    private function lancer(string|callable $commande): CommandTester
    {
        $commande = new CommandTester(\is_string($commande) ? new Application(self::bootKernel())->find($commande) : $commande);
        $commande->execute([], ['interactive' => false]);

        return $commande;
    }
}
