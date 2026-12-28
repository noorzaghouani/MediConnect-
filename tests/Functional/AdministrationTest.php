<?php

namespace App\Tests\Functional;

use App\Entity\Administrateur;
use App\Entity\Consultation;
use App\Entity\Medecin;
use App\Enum\StatutRendezVous;
use App\Service\DiplomeStorage;
use App\Tests\Support\Fabrique;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Administration')]
final class AdministrationTest extends ParcoursTestCase
{
    private Administrateur $administrateur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->administrateur = $this->fabrique->administrateur();
    }

    public function testLeTableauDeBordAfficheLesChiffres(): void
    {
        $this->fabrique->consultation($this->fabrique->patient(), $this->fabrique->medecin());
        $this->fabrique->medecin(verifie: false);

        $this->ouvrir('/admin/dashboard', $this->administrateur);

        self::assertSame(['1', '2', '1', '1'], $this->navigateur->getCrawler()->filter('.stat-value')->extract(['_text']));
        self::assertSelectorExists('canvas[data-graphique="consultations"][data-valeurs*=":1}"]');
    }

    public function testValiderUnMedecinLuiOuvreSonEspace(): void
    {
        $medecin = $this->fabrique->medecin(verifie: false);
        $cardiologie = $this->fabrique->specialite('Cardiologie');

        $this->ouvrir('/admin/demandes', $this->administrateur);
        $this->envoyer('Approuver', ['specialite' => $cardiologie->getId()]);
        $this->assertMessage('Médecin validé avec succès.');

        $medecin = self::relire($medecin);
        self::assertTrue($medecin->isEstVerifie());
        self::assertSame('Cardiologie', $medecin->getLibelleSpecialite());
        $this->ouvrir('/medecin/dashboard', $medecin);
    }

    public function testUnMedecinSansSpecialiteNEstPasValide(): void
    {
        $medecin = $this->fabrique->medecin(verifie: false)->setSpecialite(null);
        self::entityManager()->flush();

        $this->ouvrir('/admin/demandes', $this->administrateur);
        $this->cliquer("/admin/medecin/{$medecin->getId()}/valider");

        $this->assertMessage('Choisissez la spécialité du médecin avant de le valider.', 'danger');
        self::assertFalse(self::relire($medecin)->isEstVerifie());
    }

    #[TestDox('Le diplôme se télécharge, puis disparaît avec la demande refusée')]
    public function testDiplome(): void
    {
        $diplomes = self::service(DiplomeStorage::class);
        $nom = $diplomes->enregistrer(Fabrique::diplome());
        $medecin = $this->fabrique->medecin(verifie: false)->setDiplome($nom);
        self::entityManager()->flush();

        $this->ouvrir("/admin/medecin/{$medecin->getId()}/diplome", $this->administrateur);
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringStartsWith('attachment', (string) $this->navigateur->getResponse()->headers->get('Content-Disposition'));

        $this->ouvrir('/admin/demandes');
        $this->cliquer("/admin/medecin/{$medecin->getId()}/refuser");
        $this->assertMessage('Demande médecin refusée et supprimée.', 'warning');
        self::assertSame(0, self::compter(Medecin::class));
        self::assertNull($diplomes->trouver($nom));
    }

    public function testUnDiplomeAbsentDonneUnePageIntrouvable(): void
    {
        $medecin = $this->fabrique->medecin(verifie: false)->setDiplome('disparu.pdf');
        self::entityManager()->flush();

        $this->navigateur->loginUser($this->administrateur);
        $this->navigateur->request('GET', "/admin/medecin/{$medecin->getId()}/diplome");

        self::assertResponseStatusCodeSame(404);
    }

    public function testDesactiverUnMedecinGardeLesDossiersDeSesPatients(): void
    {
        $medecin = $this->fabrique->medecin('Benali');
        $patient = $this->fabrique->patient();
        $this->fabrique->consultation($patient, $medecin);
        $this->fabrique->rendezVous($patient, $medecin, statut: StatutRendezVous::Confirme);

        $this->ouvrir('/admin/medecins', $this->administrateur);
        $this->cliquer("/admin/compte/{$medecin->getId()}/desactiver");
        $this->assertMessage('Le compte de Prenom Benali est désactivé. Rendez-vous à venir annulés : 1.');
        self::assertSame(1, self::compter(Consultation::class));

        $this->cliquer("/admin/compte/{$medecin->getId()}/reactiver");
        $this->assertMessage('Le compte de Prenom Benali est réactivé.');
        $this->ouvrir('/patient/mon-dossier-medical', $patient);
        self::assertSelectorTextContains('.consultation-card', 'Dr. Prenom Benali');
    }

    public function testLeDernierAdministrateurNePeutPasEtreDesactive(): void
    {
        $patient = $this->fabrique->patient();

        $this->ouvrir('/admin/patients', $this->administrateur);
        $this->detourner("/admin/compte/{$patient->getId()}/desactiver", "/admin/compte/{$this->administrateur->getId()}/desactiver");

        $this->assertMessage('Le dernier administrateur actif ne peut pas être désactivé.', 'danger');
        self::assertTrue(self::relire($this->administrateur)->isActif());
    }

    public function testLaRechercheEtLesPagesFonctionnentEnsemble(): void
    {
        for ($i = 0; $i < 16; ++$i) {
            $this->fabrique->patient('Trabelsi');
        }
        $this->fabrique->patient('Autre <b>nom</b>');

        $this->ouvrir('/admin/patients?q=trab', $this->administrateur);
        self::assertSelectorCount(15, 'tbody tr');
        $this->navigateur->clickLink('Suivant »');
        self::assertSelectorCount(1, 'tbody tr');
        self::assertInputValueSame('q', 'trab');

        $this->ouvrir('/admin/patients?q=autre');
        self::assertSelectorTextContains('tbody strong', 'Prenom Autre <b>nom</b>');
        self::assertSelectorExists('button[data-champs*="Autre <b>nom"]');
    }
}
