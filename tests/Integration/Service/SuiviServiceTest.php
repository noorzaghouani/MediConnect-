<?php

namespace App\Tests\Integration\Service;

use App\Enum\StatutRendezVous;
use App\Repository\RendezVousRepository;
use App\Service\SuiviService;
use App\Tests\Integration\IntegrationTestCase;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Suivi des patients')]
final class SuiviServiceTest extends IntegrationTestCase
{
    #[TestDox('La consultation à saisir est celle du prochain rendez-vous, à défaut celle du dernier passé')]
    public function testRendezVousAConsulter(): void
    {
        $medecin = $this->fabrique->medecin();
        [$oublie, $regulier, $termine] = [$this->fabrique->patient(), $this->fabrique->patient(), $this->fabrique->patient()];
        $this->fabrique->rendezVous($oublie, $medecin, '-9 days 10:00', StatutRendezVous::Confirme);
        $dernier = $this->fabrique->rendezVous($oublie, $medecin, '-2 days 10:00', StatutRendezVous::Confirme);
        $this->fabrique->rendezVous($regulier, $medecin, '-3 days 10:00', StatutRendezVous::Confirme);
        $prochain = $this->fabrique->rendezVous($regulier, $medecin, '+1 day 10:00', StatutRendezVous::Confirme);
        $this->fabrique->rendezVous($regulier, $medecin, '+5 days 10:00', StatutRendezVous::Confirme);
        $this->fabrique->rendezVous($termine, $medecin, 'yesterday 10:00', StatutRendezVous::Termine);
        $this->fabrique->rendezVous($termine, $this->fabrique->medecin(), 'tomorrow 10:00', StatutRendezVous::Confirme);

        self::assertSame(
            [$oublie->getId() => $dernier, $regulier->getId() => $prochain],
            self::service(SuiviService::class)->aConsulter($medecin, [$oublie, $regulier, $termine]),
        );
        self::assertSame([], self::service(SuiviService::class)->aConsulter($medecin, []));
    }

    public function testUnMedecinEstReproposeApresUneAnnulation(): void
    {
        $medecin = $this->fabrique->medecin();
        $patient = $this->fabrique->patient();
        $proposer = fn (): ?object => self::service(SuiviService::class)
            ->medecinAReproposer(self::service(RendezVousRepository::class)->findDuPatient($patient));

        self::assertNull($proposer());

        $this->fabrique->rendezVous($patient, $medecin, 'tomorrow 10:00', StatutRendezVous::Annule);
        self::assertSame($medecin, $proposer());

        $this->fabrique->rendezVous($patient, $medecin, 'tomorrow 11:00');
        self::assertNull($proposer(), 'Le patient a déjà une nouvelle demande.');
    }
}
