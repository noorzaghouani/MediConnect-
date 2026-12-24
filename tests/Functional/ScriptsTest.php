<?php

namespace App\Tests\Functional;

use App\Entity\Ordonnance;
use App\Entity\User;
use App\Tests\Support\VraiNavigateur;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Scripts des pages, dans un vrai navigateur')]
final class ScriptsTest extends ParcoursTestCase
{
    private const string PIEGE = '<img src=x onerror=alert(1)>';

    private VraiNavigateur $chrome;

    protected function setUp(): void
    {
        $this->chrome = VraiNavigateur::trouver() ?? self::markTestSkipped('Ces tests ont besoin de Chrome.');
        parent::setUp();
    }

    #[TestDox('Inscription : les champs du médecin ne sont exigés et envoyés que pour un médecin')]
    public function testInscription(): void
    {
        $vu = $this->jouer('/register', <<<'JS'
            const diplome = document.getElementById('inscription_diplome');
            const etat = () => [diplome.checkVisibility(), diplome.required, !diplome.disabled];
            const choisir = (role) => {
                document.querySelector(`[name="inscription[role]"][value="${role}"]`).click();
                return etat();
            };
            const joindre = (octets) => {
                const fichiers = new DataTransfer();
                fichiers.items.add(new File([new Uint8Array(octets)], 'diplome.pdf'));
                diplome.files = fichiers.files;
                diplome.dispatchEvent(new Event('change', { bubbles: true }));
                return diplome.validationMessage;
            };
            return {
                medecin: choisir('medecin'),
                tropLourd: joindre(Number(diplome.dataset.tailleMax) + 1),
                correct: joindre(1000),
                patient: choisir('patient'),
            };
            JS);

        self::assertSame([
            'medecin' => [true, true, true],
            'tropLourd' => 'Le fichier est trop volumineux.',
            'correct' => '',
            'patient' => [false, false, false],
        ], $vu);
    }

    #[TestDox('Mot de passe : l’œil l’affiche, et une confirmation différente est signalée avant l’envoi')]
    public function testMotDePasse(): void
    {
        $vu = $this->jouer('/register', <<<'JS'
            const [premier, second] = ['first', 'second'].map((nom) => document.getElementById(`inscription_password_${nom}`));
            const oeil = premier.parentElement.querySelector('button');
            const cliquer = () => { oeil.click(); return [premier.type, oeil.ariaPressed]; };
            const saisir = (champ, texte) => {
                champ.value = texte;
                champ.dispatchEvent(new Event('input', { bubbles: true }));
                return second.validationMessage;
            };
            saisir(premier, 'Mot-de-passe-1');
            return {
                affiche: cliquer(),
                masque: cliquer(),
                different: saisir(second, 'Mot-de-passe-2'),
                identique: saisir(second, 'Mot-de-passe-1'),
                premierModifie: saisir(premier, 'Mot-de-passe-3'),
            };
            JS);

        self::assertSame([
            'affiche' => ['text', 'true'],
            'masque' => ['password', 'false'],
            'different' => 'Les mots de passe ne correspondent pas.',
            'identique' => '',
            'premierModifie' => 'Les mots de passe ne correspondent pas.',
        ], $vu);
    }

    #[TestDox('Patient : de la recherche d’un médecin à l’envoi de la réservation')]
    public function testRechercheEtReservation(): void
    {
        $medecin = $this->fabrique->medecin(self::PIEGE);
        $creneau = $this->fabrique->creneau($medecin);
        $this->navigateur->loginUser($this->fabrique->patient());

        $vu = $this->jouer('/patient/dashboard', <<<'JS'
            const fenetre = document.getElementById('disponibilites');
            const questions = [];
            window.confirm = (question) => questions.push(question) > 0;
            let envoi = null;
            document.addEventListener('submit', (evenement) => {
                evenement.preventDefault();
                envoi = new URL(evenement.submitter.formAction).pathname;
            });

            document.getElementById('nom').value = 'img';
            document.querySelector('[data-recherche-medecin] button').click();
            await patienter(100);
            document.querySelector('[data-resultats] button').click();
            await patienter(1000);
            fenetre.querySelector('[data-liste-creneaux] button').click();
            await patienter(100);

            return {
                resultats: document.querySelector('[data-titre-resultats]').innerText,
                medecin: document.querySelector('[data-resultats] h4').innerText,
                images: document.querySelectorAll('main img').length,
                fenetre: fenetre.querySelector('h2').innerText.trim(),
                horaire: fenetre.querySelector('.slot-time').innerText,
                questions,
                envoi,
                secondEnvoiPossible: !fenetre.querySelector('.slot-btn').disabled,
            };
            JS, [
            '/patient/search-medecin?nom=img&prenom=&specialite=' => 0,
            $this->adresseDesCreneaux($medecin) => 0,
        ]);

        self::assertSame([
            'resultats' => 'Résultats de recherche (1)',
            'medecin' => $medecin->getTitre(),
            'images' => 0,
            'fenetre' => 'Disponibilités - '.$medecin->getTitre(),
            'horaire' => '10:00 - 10:20',
            'questions' => ['Confirmer ce rendez-vous ?'],
            'envoi' => '/patient/book/'.$creneau->getId(),
            'secondEnvoiPossible' => false,
        ], $vu);
    }

    #[TestDox('Patient : une recherche sans résultat ou en échec est expliquée')]
    public function testRechercheSansResultat(): void
    {
        $vu = $this->jouer('/patient/dashboard', <<<'JS'
            const chercher = async (nom) => {
                document.getElementById('nom').value = nom;
                document.querySelector('[data-recherche-medecin] button').click();
                await patienter(100);
                return [document.querySelector('[data-resultats]').innerText, document.querySelector('[data-titre-resultats]').hidden];
            };
            return [await chercher('personne'), await chercher('panne')];
            JS, ['/patient/search-medecin?nom=personne&prenom=&specialite=' => 0], $this->fabrique->patient());

        self::assertSame([
            ['Aucun médecin trouvé pour cette recherche.', true],
            ["La liste n'a pas pu être chargée. Actualisez la page puis réessayez.", true],
        ], $vu);
    }

    #[TestDox('Patient : une réponse en retard ne remplace pas les créneaux du médecin choisi ensuite')]
    public function testReponseEnRetard(): void
    {
        [$lent, $rapide] = [$this->fabrique->medecin('Lent'), $this->fabrique->medecin('Rapide')];
        $this->fabrique->creneau($lent, 'tomorrow 08:00');
        $this->fabrique->creneau($rapide, 'tomorrow 15:00');
        $this->navigateur->loginUser($this->fabrique->patient());

        $vu = $this->jouer('/patient/dashboard', <<<'JS'
            const fenetre = document.getElementById('disponibilites');
            const ouvrir = async (nom) => {
                [...document.querySelectorAll('[data-resultats] .doctor-card')].find((carte) => carte.innerText.includes(nom))
                    .querySelector('button').click();
                await patienter(1000);
            };
            document.querySelector('[data-recherche-medecin] button').click();
            await patienter(100);
            await ouvrir('Lent');
            fenetre.querySelector('[data-bs-dismiss]').click();
            await patienter(1000);
            await ouvrir('Rapide');
            await patienter(3000);
            return [...fenetre.querySelectorAll('.slot-time')].map((horaire) => horaire.innerText);
            JS, [
            '/patient/search-medecin?nom=&prenom=&specialite=' => 0,
            $this->adresseDesCreneaux($lent) => 4000,
            $this->adresseDesCreneaux($rapide) => 0,
        ]);

        self::assertSame(['15:00 - 15:20'], $vu);
    }

    #[TestDox('Ordonnance : ajout, retrait et numérotation des médicaments')]
    public function testLignesDUneOrdonnance(): void
    {
        $medecin = $this->fabrique->medecin();
        $ordonnance = $this->fabrique->ordonnance($this->fabrique->patient(), $medecin);
        $scenario = <<<'JS'
            const ajouter = document.querySelector('[data-ajouter-ligne]');
            const lignes = () => [...document.querySelectorAll('[data-ligne]')];
            const etat = () => lignes().map((ligne) => [
                ligne.querySelector('legend').innerText,
                ligne.querySelector('input').name.match(/\d+/)[0],
                ligne.querySelector('[data-retirer-ligne]').disabled,
            ]);
            const debut = etat();
            ajouter.click();
            const saisieEnCours = lignes()[1].contains(document.activeElement);
            ajouter.click();
            lignes()[1].querySelector('[data-retirer-ligne]').click();
            const retrait = etat();
            while (!ajouter.disabled && lignes().length < 100) {
                ajouter.click();
            }
            return { debut, saisieEnCours, retrait, maximum: lignes().length };
            JS;
        $attendu = [
            'debut' => [['Médicament 1', '0', true]],
            'saisieEnCours' => true,
            'retrait' => [['Médicament 1', '0', false], ['Médicament 2', '2', false]],
            'maximum' => Ordonnance::LIGNES_MAX,
        ];

        self::assertSame($attendu, $this->jouer('/medecin/ordonnance/new', $scenario, compte: $medecin));
        self::assertSame($attendu, $this->jouer("/medecin/ordonnance/{$ordonnance->getId()}/edit", $scenario));
    }

    #[TestDox('Ordonnance : seule l’ordonnance demandée est imprimée')]
    public function testImpression(): void
    {
        $patient = $this->fabrique->patient();
        $medecin = $this->fabrique->medecin();
        $this->fabrique->ordonnance($patient, $medecin, 'Doliprane');
        $this->fabrique->ordonnance($patient, $medecin, 'Aspirine');

        $vu = $this->jouer('/patient/ordonnances', <<<'JS'
            const copies = () => [...document.querySelectorAll('.a-imprimer')].map((copie) => copie.textContent);
            let imprimees = [];
            window.print = () => { imprimees = copies(); };
            [...document.querySelectorAll('[data-imprimer]')]
                .find((bouton) => document.getElementById(bouton.dataset.imprimer).textContent.includes('Doliprane')).click();
            dispatchEvent(new Event('afterprint'));
            return {
                nombre: imprimees.length,
                doliprane: imprimees[0].includes('Doliprane'),
                aspirine: imprimees[0].includes('Aspirine'),
                resteApres: copies().length,
            };
            JS, compte: $patient);

        self::assertSame(['nombre' => 1, 'doliprane' => true, 'aspirine' => false, 'resteApres' => 0], $vu);
    }

    #[TestDox('Administration : la fiche est celle du compte choisi, et rien n’est envoyé sans confirmation')]
    public function testFicheEtConfirmation(): void
    {
        $patient = $this->fabrique->patient(self::PIEGE);
        $this->fabrique->patient('Autre');

        $vu = $this->jouer('/admin/patients', <<<'JS'
            const envois = [];
            document.addEventListener('submit', (evenement) => {
                envois.push(!evenement.defaultPrevented);
                evenement.preventDefault();
            });
            const ligne = [...document.querySelectorAll('tbody tr')].find((rangee) => /<img/i.test(rangee.textContent));
            ligne.querySelector('[data-bs-target="#fiche"]').click();
            const desactiver = ligne.querySelector('[type="submit"]');
            const repondre = async (reponse) => {
                window.confirm = () => reponse;
                desactiver.click();
                await patienter(10);
                return desactiver.disabled;
            };
            return {
                fiche: [...document.querySelectorAll('#fiche dd')].map((champ) => champ.textContent),
                images: document.querySelectorAll('main img').length,
                bloqueApresRefus: await repondre(false),
                bloqueApresAccord: await repondre(true),
                envois,
            };
            JS, compte: $this->fabrique->administrateur());

        self::assertSame([
            'fiche' => [$patient->getNomComplet(), $patient->getEmail(), $patient->getTelephone()],
            'images' => 0,
            'bloqueApresRefus' => false,
            'bloqueApresAccord' => true,
            'envois' => [false, true],
        ], $vu);
    }

    #[TestDox('Administration : les graphiques montrent les chiffres de la base')]
    public function testStatistiques(): void
    {
        $cardiologie = $this->fabrique->specialite('Cardiologie');
        $medecin = $this->fabrique->medecin(specialite: $cardiologie);
        $this->fabrique->medecin(specialite: $cardiologie);
        $this->fabrique->consultation($this->fabrique->patient(), $medecin);

        $vu = $this->jouer('/admin/dashboard', <<<'JS'
            return [...document.querySelectorAll('canvas')].map((canvas) => {
                const { type, data } = Chart.getChart(canvas).config;
                return [type, data.labels.at(-1), data.datasets[0].data.at(-1), data.labels.length];
            });
            JS, compte: $this->fabrique->administrateur());

        self::assertSame([['line', date('d/m'), 1, 7], ['doughnut', 'Cardiologie', 2, 1]], $vu);
    }

    private function jouer(string $adresse, string $scenario, array $demandes = [], ?User $compte = null): mixed
    {
        $this->ouvrir($adresse, $compte);
        $page = (string) $this->navigateur->getResponse()->getContent();

        $reponses = [];
        foreach ($demandes as $demande => $delai) {
            $this->ouvrir($demande);
            $reponses[$demande] = ['contenu' => (string) $this->navigateur->getResponse()->getContent(), 'delai' => $delai];
        }

        return $this->chrome->jouer($page, $scenario, $reponses);
    }

    private function adresseDesCreneaux(User $medecin): string
    {
        return "/api/medecin/{$medecin->getId()}/disponibilites";
    }
}
