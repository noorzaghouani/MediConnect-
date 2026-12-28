<?php

namespace App\Tests\Functional;

use App\Entity\LigneOrdonnance;
use App\Entity\Medecin;
use App\Entity\Ordonnance;
use App\Entity\Patient;
use App\Enum\StatutRendezVous;
use App\Repository\Page;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Ordonnances')]
final class OrdonnanceTest extends ParcoursTestCase
{
    private Medecin $medecin;
    private Patient $patient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->medecin = $this->fabrique->medecin();
        $this->patient = $this->fabrique->patient('Trabelsi');
        $this->fabrique->consultation($this->patient, $this->medecin);
    }

    public function testLeMedecinPrescritEtLePatientLit(): void
    {
        $this->prescrire($this->patient, [self::ligne('Paracétamol 500mg'), self::ligne('<img src=x onerror=alert(1)>')]);
        $this->assertMessage('Ordonnance créée avec succès.');
        self::assertSelectorTextContains('.apercu', 'Paracétamol 500mg, <img');

        $this->ouvrir('/patient/ordonnances', $this->patient);
        self::assertSelectorTextContains('.ordonnance-lignes', 'Paracétamol 500mg');
        self::assertSelectorTextContains('.ordonnance-lignes', 'Durée : 7 jours');
        self::assertSelectorTextContains('.feuille', 'TRABELSI Prenom');
        self::assertSelectorNotExists('.ordonnance-lignes img', 'Le texte saisi ne doit jamais devenir du code.');
    }

    #[TestDox('Un médecin ne prescrit qu’à un patient qu’il a déjà consulté')]
    public function testPatientJamaisConsulte(): void
    {
        $etranger = $this->fabrique->patient('Etranger');
        $this->fabrique->rendezVous($etranger, $this->medecin, statut: StatutRendezVous::Confirme);

        $this->prescrire($etranger, [self::ligne('Paracétamol 500mg')]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextNotContains('select[name="ordonnance[patient]"]', 'ETRANGER');
        self::assertSame(0, self::compter(Ordonnance::class));
    }

    public static function prescriptionsRefusees(): iterable
    {
        yield 'médicament vide' => [[self::ligne('')], 'Le médicament est obligatoire.'];
        yield 'durée négative' => [[self::ligne('Paracétamol', '-1')], 'La durée doit être entre 1 et 365 jours.'];
        yield '31 médicaments' => [array_fill(0, 31, self::ligne('Paracétamol')), 'Une ordonnance ne peut pas dépasser 30 médicaments.'];
    }

    #[DataProvider('prescriptionsRefusees')]
    public function testPrescriptionRefusee(array $lignes, string $message): void
    {
        $this->prescrire($this->patient, $lignes);

        $this->assertSaisieRefusee($message);
        self::assertSelectorCount(1, 'main .panel .invalid-feedback', 'Aucune autre erreur ne doit masquer celle-ci.');
        self::assertSelectorCount(\count($lignes), '[data-lignes] input[name$="[medicament]"]', 'La saisie ne doit pas être perdue.');
        self::assertSame(0, self::compter(Ordonnance::class));
    }

    public function testUneLigneSansNumeroEstIgnoreeSansErreur(): void
    {
        $this->prescrire($this->patient, ['0' => self::ligne(''), 'abc' => self::ligne('Paracétamol 500mg')]);

        $this->assertSaisieRefusee('Le médicament est obligatoire.');
        self::assertSelectorCount(1, '[data-lignes] input[name$="[medicament]"]');
    }

    public function testModifierNeChangeQueLesMedicaments(): void
    {
        $ordonnance = $this->fabrique->ordonnance($this->patient, $this->medecin);
        $etranger = $this->fabrique->patient();
        $adresse = "/medecin/ordonnance/{$ordonnance->getId()}";

        $this->ouvrir("$adresse/edit", $this->medecin);
        $this->envoyer('Enregistrer les Modifications', ['ordonnance' => ['lignes' => [self::ligne('Ibuprofène')]]]);
        $this->assertMessage('Ordonnance modifiée avec succès.');
        self::assertSelectorTextContains('.ordonnance-lignes', 'Ibuprofène');

        $this->ouvrir("$adresse/edit");
        $this->envoyer('Enregistrer les Modifications', ['ordonnance' => ['patient' => $etranger->getId()]]);
        self::assertResponseStatusCodeSame(422);

        $ordonnance = self::relire($ordonnance);
        self::assertSame($this->patient->getId(), $ordonnance->getPatient()?->getId());
        self::assertSame(['Ibuprofène'], $ordonnance->getLignes()->map(static fn (LigneOrdonnance $l): ?string => $l->getMedicament())->toArray());
    }

    public function testUneAncienneOrdonnanceEnTexteLibreResteLisiblePuisSeConvertit(): void
    {
        $ordonnance = new Ordonnance($this->medecin)->setPatient($this->patient);
        new \ReflectionProperty(Ordonnance::class, 'ancienTexte')->setValue($ordonnance, 'Repos <b>complet</b>');
        self::entityManager()->persist($ordonnance);
        self::entityManager()->flush();
        $adresse = "/medecin/ordonnance/{$ordonnance->getId()}";

        $this->ouvrir($adresse, $this->medecin);
        self::assertSelectorTextContains('.ordonnance-texte', 'Repos <b>complet</b>');

        $this->ouvrir("$adresse/edit");
        $this->envoyer('Enregistrer les Modifications', []);
        $this->assertSaisieRefusee('Ajoutez au moins un médicament.');
        $this->envoyer('Enregistrer les Modifications', ['ordonnance' => ['lignes' => [self::ligne('Vitamine C')]]]);
        $this->assertMessage('Ordonnance modifiée avec succès.');
        self::assertSelectorNotExists('.ordonnance-texte');
    }

    public function testLaListeSeParcourtPageParPageEtSeFiltreParPatient(): void
    {
        for ($numero = 1; $numero <= Page::TAILLE; ++$numero) {
            $this->fabrique->ordonnance($this->patient, $this->medecin, "Médicament $numero");
        }
        $this->fabrique->ordonnance($this->fabrique->patient('Haddad'), $this->medecin);

        $this->ouvrir('/medecin/ordonnances', $this->medecin);
        self::assertSelectorCount(Page::TAILLE, 'tbody tr');
        self::assertSelectorTextContains('tbody tr', 'HADDAD', 'La plus récente vient en premier.');
        $this->navigateur->clickLink('Suivant »');
        self::assertSelectorCount(1, 'tbody tr');
        self::assertSelectorTextContains('.apercu', 'Médicament 1');

        foreach (['Prenom Haddad' => 1, 'trabelsi' => Page::TAILLE] as $patient => $attendues) {
            $this->navigateur->submit($this->navigateur->getCrawler()->filter('form[role="search"]')->form(['q' => $patient]));
            self::assertSelectorCount($attendues, 'tbody tr', $patient);
        }
        $this->ouvrir('/medecin/ordonnances?q=inconnu');
        self::assertSelectorTextContains('.empty-state', 'Aucun résultat pour cette recherche.');
    }

    public function testUnConfrereNeVoitNiNeToucheLOrdonnance(): void
    {
        $ordonnance = $this->fabrique->ordonnance($this->patient, $this->medecin);
        $confrere = $this->fabrique->medecin();
        $sienne = $this->fabrique->ordonnance($this->patient, $confrere);
        $adresse = "/medecin/ordonnance/{$ordonnance->getId()}";

        $this->ouvrir('/medecin/ordonnances', $confrere);
        self::assertSelectorCount(1, 'tbody tr');
        $this->detourner("/medecin/ordonnance/{$sienne->getId()}/delete", "$adresse/delete");
        self::assertResponseStatusCodeSame(403);
        foreach ([$adresse, "$adresse/edit"] as $page) {
            $this->navigateur->request('GET', $page);
            self::assertResponseStatusCodeSame(403, $page);
        }

        $this->ouvrir('/medecin/ordonnances', $this->medecin);
        $this->cliquer("$adresse/delete");
        $this->assertMessage('Ordonnance supprimée avec succès.');
        self::assertSame([$sienne->getId()], array_map(
            static fn (Ordonnance $restante): ?int => $restante->getId(),
            self::entityManager()->getRepository(Ordonnance::class)->findAll(),
        ));
        self::assertSame(1, self::compter(LigneOrdonnance::class));
    }

    private function prescrire(Patient $patient, array $lignes): void
    {
        $this->ouvrir('/medecin/ordonnance/new', $this->medecin);
        $this->envoyer("Créer l'Ordonnance", ['ordonnance' => ['patient' => $patient->getId(), 'lignes' => $lignes]]);
    }

    private static function ligne(string $medicament, string $duree = '7'): array
    {
        return [
            'medicament' => $medicament,
            'posologie' => '1 comprimé',
            'frequence' => '3 fois par jour',
            'dureeJours' => $duree,
        ];
    }
}
