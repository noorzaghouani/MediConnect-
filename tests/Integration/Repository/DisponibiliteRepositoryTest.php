<?php

namespace App\Tests\Integration\Repository;

use App\Entity\Disponibilite;
use App\Enum\StatutRendezVous;
use App\Repository\DisponibiliteRepository;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Créneaux proposés aux patients')]
final class DisponibiliteRepositoryTest extends IntegrationTestCase
{
    public function testSeulsLesCreneauxReellementReservablesSontProposes(): void
    {
        $medecin = $this->fabrique->medecin();
        $patient = $this->fabrique->patient();
        $libre = $this->fabrique->creneau($medecin, 'tomorrow 10:00');
        $this->fabrique->creneau($medecin, 'yesterday 10:00');
        $this->fabrique->rendezVous($patient, $medecin, 'tomorrow 11:00');
        $this->fabrique->rendezVous($patient, $medecin, 'tomorrow 12:00', StatutRendezVous::Annule);
        $this->fabrique->creneau($this->fabrique->medecin(verifie: false), 'tomorrow 10:00');
        $desactive = $this->fabrique->medecin();
        $this->fabrique->creneau($desactive, 'tomorrow 10:00');
        $desactive->setActif(false);
        self::entityManager()->flush();

        $repository = self::service(DisponibiliteRepository::class);
        $heures = static fn (array $creneaux): array => array_map(
            static fn (Disponibilite $creneau): string => $creneau->getDateDebut()->format('H:i'),
            $creneaux,
        );

        self::assertSame(['10:00', '12:00'], $heures($repository->findReservables($medecin)));
        self::assertSame(['10:00', '12:00'], $heures($repository->findReservablesLe(new \DateTimeImmutable('tomorrow'), null)));
        self::assertSame([], $repository->findReservablesLe(new \DateTimeImmutable('+2 days'), null));
        self::assertSame($libre, $repository->findReservables($medecin)[0]);
    }

    public function testLaRechercheParSpecialiteEcarteLesAutresMedecins(): void
    {
        $cardiologie = $this->fabrique->specialite('Cardiologie');
        $cardiologue = $this->fabrique->medecin('Coeur', specialite: $cardiologie);
        $creneau = $this->fabrique->creneau($cardiologue);
        $this->fabrique->creneau($this->fabrique->medecin('Peau'));

        self::assertSame(
            [$creneau],
            self::service(DisponibiliteRepository::class)->findReservablesLe(new \DateTimeImmutable('tomorrow'), $cardiologie),
        );
    }
}
