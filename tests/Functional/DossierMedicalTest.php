<?php

namespace App\Tests\Functional;

use App\Entity\DossierMedical;
use App\Enum\StatutRendezVous;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Dossier médical')]
final class DossierMedicalTest extends ParcoursTestCase
{
    #[TestDox('Un médecin ouvre un dossier dès le rendez-vous confirmé, jamais avant ni chez un confrère')]
    public function testAccesDuMedecin(): void
    {
        $medecin = $this->fabrique->medecin();
        $codes = [];
        foreach ([
            [StatutRendezVous::EnAttente, 403],
            [StatutRendezVous::Annule, 403],
            [StatutRendezVous::Confirme, 200],
            [StatutRendezVous::Termine, 200],
        ] as $heure => [$statut, $code]) {
            $patient = $this->fabrique->patient();
            $this->fabrique->rendezVous($patient, $medecin, "tomorrow 1$heure:00", $statut);
            $codes["/medecin/dossier/{$patient->getId()}"] = $code;
        }
        $confrere = $this->fabrique->medecin();

        foreach ($codes as $adresse => $code) {
            $this->navigateur->loginUser($medecin);
            $this->navigateur->request('GET', $adresse);
            self::assertResponseStatusCodeSame($code, $adresse);

            $this->navigateur->loginUser($confrere);
            $this->navigateur->request('GET', $adresse);
            self::assertResponseStatusCodeSame(403, $adresse);
        }
    }

    public function testLesConsultationsSontDansLOrdreDeLaPlusRecente(): void
    {
        $patient = $this->fabrique->patient();
        $medecin = $this->fabrique->medecin();
        $this->fabrique->consultation($patient, $medecin, 'Ancienne', '-1 year');
        $this->fabrique->consultation($patient, $medecin, 'Récente', '-1 day');
        $this->fabrique->consultation($this->fabrique->patient(), $medecin, 'Celle d’un autre');

        $this->ouvrir('/patient/mon-dossier-medical', $patient);

        self::assertSame(
            ['Récente', 'Ancienne'],
            $this->navigateur->getCrawler()->filter('.consultation-card h3')->extract(['_text']),
        );
    }

    public function testLireUnDossierVideNEcritRienEnBase(): void
    {
        $this->ouvrir('/patient/mon-dossier-medical', $this->fabrique->patient());

        self::assertSelectorTextContains('main', 'Aucune consultation enregistrée');
        self::assertSame(0, self::compter(DossierMedical::class));
    }
}
