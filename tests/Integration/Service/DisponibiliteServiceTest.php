<?php

namespace App\Tests\Integration\Service;

use App\Entity\Disponibilite;
use App\Entity\Medecin;
use App\Exception\RegleMetierException;
use App\Form\Model\PlageHoraire;
use App\Service\DisponibiliteService;
use App\Tests\Integration\IntegrationTestCase;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Ouverture et suppression des créneaux')]
final class DisponibiliteServiceTest extends IntegrationTestCase
{
    public function testOuvrirDeNouveauNeCreeQueLesCreneauxManquants(): void
    {
        $medecin = $this->fabrique->medecin();

        self::assertSame(3, $this->ouvrir($medecin, '09:00', '10:00'));
        self::assertSame(3, $this->ouvrir($medecin, '09:00', '11:00'));
        self::assertSame(6, self::compter(Disponibilite::class));
        self::assertSame(3, $this->ouvrir($this->fabrique->medecin(), '09:00', '10:00'), 'Un autre médecin a ses propres créneaux.');
    }

    public function testUnCreneauQuiEnChevaucheUnAutreNEstPasCree(): void
    {
        $medecin = $this->fabrique->medecin();
        $this->fabrique->creneau($medecin, 'tomorrow 09:10');

        self::assertSame(1, $this->ouvrir($medecin, '09:00', '10:00'));
    }

    public function testUnePlageDejaOuverteEstSignalee(): void
    {
        $medecin = $this->fabrique->medecin();
        $this->ouvrir($medecin, '09:00', '10:00');

        $this->expectExceptionObject(new RegleMetierException('Vos créneaux sont déjà ouverts sur cette plage horaire.'));
        $this->ouvrir($medecin, '09:00', '10:00');
    }

    public function testUnePlagePlusCourteQuUnCreneauEstRefusee(): void
    {
        $this->expectExceptionObject(new RegleMetierException('Une plage horaire dure au moins 20 minutes.'));
        $this->ouvrir($this->fabrique->medecin(), '09:00', '09:10');
    }

    #[TestDox('Le même créneau créé au même instant depuis deux fenêtres : une seule création, un message clair')]
    public function testOuverturesSimultanees(): void
    {
        $medecin = $this->fabrique->medecin();
        $this->pendantLEnregistrement(static fn (Connection $connexion) => $connexion->insert('disponibilite', [
            'medecin_id' => $medecin->getId(),
            'date_debut' => new \DateTimeImmutable('tomorrow 09:00')->format('Y-m-d H:i:s'),
            'date_fin' => new \DateTimeImmutable('tomorrow 09:20')->format('Y-m-d H:i:s'),
        ]));

        $this->expectExceptionObject(new RegleMetierException("Ces créneaux viennent déjà d'être créés."));
        $this->ouvrir($medecin, '09:00', '10:00');
    }

    #[TestDox('Un patient réserve pendant que le médecin supprime le créneau : son rendez-vous est protégé')]
    public function testSuppressionPendantUneReservation(): void
    {
        $medecin = $this->fabrique->medecin();
        $libre = $this->fabrique->creneau($medecin, 'tomorrow 11:00');
        $reserve = $this->fabrique->rendezVous($this->fabrique->patient(), $medecin, 'tomorrow 12:00');
        $this->pendantLEnregistrement(static fn (Connection $connexion) => $connexion->update(
            'rendez_vous',
            ['disponibilite_id' => $libre->getId()],
            ['id' => $reserve->getId()],
        ));

        $this->expectExceptionObject(new RegleMetierException("Ce créneau est réservé : annulez d'abord le rendez-vous."));
        self::service(DisponibiliteService::class)->supprimer($libre);
    }

    public function testUnCreneauReserveNeSeSupprimePas(): void
    {
        $medecin = $this->fabrique->medecin();
        $service = self::service(DisponibiliteService::class);
        $service->supprimer($this->fabrique->creneau($medecin, 'tomorrow 11:00'));
        self::assertSame(0, self::compter(Disponibilite::class));

        $this->expectExceptionObject(new RegleMetierException("Ce créneau est réservé : annulez d'abord le rendez-vous."));
        $service->supprimer($this->fabrique->creneauReserve($medecin));
    }

    private function ouvrir(Medecin $medecin, string $debut, string $fin): int
    {
        $plage = new PlageHoraire();
        $plage->date = new \DateTimeImmutable('tomorrow');
        $plage->heureDebut = new \DateTimeImmutable($debut);
        $plage->heureFin = new \DateTimeImmutable($fin);

        return self::service(DisponibiliteService::class)->ouvrir($medecin, $plage);
    }
}
