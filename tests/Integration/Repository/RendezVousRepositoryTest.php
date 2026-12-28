<?php

namespace App\Tests\Integration\Repository;

use App\Enum\StatutRendezVous;
use App\Repository\RendezVousRepository;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Requêtes sur les rendez-vous')]
final class RendezVousRepositoryTest extends IntegrationTestCase
{
    public function testUneNouvelleDemandeResteVisibleMalgreDAnciensRendezVous(): void
    {
        $medecin = $this->fabrique->medecin();
        $patient = $this->fabrique->patient();
        for ($jours = 1; $jours <= 12; ++$jours) {
            $this->fabrique->rendezVous($patient, $medecin, "-$jours days 10:00", StatutRendezVous::Annule);
        }
        $tardive = $this->fabrique->rendezVous($patient, $medecin, '+3 days 10:00');
        $proche = $this->fabrique->rendezVous($patient, $medecin, '+2 days 10:00');

        self::assertSame(
            [$proche, $tardive],
            self::service(RendezVousRepository::class)->findProchains($medecin, StatutRendezVous::EnAttente),
        );
    }

    public function testUnPatientEstSuiviDesLaConfirmationEtLeResteEnsuite(): void
    {
        $medecin = $this->fabrique->medecin();
        $repository = self::service(RendezVousRepository::class);

        $patients = $suivis = [];
        foreach (StatutRendezVous::cases() as $statut) {
            $patients[] = $patient = $this->fabrique->patient();
            $this->fabrique->rendezVous($patient, $medecin, 'tomorrow '.(10 + \count($suivis)).':00', $statut);
            $suivis[$statut->value] = $repository->estSuivi($patient, $medecin);
        }

        self::assertSame(['en_attente' => false, 'confirme' => true, 'annule' => false, 'termine' => true], $suivis);
        self::assertEqualsCanonicalizing([$patients[1]->getId(), $patients[3]->getId()], $repository->idsSuivis($patients, $medecin));
        self::assertSame([], $repository->idsSuivis($patients, $this->fabrique->medecin()), 'Un autre médecin n’a aucun lien.');
        self::assertSame([], $repository->idsSuivis([], $medecin));
    }

    public function testLeSuiviSArreteDeuxAnsApresLeDernierRendezVous(): void
    {
        $medecin = $this->fabrique->medecin();
        foreach (['-23 months' => true, '-25 months' => false] as $date => $suivi) {
            $patient = $this->fabrique->patient();
            $this->fabrique->rendezVous($patient, $medecin, $date, StatutRendezVous::Termine);

            self::assertSame($suivi, self::service(RendezVousRepository::class)->estSuivi($patient, $medecin), $date);
        }
    }
}
