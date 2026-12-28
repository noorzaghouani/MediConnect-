<?php

namespace App\Tests\Integration\Service;

use App\Entity\Consultation;
use App\Entity\RendezVous;
use App\Enum\StatutRendezVous;
use App\Exception\RegleMetierException;
use App\Repository\DisponibiliteRepository;
use App\Repository\RendezVousRepository;
use App\Service\ConsultationService;
use App\Service\NotificationService;
use App\Service\ReservationService;
use App\Tests\Integration\IntegrationTestCase;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Réservation, confirmation, annulation et consultation')]
final class ReservationServiceTest extends IntegrationTestCase
{
    public function testReserverPuisAnnulerRendLeCreneauAuxAutresPatients(): void
    {
        $creneau = $this->fabrique->creneau($this->fabrique->medecin());
        $reservations = self::service(ReservationService::class);

        $rendezVous = $reservations->reserver($this->fabrique->patient(), $creneau);
        self::assertFalse(self::relire($creneau)->estLibre());

        $reservations->annuler($rendezVous = self::relire($rendezVous), $rendezVous->getPatient());
        $creneau = self::relire($creneau);
        self::assertTrue($creneau->estLibre());

        $reservations->reserver($this->fabrique->patient(), $creneau);
        self::assertSame(2, self::compter(RendezVous::class));
    }

    public function testAnnulerNeLibereQueSonPropreCreneau(): void
    {
        $medecin = $this->fabrique->medecin();
        $annule = $this->fabrique->rendezVous($this->fabrique->patient(), $medecin, 'tomorrow 10:00');
        $voisin = $this->fabrique->creneau($medecin, 'tomorrow 10:20');
        self::service(ReservationService::class)->reserver($this->fabrique->patient(), $voisin);

        self::service(ReservationService::class)->annuler($annule, $annule->getPatient());

        self::assertFalse(self::relire($voisin)->estLibre());
        self::assertCount(1, self::service(DisponibiliteRepository::class)->findReservables(self::relire($medecin)));
    }

    public function testCreneauxQuiNeSeReserventPas(): void
    {
        $patient = $this->fabrique->patient();
        $medecin = $this->fabrique->medecin();
        $refuses = [
            'déjà pris' => $this->fabrique->creneauReserve($medecin),
            'passé' => $this->fabrique->creneau($medecin, '-1 minute'),
            'médecin non vérifié' => $this->fabrique->creneau($this->fabrique->medecin(verifie: false)),
        ];

        foreach ($refuses as $cas => $creneau) {
            try {
                self::service(ReservationService::class)->reserver($patient, $creneau);
                self::fail("Créneau $cas : la réservation aurait dû être refusée.");
            } catch (RegleMetierException $refus) {
                self::assertSame("Ce créneau n'est plus disponible.", $refus->getMessage());
            }
        }
        self::assertSame(1, self::compter(RendezVous::class));
    }

    #[TestDox('Un patient n’a jamais deux rendez-vous à la même heure')]
    public function testReserverAUneHeureDejaPrise(): void
    {
        $patient = $this->fabrique->patient();
        $medecin = $this->fabrique->medecin();
        $this->fabrique->rendezVous($patient, $this->fabrique->medecin(), 'tomorrow 10:00');
        $reservations = self::service(ReservationService::class);
        $reservations->reserver($patient, $this->fabrique->creneau($medecin, 'tomorrow 10:20'));

        $this->expectExceptionObject(new RegleMetierException('Vous avez déjà un rendez-vous à cette heure.'));
        $reservations->reserver($patient, $this->fabrique->creneau($medecin, 'tomorrow 09:50'));
    }

    public function testDeplacerVersUneHeureDejaPrise(): void
    {
        $patient = $this->fabrique->patient();
        $medecin = $this->fabrique->medecin();
        $rendezVous = $this->fabrique->rendezVous($patient, $medecin, 'tomorrow 10:00');
        $this->fabrique->rendezVous($patient, $this->fabrique->medecin(), 'tomorrow 15:00');

        $this->expectExceptionObject(new RegleMetierException('Vous avez déjà un rendez-vous à cette heure.'));
        self::service(ReservationService::class)->deplacer($rendezVous, $this->fabrique->creneau($medecin, 'tomorrow 15:10'));
    }

    #[TestDox('Un patient garde cinq rendez-vous à venir au plus, et peut toujours en déplacer un')]
    public function testNombreDeRendezVousAVenir(): void
    {
        $patient = $this->fabrique->patient();
        $medecin = $this->fabrique->medecin();
        $prevus = array_map(
            fn (int $jour): RendezVous => $this->fabrique->rendezVous($patient, $medecin, "+$jour days 10:00"),
            range(1, 5),
        );
        $reservations = self::service(ReservationService::class);

        $creneau = $this->fabrique->creneau($medecin, '+5 days 10:10');
        $reservations->deplacer($prevus[4], $creneau);
        self::assertSame($creneau->getDateDebut(), $prevus[4]->getDateHeure());

        $this->expectExceptionObject(new RegleMetierException('Vous avez déjà 5 rendez-vous à venir.'));
        $reservations->reserver($patient, $this->fabrique->creneau($medecin, '+6 days 10:00'));
    }

    #[TestDox('Deux patients réservent au même instant : un seul obtient le créneau')]
    public function testReservationsSimultanees(): void
    {
        $creneau = $this->fabrique->creneau($this->fabrique->medecin());
        $second = $this->fabrique->patient();

        self::entityManager()->getConnection()->insert('rendez_vous', [
            'patient_id' => $this->fabrique->patient()->getId(),
            'medecin_id' => $creneau->getMedecin()->getId(),
            'disponibilite_id' => $creneau->getId(),
            'date_heure' => $creneau->getDateDebut()->format('Y-m-d H:i:s'),
            'duree' => 20,
            'statut' => 'en_attente',
            'created_at' => '2026-01-01 00:00:00',
        ]);
        self::assertTrue($creneau->estLibre());

        $this->expectExceptionObject(new RegleMetierException("Ce créneau n'est plus disponible."));
        self::service(ReservationService::class)->reserver($second, $creneau);
    }

    #[TestDox('Le patient annule pendant que le médecin confirme : la confirmation est refusée')]
    public function testConfirmationApresAnnulationSimultanee(): void
    {
        $rendezVous = $this->fabrique->rendezVous($this->fabrique->patient(), $this->fabrique->medecin());
        self::entityManager()->getConnection()->update('rendez_vous', ['statut' => 'annule'], ['id' => $rendezVous->getId()]);
        self::assertSame(StatutRendezVous::EnAttente, $rendezVous->getStatut());

        try {
            self::service(ReservationService::class)->confirmer($rendezVous);
            self::fail('La confirmation aurait dû être refusée.');
        } catch (RegleMetierException) {
            $statut = self::entityManager()->getConnection()->fetchOne('SELECT statut FROM rendez_vous');
            self::assertSame('annule', $statut);
        }
    }

    public function testUneConsultationParRendezVousConfirme(): void
    {
        $rendezVous = $this->fabrique->rendezVous($this->fabrique->patient(), $this->fabrique->medecin(), '-5 minutes', StatutRendezVous::Confirme);
        $consultations = self::service(ConsultationService::class);

        $compteRendu = $consultations->preparer($rendezVous)->setMotif('Fièvre')->setDiagnostic('Grippe');
        $consultations->enregistrer($rendezVous, $compteRendu);

        $rendezVous = self::relire($rendezVous);
        self::assertSame(StatutRendezVous::Termine, $rendezVous->getStatut());
        self::assertSame('Grippe', $rendezVous->getConsultation()?->getDiagnostic());

        try {
            $consultations->preparer($rendezVous);
            self::fail('Une seconde consultation aurait dû être refusée.');
        } catch (RegleMetierException) {
            self::assertSame(1, self::compter(Consultation::class));
        }
    }

    #[TestDox('Le journal d’audit garde des identifiants, jamais un nom ni une donnée médicale')]
    public function testJournal(): void
    {
        $journal = new TestHandler();
        $reservations = new ReservationService(
            self::entityManager(),
            self::service(RendezVousRepository::class),
            self::service(NotificationService::class),
            new Logger('audit', [$journal]),
        );
        $rendezVous = $this->fabrique->rendezVous($this->fabrique->patient('NomSecret'), $this->fabrique->medecin(), '-5 minutes', StatutRendezVous::Confirme);
        $dossier = $this->fabrique->dossier($rendezVous->getPatient());

        $reservations->terminer($rendezVous, new Consultation($dossier, $rendezVous->getMedecin())->setMotif('MotifSecret')->setDiagnostic('D'));

        self::assertTrue($journal->hasInfo('Consultation enregistrée'));
        self::assertSame(['rendez_vous', 'patient', 'medecin'], array_keys($journal->getRecords()[0]->context));
        self::assertStringNotContainsString('Secret', (string) json_encode($journal->getRecords()));
    }
}
