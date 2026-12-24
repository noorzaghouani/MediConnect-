<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Administrateur;
use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\Speciality;
use App\Entity\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[TestDox('Comptes')]
final class UserTest extends TestCase
{
    public static function comptes(): iterable
    {
        yield 'patient' => [new Patient(), 'ROLE_PATIENT'];
        yield 'médecin' => [new Medecin(), 'ROLE_MEDECIN'];
        yield 'administrateur' => [new Administrateur(), 'ROLE_ADMIN'];
    }

    #[DataProvider('comptes')]
    public function testChaqueCompteNAQueLeRoleDeSonType(User $compte, string $role): void
    {
        self::assertSame([$role, 'ROLE_USER'], $compte->getRoles());
    }

    public function testNomsAffiches(): void
    {
        $medecin = new Medecin()->setPrenom('Élise')->setNom('Benoît');

        self::assertSame('Élise Benoît', $medecin->getNomComplet());
        self::assertSame('BENOÎT Élise', $medecin->getNomListe());
        self::assertSame('Dr. Élise Benoît', $medecin->getTitre());
        self::assertSame('Médecin généraliste', $medecin->getLibelleSpecialite());
        self::assertSame('Cardiologie', $medecin->setSpecialite(new Speciality()->setNom('Cardiologie'))->getLibelleSpecialite());
    }

    public function testSeulUnMedecinVerifieEtActifRecoitDesPatients(): void
    {
        self::assertFalse(new Medecin()->peutRecevoir());
        self::assertTrue(new Medecin()->setEstVerifie(true)->peutRecevoir());
        self::assertFalse(new Medecin()->setEstVerifie(true)->setActif(false)->peutRecevoir());
    }

    public static function changementsQuiDeconnectent(): iterable
    {
        yield 'compte désactivé' => [static fn (User $compte): User => $compte->setActif(false)];
        yield 'mot de passe changé' => [static fn (User $compte): User => $compte->setPassword('autre')];
        yield 'rôle changé' => [static fn (User $compte): User => $compte->setRoles(['ROLE_ADMIN'])];
        yield 'email changé' => [static fn (User $compte): User => $compte->setEmail('autre@example.test')];
    }

    #[DataProvider('changementsQuiDeconnectent')]
    public function testUnChangementSensibleFermeLesSessionsOuvertes(\Closure $changer): void
    {
        $enSession = new Patient()->setEmail('patient@example.test')->setPassword('empreinte');
        self::assertTrue($enSession->isEqualTo(clone $enSession));

        self::assertFalse($enSession->isEqualTo($changer(clone $enSession)));
    }

    public function testUnCompteSansEmailNEstJamaisIdentifie(): void
    {
        $this->expectException(\LogicException::class);

        new Patient()->getUserIdentifier();
    }
}
