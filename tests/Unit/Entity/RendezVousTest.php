<?php

namespace App\Tests\Unit\Entity;

use App\Entity\Consultation;
use App\Entity\Disponibilite;
use App\Entity\DossierMedical;
use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Enum\StatutRendezVous;
use App\Exception\RegleMetierException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

#[TestDox('Règles d’un rendez-vous')]
final class RendezVousTest extends TestCase
{
    public function testReprendLeMedecinLaDateEtLaDureeDeSonCreneau(): void
    {
        $creneau = $this->creneau('tomorrow 10:00');
        $rendezVous = new RendezVous(new Patient(), $creneau);

        self::assertSame($creneau->getMedecin(), $rendezVous->getMedecin());
        self::assertEquals(new \DateTimeImmutable('tomorrow 10:00'), $rendezVous->getDateHeure());
        self::assertEquals(new \DateTimeImmutable('tomorrow 10:20'), $rendezVous->getDateFin());
        self::assertSame(20, $rendezVous->getDuree());
        self::assertSame(StatutRendezVous::EnAttente, $rendezVous->getStatut());
        self::assertTrue($rendezVous->estActif());
    }

    public function testLAnnulationLibereLeCreneauEtGardeLaDate(): void
    {
        $creneau = $this->creneau('tomorrow 10:00');
        $rendezVous = new RendezVous(new Patient(), $creneau);
        self::assertFalse($creneau->estLibre());

        $rendezVous->annuler();

        self::assertTrue($creneau->estLibre());
        self::assertEquals(new \DateTimeImmutable('tomorrow 10:00'), $rendezVous->getDateHeure());
        self::assertFalse($rendezVous->estActif());
    }

    public function testLaConsultationTermineLeRendezVousConfirme(): void
    {
        $rendezVous = $this->rendezVous('-5 minutes', StatutRendezVous::Confirme);
        $consultation = new Consultation(new DossierMedical($rendezVous->getPatient()), $rendezVous->getMedecin());

        $rendezVous->terminer($consultation);

        self::assertSame(StatutRendezVous::Termine, $rendezVous->getStatut());
        self::assertSame($consultation, $rendezVous->getConsultation());
    }

    public static function actionsRefusees(): iterable
    {
        $passe = 'heure de ce rendez-vous est passée';

        yield 'confirmer une demande annulée' => ['tomorrow', StatutRendezVous::Annule, 'confirmer', '« Annulé »'];
        yield 'confirmer deux fois' => ['tomorrow', StatutRendezVous::Confirme, 'confirmer', '« Confirmé »'];
        yield 'confirmer une demande dont l’heure est passée' => ['yesterday', StatutRendezVous::EnAttente, 'confirmer', $passe];
        yield 'annuler deux fois' => ['tomorrow', StatutRendezVous::Annule, 'annuler', '« Annulé »'];
        yield 'annuler un rendez-vous terminé' => ['yesterday', StatutRendezVous::Termine, 'annuler', '« Terminé »'];
        yield 'annuler un rendez-vous confirmé qui a pu avoir lieu' => ['yesterday', StatutRendezVous::Confirme, 'annuler', $passe];
    }

    #[DataProvider('actionsRefusees')]
    public function testActionRefusee(string $jour, StatutRendezVous $statut, string $action, string $explication): void
    {
        $rendezVous = $this->rendezVous("$jour 10:00", $statut);

        try {
            'confirmer' === $action ? $rendezVous->confirmer() : $rendezVous->annuler();
            self::fail('L’action aurait dû être refusée.');
        } catch (RegleMetierException $refus) {
            self::assertStringContainsString($explication, $refus->getMessage());
            self::assertSame($statut, $rendezVous->getStatut());
        }
    }

    #[TestDox('La consultation se saisit pour un rendez-vous confirmé, à partir de son heure')]
    public function testMomentDeLaConsultation(): void
    {
        foreach ([StatutRendezVous::EnAttente, StatutRendezVous::Annule, StatutRendezVous::Termine] as $statut) {
            self::assertFalse($this->rendezVous('-5 minutes', $statut)->peutEtreConsulte(), $statut->value);
        }
        self::assertFalse($this->rendezVous('+5 minutes', StatutRendezVous::Confirme)->peutEtreConsulte());
        self::assertTrue($this->rendezVous('-5 minutes', StatutRendezVous::Confirme)->peutEtreConsulte());
    }

    public static function creneauxVoisins(): iterable
    {
        yield 'à la même heure' => ['tomorrow 10:00', true];
        yield 'commencé avant la fin' => ['tomorrow 10:10', true];
        yield 'fini après le début' => ['tomorrow 09:50', true];
        yield 'juste avant' => ['tomorrow 09:40', false];
        yield 'juste après' => ['tomorrow 10:20', false];
    }

    #[DataProvider('creneauxVoisins')]
    public function testHeureOccupee(string $debut, bool $occupee): void
    {
        $rendezVous = $this->rendezVous('tomorrow 10:00', StatutRendezVous::Confirme);

        self::assertSame($occupee, $rendezVous->occupe($this->creneau($debut)));
    }

    private function creneau(string $debut): Disponibilite
    {
        $debut = new \DateTimeImmutable($debut);

        return new Disponibilite(new Medecin(), $debut, $debut->modify('+20 minutes'));
    }

    private function rendezVous(string $debut, StatutRendezVous $statut): RendezVous
    {
        $rendezVous = new RendezVous(new Patient(), $this->creneau($debut));
        new \ReflectionProperty(RendezVous::class, 'statut')->setValue($rendezVous, $statut);

        return $rendezVous;
    }
}
