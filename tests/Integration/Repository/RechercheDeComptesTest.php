<?php

namespace App\Tests\Integration\Repository;

use App\Entity\Patient;
use App\Entity\User;
use App\Enum\StatutRendezVous;
use App\Repository\MedecinRepository;
use App\Repository\Page;
use App\Repository\PatientRepository;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Recherche de comptes')]
final class RechercheDeComptesTest extends IntegrationTestCase
{
    public function testUnPatientNeTrouveQueLesMedecinsVerifiesEtActifs(): void
    {
        $cardiologie = $this->fabrique->specialite('Cardiologie');
        $trouve = $this->fabrique->medecin('Benali', specialite: $cardiologie);
        $this->fabrique->medecin('Benalia', verifie: false, specialite: $cardiologie);
        $this->fabrique->medecin('Benaissa', specialite: $cardiologie)->setActif(false);
        self::entityManager()->flush();

        $repository = self::service(MedecinRepository::class);

        self::assertSame([$trouve], $repository->findReservables('bena', '', ''));
        self::assertSame([$trouve], $repository->findReservables('', '', 'Cardio'));
        self::assertSame([], $repository->findReservables('Benali', 'Autre', ''));
        foreach (['%', '_', 'b%li', '!'] as $joker) {
            self::assertSame([], $repository->findReservables($joker, '', ''), $joker);
        }
    }

    public function testLAdministrateurChercheParNomEmailTelephoneOuSpecialite(): void
    {
        $medecin = $this->fabrique->medecin('Haddad', verifie: false, specialite: $this->fabrique->specialite('Neurologie'));
        $this->fabrique->medecin('Autre');
        $patient = $this->fabrique->patient('Trabelsi');
        $this->fabrique->patient('Autre');

        $medecins = self::service(MedecinRepository::class);
        foreach (['hadd', 'Prenom Haddad', ' haddad prenom ', (string) $medecin->getEmail(), 'neuro'] as $terme) {
            self::assertSame([$medecin], $medecins->rechercher($terme, 1)->elements, $terme);
        }
        self::assertSame([$patient], self::service(PatientRepository::class)->rechercher('trab', 1)->elements);
        self::assertSame(2, self::service(PatientRepository::class)->rechercher('+216', 1)->total);
    }

    #[TestDox('Un médecin cherche parmi les patients qu’il suit, et seulement parmi eux')]
    public function testPatientsSuivis(): void
    {
        $medecin = $this->fabrique->medecin();
        $ancien = $this->fabrique->patient('Ben Salah');
        $this->fabrique->rendezVous($ancien, $medecin, '-1 year 10:00', StatutRendezVous::Termine);
        $regulier = $this->fabrique->patient('Trabelsi');
        $this->fabrique->rendezVous($regulier, $medecin, 'tomorrow 10:00', StatutRendezVous::Confirme);
        $this->fabrique->rendezVous($regulier, $medecin, 'tomorrow 11:00', StatutRendezVous::Confirme);
        $this->fabrique->rendezVous($this->fabrique->patient('Demande'), $medecin, 'tomorrow 12:00');
        $this->fabrique->rendezVous($this->fabrique->patient('Perdu de vue'), $medecin, '-3 years 10:00', StatutRendezVous::Termine);
        $this->fabrique->rendezVous($this->fabrique->patient('Ailleurs'), $this->fabrique->medecin(), statut: StatutRendezVous::Confirme);

        $patients = self::service(PatientRepository::class);

        self::assertSame([$ancien, $regulier], $patients->rechercherSuivis($medecin, '', 1)->elements, 'Chacun n’apparaît qu’une fois.');
        self::assertSame([$ancien], $patients->rechercherSuivis($medecin, 'ben salah prenom', 1)->elements);
        self::assertSame(0, $patients->rechercherSuivis($medecin, 'Ailleurs', 1)->total);
    }

    public function testLesListesSontPaginees(): void
    {
        for ($i = 0; $i <= Page::TAILLE; ++$i) {
            $this->fabrique->patient(\sprintf('Patient %s', \chr(65 + $i)));
        }
        $patients = self::service(PatientRepository::class);

        self::assertCount(Page::TAILLE, $patients->rechercher('', 1)->elements);
        self::assertSame(2, $patients->rechercher('', 1)->nombreDePages);
        self::assertSame(['Patient P'], array_map(
            static fn (Patient $patient): ?string => $patient->getNom(),
            $patients->rechercher('', 2)->elements,
        ));
        self::assertSame(1, $patients->rechercher('', \PHP_INT_MIN)->numero);
        self::assertSame(2, $patients->rechercher('', \PHP_INT_MAX)->numero);
        self::assertSame(1, $patients->rechercher('introuvable', 3)->numero);
    }

    public function testLesDemandesSontTraiteesDansLOrdreDArrivee(): void
    {
        $premiere = $this->fabrique->medecin('Premier', verifie: false);
        $seconde = $this->fabrique->medecin('Second', verifie: false);
        new \ReflectionProperty(User::class, 'createdAt')->setValue($premiere, new \DateTimeImmutable('-2 days'));
        self::entityManager()->flush();
        $this->fabrique->medecin('Verifie');

        $medecins = self::service(MedecinRepository::class);

        self::assertSame([$premiere, $seconde], $medecins->findEnAttente());
        self::assertSame(2, $medecins->compterEnAttente());
    }
}
