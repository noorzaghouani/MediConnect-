<?php

namespace App\Tests\Functional;

use App\Entity\DocumentMedical;
use App\Entity\DossierMedical;
use App\Enum\StatutRendezVous;
use App\Service\DocumentService;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\DomCrawler\Form;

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

    #[TestDox('Le patient ajoute des documents à son dossier, vingt au plus')]
    public function testDocuments(): void
    {
        $patient = $this->fabrique->patient();
        for ($numero = 1; $numero < DossierMedical::DOCUMENTS_MAX; ++$numero) {
            $this->fabrique->document($patient);
        }
        $this->ouvrir('/patient/mon-dossier-medical', $patient);
        $formulaire = $this->navigateur->getCrawler()->filter('form[name="document"]')->form(['document[titre]' => 'Radio']);

        $this->joindre($formulaire);
        $this->assertMessage('Document ajouté à votre dossier.');
        $this->joindre($formulaire);
        $this->assertMessage('Votre dossier contient déjà 20 documents.', 'danger');

        self::assertSame(DossierMedical::DOCUMENTS_MAX, self::compter(DocumentMedical::class));
        $ajoute = self::entityManager()->getRepository(DocumentMedical::class)->findOneBy(['titre' => 'Radio']);
        self::assertNotNull($ajoute);
        self::service(DocumentService::class)->supprimer($ajoute);
    }

    public function testLireUnDossierVideNEcritRienEnBase(): void
    {
        $this->ouvrir('/patient/mon-dossier-medical', $this->fabrique->patient());

        self::assertSelectorTextContains('main', 'Aucune consultation enregistrée');
        self::assertSame(0, self::compter(DossierMedical::class));
    }

    private function joindre(Form $formulaire): void
    {
        $fichier = sys_get_temp_dir().'/radio_mediconnect.pdf';
        file_put_contents($fichier, "%PDF-1.4\n%%EOF\n");
        $formulaire['document[fichier]'] = $fichier;
        $this->navigateur->submit($formulaire);
    }
}
