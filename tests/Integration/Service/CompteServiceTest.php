<?php

namespace App\Tests\Integration\Service;

use App\Entity\Consultation;
use App\Entity\Medecin;
use App\Enum\StatutRendezVous;
use App\Exception\RegleMetierException;
use App\Repository\UserRepository;
use App\Service\CompteService;
use App\Service\DiplomeStorage;
use App\Service\InscriptionService;
use App\Tests\Integration\IntegrationTestCase;
use App\Tests\Support\Fabrique;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\Events;
use PHPUnit\Framework\Attributes\TestDox;
use Symfony\Component\Validator\Exception\ValidationFailedException;

#[TestDox('Vie d’un compte')]
final class CompteServiceTest extends IntegrationTestCase
{
    public function testDesactiverUnMedecinConserveLesDossiersEtAnnuleSesRendezVousAVenir(): void
    {
        $medecin = $this->fabrique->medecin();
        $patient = $this->fabrique->patient();
        $this->fabrique->consultation($patient, $medecin);
        $aVenir = $this->fabrique->rendezVous($patient, $medecin, 'tomorrow 10:00', StatutRendezVous::Confirme);
        $passe = $this->fabrique->rendezVous($patient, $medecin, 'yesterday 10:00', StatutRendezVous::Confirme);
        $ailleurs = $this->fabrique->rendezVous($patient, $this->fabrique->medecin(), 'tomorrow 10:00');

        self::assertSame(1, self::service(CompteService::class)->desactiver($medecin));

        self::assertSame(StatutRendezVous::Annule, self::relire($aVenir)->getStatut());
        self::assertSame(StatutRendezVous::Confirme, self::relire($passe)->getStatut());
        self::assertSame(StatutRendezVous::EnAttente, self::relire($ailleurs)->getStatut());
        self::assertSame(1, self::compter(Consultation::class));
        self::assertFalse(self::relire($medecin)->isActif());

        self::service(CompteService::class)->reactiver(self::relire($medecin));
        self::assertTrue(self::relire($medecin)->isActif());
    }

    public function testIlResteToujoursUnAdministrateurActif(): void
    {
        $dernier = $this->fabrique->administrateur();
        $autre = $this->fabrique->administrateur();
        $comptes = self::service(CompteService::class);

        $comptes->desactiver($autre);
        self::assertFalse($autre->isActif());

        $this->expectException(RegleMetierException::class);
        $comptes->desactiver($dernier);
    }

    public function testSeuleUneDemandeEnAttenteSeSupprime(): void
    {
        $comptes = self::service(CompteService::class);
        $comptes->refuser($this->fabrique->medecin(verifie: false));
        self::assertSame(0, self::compter(Medecin::class));

        $this->expectException(RegleMetierException::class);
        $comptes->refuser($this->fabrique->medecin());
    }

    #[TestDox('Deux inscriptions au même instant avec la même adresse : une seule est gardée et le diplôme de l’autre est effacé')]
    public function testInscriptionsSimultanees(): void
    {
        $premiere = $this->fabrique->patient();
        $seconde = (clone $this->fabrique->medecin())->setEmail('meme@example.test');
        $this->pendantLEnregistrement(static fn (Connection $connexion) => $connexion->update(
            'users',
            ['email' => 'meme@example.test'],
            ['id' => $premiere->getId()],
        ), Events::prePersist);

        self::assertTrue(self::service(InscriptionService::class)->demander($seconde, 'Mot-de-passe-1', Fabrique::diplome()));

        self::assertSame(1, self::service(UserRepository::class)->count(['email' => 'meme@example.test']));
        self::assertNotNull($seconde->getDiplome());
        self::assertNull(self::service(DiplomeStorage::class)->trouver($seconde->getDiplome()));
    }

    public function testLesReglesDInscriptionValentAussiHorsDuSite(): void
    {
        $prise = (string) $this->fabrique->patient()->getEmail();
        $compte = clone $this->fabrique->patient();
        $inscriptions = self::service(InscriptionService::class);

        foreach ([['autre@example.test', 'faible'], ['pas une adresse', 'Mot-de-passe-1']] as [$email, $motDePasse]) {
            try {
                $inscriptions->inscrire($compte->setEmail($email), $motDePasse);
                self::fail("$email / $motDePasse aurait dû être refusé.");
            } catch (ValidationFailedException $refus) {
                self::assertCount(1, $refus->getViolations());
            }
        }

        $this->expectException(RegleMetierException::class);
        $this->expectExceptionMessage('Un compte avec cet email existe déjà.');
        $inscriptions->inscrire($compte->setEmail($prise), 'Mot-de-passe-1');
    }
}
