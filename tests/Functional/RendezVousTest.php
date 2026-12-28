<?php

namespace App\Tests\Functional;

use App\Entity\RendezVous;
use App\Enum\StatutRendezVous;
use App\Service\ReservationService;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Rendez-vous, de la recherche à la consultation')]
final class RendezVousTest extends ParcoursTestCase
{
    #[TestDox('Parcours complet : réserver, confirmer, consulter, puis lire le dossier')]
    public function testParcoursComplet(): void
    {
        $medecin = $this->fabrique->medecin('Benali');
        $patient = $this->fabrique->patient('Trabelsi');
        $creneau = $this->fabrique->creneau($medecin, 'tomorrow 10:00');

        $this->ouvrir('/patient/rdv?date='.new \DateTimeImmutable('tomorrow')->format('Y-m-d'), $patient);
        self::assertSelectorTextContains('.rdv-card', 'Dr. Prenom Benali');
        $this->cliquer("/patient/book/{$creneau->getId()}");
        $this->assertMessage('Votre demande de rendez-vous a été envoyée. En attente de confirmation.');
        self::assertSelectorTextContains('.appointment-card', 'En attente');
        $rendezVous = $this->dernierRendezVous();

        $this->ouvrir('/medecin/dashboard', $medecin);
        self::assertSelectorTextContains('.appointment-item', 'Prenom Trabelsi');
        self::assertSelectorNotExists("a[href^='/medecin/dossier/']");
        $this->cliquer("/medecin/confirm/{$rendezVous->getId()}");
        $this->assertMessage('Rendez-vous confirmé avec succès.');
        self::assertSelectorExists("a[href^='/medecin/dossier/{$patient->getId()}']");
        self::assertSelectorNotExists("a[href^='/medecin/consultation/']", 'La consultation attend l’heure du rendez-vous.');

        $this->navigateur->request('GET', "/medecin/consultation/new/{$rendezVous->getId()}");
        $this->assertMessage('à partir de son heure', 'danger');
        self::entityManager()->getConnection()->update(
            'rendez_vous',
            ['date_heure' => new \DateTimeImmutable('-5 minutes')->format('Y-m-d H:i:s')],
            ['id' => $rendezVous->getId()],
        );
        $this->ouvrir('/medecin/patients');
        $this->navigateur->clickLink('Consulter');
        self::assertResponseIsSuccessful();
        $this->navigateur->submitForm('Enregistrer la Consultation', [
            'consultation[motif]' => 'Fièvre depuis 3 jours',
            'consultation[symptomes]' => 'Toux sèche',
            'consultation[allergies]' => 'Pénicilline',
            'consultation[tension]' => '120/80',
            'consultation[temperature]' => '38.5',
            'consultation[frequenceCardiaque]' => '72',
            'consultation[observations]' => 'Repos trois jours',
            'consultation[diagnostic]' => 'Grippe <script>alert(1)</script>',
        ]);
        $this->assertMessage('La consultation a été enregistrée avec succès.');
        self::assertSelectorTextContains('tbody', 'TRABELSI Prenom', 'Le patient reste dans la liste après sa consultation.');
        self::assertSelectorNotExists("a[href^='/medecin/consultation/']");

        $this->ouvrir('/patient/mon-dossier-medical', $patient);
        foreach (['Toux sèche', 'Pénicilline', 'Tension : 120/80 mmHg', 'Température : 38.5 °C', 'FC : 72 bpm', 'Repos trois jours'] as $attendu) {
            self::assertSelectorTextContains('.consultation-card', $attendu);
        }
        self::assertSelectorTextContains('.consultation-card', 'Grippe <script>alert(1)</script>');
        self::assertSelectorNotExists('.consultation-card script');
    }

    public function testLaRechercheParNomMeneAuxCreneauxDuMedecin(): void
    {
        $medecin = $this->fabrique->medecin('Benali');
        $creneau = $this->fabrique->creneau($medecin, 'tomorrow 10:00');

        $this->ouvrir('/patient/search-medecin?nom=bena', $this->fabrique->patient());
        $trouves = $this->json();
        self::assertSame(['titre', 'specialite', 'telephone', 'creneaux'], array_keys($trouves[0]), 'Ni email ni identifiant.');

        $this->ouvrir($trouves[0]['creneaux']);
        $creneaux = $this->json();
        self::assertSame('10:00 - 10:20', $creneaux[0]['display_time']);
        self::assertSame("/patient/book/{$creneau->getId()}", $creneaux[0]['reservation']);

        $medecin = self::relire($medecin)->setEstVerifie(false);
        self::entityManager()->flush();
        $this->navigateur->request('GET', "/api/medecin/{$medecin->getId()}/disponibilites");
        self::assertResponseStatusCodeSame(403);
    }

    public function testUneDateInvalideAfficheUneExplication(): void
    {
        $this->navigateur->loginUser($this->fabrique->patient());
        $this->navigateur->request('GET', '/patient/rdv?date=pas-une-date');

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.invalid-feedback');
        self::assertSelectorNotExists('.rdv-card');
    }

    public function testUnCreneauPrisEntreTempsEstRefuseAvecUnMessage(): void
    {
        $creneau = $this->fabrique->creneau($this->fabrique->medecin(), 'tomorrow 10:00');
        $this->ouvrir('/patient/rdv?date='.$creneau->getDateDebut()->format('Y-m-d'), $this->fabrique->patient());

        $creneau = self::relire($creneau);
        self::service(ReservationService::class)->reserver($this->fabrique->patient('Rapide'), $creneau);
        $this->cliquer("/patient/book/{$creneau->getId()}");

        $this->assertMessage("Ce créneau n'est plus disponible.", 'danger');
        self::assertSame(1, self::compter(RendezVous::class));
    }

    public function testLePatientAnnuleSonRendezVousEtSeVoitReproposerLeMedecin(): void
    {
        $patient = $this->fabrique->patient();
        $rendezVous = $this->fabrique->rendezVous($patient, $this->fabrique->medecin('Benali'));

        $this->ouvrir('/patient/dashboard', $patient);
        $this->cliquer("/patient/cancel/{$rendezVous->getId()}");

        $this->assertMessage('Rendez-vous annulé avec succès.');
        self::assertSelectorTextContains(':not(template) > .doctor-card', 'Dr. Prenom Benali');
        self::assertSame(StatutRendezVous::Annule, self::relire($rendezVous)->getStatut());
    }

    public function testLeMedecinRefuseUneDemande(): void
    {
        $medecin = $this->fabrique->medecin();
        $rendezVous = $this->fabrique->rendezVous($this->fabrique->patient(), $medecin);

        $this->ouvrir('/medecin/dashboard', $medecin);
        $this->cliquer("/medecin/reject/{$rendezVous->getId()}");

        $this->assertMessage('Rendez-vous refusé.');
        self::assertSelectorNotExists('.appointment-item');
    }

    public function testPersonneNAgitSurLeRendezVousDUnAutre(): void
    {
        $medecin = $this->fabrique->medecin();
        $patient = $this->fabrique->patient();
        $rendezVous = $this->fabrique->rendezVous($patient, $medecin, 'tomorrow 10:00');
        $etranger = $this->fabrique->medecin('Etranger');
        $sien = $this->fabrique->rendezVous($this->fabrique->patient(), $etranger, 'tomorrow 10:00');
        $curieux = $this->fabrique->patient('Curieux');
        $leSien = $this->fabrique->rendezVous($curieux, $medecin, 'tomorrow 11:00');

        foreach ([
            [$etranger, '/medecin/dashboard', '/medecin/confirm/'.$sien->getId(), '/medecin/confirm/'.$rendezVous->getId()],
            [$etranger, '/medecin/dashboard', '/medecin/reject/'.$sien->getId(), '/medecin/reject/'.$rendezVous->getId()],
            [$curieux, '/patient/dashboard', '/patient/cancel/'.$leSien->getId(), '/patient/cancel/'.$rendezVous->getId()],
        ] as [$compte, $page, $propre, $vise]) {
            $this->ouvrir($page, $compte);
            $this->detourner($propre, $vise);
            self::assertResponseStatusCodeSame(403, $vise);
        }
        $this->navigateur->loginUser($etranger);
        $this->navigateur->request('GET', '/medecin/consultation/new/'.$rendezVous->getId());
        self::assertResponseStatusCodeSame(403);
        self::assertSame(StatutRendezVous::EnAttente, self::relire($rendezVous)->getStatut());
    }

    public function testUneConsultationRefuseeGardeLaSaisieEtExpliqueLErreur(): void
    {
        $medecin = $this->fabrique->medecin();
        $rendezVous = $this->fabrique->rendezVous($this->fabrique->patient(), $medecin, '-5 minutes', StatutRendezVous::Confirme);

        $this->ouvrir('/medecin/consultation/new/'.$rendezVous->getId(), $medecin);
        $this->navigateur->submitForm('Enregistrer la Consultation', [
            'consultation[motif]' => 'Long motif saisi',
            'consultation[tension]' => 'haute',
            'consultation[temperature]' => '55',
        ]);

        $this->assertSaisieRefusee('La température doit être entre 30 et 45 °C.');
        $this->assertSaisieRefusee("La tension s'écrit systolique/diastolique");
        $this->assertSaisieRefusee('Le diagnostic est obligatoire.');
        self::assertSelectorTextContains('textarea[name="consultation[motif]"]', 'Long motif saisi');
        self::assertSame(StatutRendezVous::Confirme, self::relire($rendezVous)->getStatut());
    }

    public function testUnRendezVousNonConfirmeNeSeConsultePas(): void
    {
        $medecin = $this->fabrique->medecin();
        $patient = $this->fabrique->patient();
        $refuses = [
            $this->fabrique->rendezVous($patient, $medecin, 'yesterday 10:00', StatutRendezVous::EnAttente),
            $this->fabrique->rendezVous($patient, $medecin, 'yesterday 11:00', StatutRendezVous::Annule),
            $this->fabrique->rendezVous($patient, $medecin, 'yesterday 12:00', StatutRendezVous::Termine),
        ];
        $this->navigateur->loginUser($medecin);

        foreach ($refuses as $rendezVous) {
            $this->navigateur->request('GET', '/medecin/consultation/new/'.$rendezVous->getId());
            $this->assertMessage('Une consultation ne peut être saisie que pour un rendez-vous confirmé', 'danger');
        }
    }

    public function testLeMedecinOuvreEtSupprimeSesCreneaux(): void
    {
        $etranger = $this->fabrique->creneau($this->fabrique->medecin());

        $this->ouvrir('/medecin/disponibilites', $this->fabrique->medecin());
        $this->navigateur->submitForm('Créer les créneaux', [
            'plage_horaire[date]' => new \DateTimeImmutable('tomorrow')->format('Y-m-d'),
            'plage_horaire[heureDebut]' => '09:00',
            'plage_horaire[heureFin]' => '10:00',
        ]);
        $this->assertMessage('3 créneau(x) créé(s) avec succès');

        [$premier, $deuxieme] = $this->navigateur->getCrawler()->filter('tbody form')->extract(['action']);
        $this->cliquer($premier);
        $this->assertMessage('Disponibilité supprimée avec succès');
        self::assertSelectorCount(2, 'tbody tr');

        $this->detourner($deuxieme, "/medecin/disponibilites/{$etranger->getId()}/delete");
        self::assertResponseStatusCodeSame(403);
    }

    public function testUnePlageHorairePasseeEstRefusee(): void
    {
        $this->ouvrir('/medecin/disponibilites', $this->fabrique->medecin());
        $this->navigateur->submitForm('Créer les créneaux', [
            'plage_horaire[date]' => '2020-01-01',
            'plage_horaire[heureDebut]' => '09:00',
            'plage_horaire[heureFin]' => '10:00',
        ]);

        $this->assertSaisieRefusee('Vous ne pouvez pas créer de disponibilités dans le passé.');
    }

    private function dernierRendezVous(): RendezVous
    {
        $rendezVous = self::entityManager()->getRepository(RendezVous::class)->findOneBy([], ['id' => 'DESC']);
        self::assertNotNull($rendezVous);

        return $rendezVous;
    }

    private function json(): array
    {
        return json_decode((string) $this->navigateur->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);
    }
}
