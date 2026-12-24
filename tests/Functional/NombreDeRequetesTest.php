<?php

namespace App\Tests\Functional;

use App\Entity\Medecin;
use App\Entity\Patient;
use App\Enum\StatutRendezVous;
use Doctrine\Bundle\DoctrineBundle\DataCollector\DoctrineDataCollector;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Nombre de requêtes SQL')]
final class NombreDeRequetesTest extends ParcoursTestCase
{
    private const array PAGES = [
        'administrateur' => ['/admin/medecins', '/admin/patients', '/admin/demandes'],
        'medecin' => [
            '/medecin/dashboard',
            '/medecin/patients',
            '/medecin/dossier/{patient}',
            '/medecin/disponibilites',
            '/medecin/ordonnances',
            '/medecin/ordonnance/new',
        ],
        'patient' => [
            '/patient/dashboard',
            '/patient/rdv?date={demain}',
            '/patient/mon-dossier-medical',
            '/patient/ordonnances',
            '/patient/search-medecin?nom=Medecin',
        ],
    ];

    #[TestDox('Une page ne fait pas plus de requêtes quand sa liste s’allonge')]
    public function testAucuneRequeteParLigne(): void
    {
        $this->ouvrir('/login');
        [$requetesListesCourtes, $taillesListesCourtes] = $this->visiter(lignes: 1);
        [$requetesListesLongues, $taillesListesLongues] = $this->visiter(lignes: 5);

        self::assertSame($requetesListesCourtes, $requetesListesLongues);
        foreach ($taillesListesCourtes as $page => $taille) {
            self::assertGreaterThan($taille, $taillesListesLongues[$page], "$page n'affiche rien de plus : la mesure ne prouve rien.");
        }
    }

    private function visiter(int $lignes): array
    {
        $comptes = [
            'administrateur' => $this->fabrique->administrateur(),
            'medecin' => $medecin = $this->fabrique->medecin(),
            'patient' => $patient = $this->fabrique->patient(),
        ];
        for ($jour = 1; $jour <= $lignes; ++$jour) {
            $this->ajouterUneLignePartout($medecin, $patient, $jour);
        }

        $requetes = $tailles = [];
        foreach (self::PAGES as $compte => $pages) {
            foreach ($pages as $page) {
                $this->navigateur->enableProfiler();
                $this->ouvrir(strtr($page, [
                    '{patient}' => (string) $patient->getId(),
                    '{demain}' => new \DateTimeImmutable('tomorrow')->format('Y-m-d'),
                ]), $comptes[$compte]);

                $base = ($this->navigateur->getProfile() ?: null)?->getCollector('db');
                self::assertInstanceOf(DoctrineDataCollector::class, $base);
                $requetes[$page] = $base->getQueryCount();
                $tailles[$page] = \strlen((string) $this->navigateur->getResponse()->getContent());
            }
        }

        return [$requetes, $tailles];
    }

    private function ajouterUneLignePartout(Medecin $medecin, Patient $patient, int $jour): void
    {
        $autrePatient = $this->fabrique->patient();
        $autreMedecin = $this->fabrique->medecin();
        $this->fabrique->medecin(verifie: false);
        $this->fabrique->creneau($autreMedecin);

        $this->fabrique->rendezVous($autrePatient, $medecin, "+$jour days 09:00");
        $this->fabrique->rendezVous($autrePatient, $medecin, "+$jour days 10:00", StatutRendezVous::Confirme);
        $this->fabrique->rendezVous($patient, $medecin, "-$jour days 10:00", StatutRendezVous::Termine);
        $this->fabrique->rendezVous($patient, $autreMedecin, "+$jour days 11:00", StatutRendezVous::Confirme);

        $this->fabrique->consultation($autrePatient, $medecin);
        $this->fabrique->consultation($patient, $autreMedecin);
        $this->fabrique->ordonnance($patient, $medecin);
    }
}
