<?php

namespace App\Tests\Integration;

use App\Entity\DossierMedical;
use App\Entity\RendezVous;
use App\Enum\StatutRendezVous;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use PHPUnit\Framework\Attributes\TestDox;

#[TestDox('Dernier rempart : la base refuse les données incohérentes')]
final class ContraintesDeLaBaseTest extends IntegrationTestCase
{
    public function testDeuxComptesNePartagentPasUneAdresse(): void
    {
        $medecin = $this->fabrique->medecin();
        $patient = $this->fabrique->patient();

        $this->expectException(UniqueConstraintViolationException::class);
        $patient->setEmail($medecin->getEmail());
        self::entityManager()->flush();
    }

    public function testUnMedecinNOuvrePasDeuxFoisLeMemeCreneau(): void
    {
        $medecin = $this->fabrique->medecin();
        $this->fabrique->creneau($medecin, 'tomorrow 10:00');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->fabrique->creneau($medecin, 'tomorrow 10:00');
    }

    public function testUnCreneauNAccepteQuUnRendezVous(): void
    {
        $creneau = $this->fabrique->creneau($this->fabrique->medecin());
        self::entityManager()->persist(new RendezVous($this->fabrique->patient(), $creneau));
        self::entityManager()->persist(new RendezVous($this->fabrique->patient(), $creneau));

        $this->expectException(UniqueConstraintViolationException::class);
        self::entityManager()->flush();
    }

    public function testUnPatientNAQuUnDossier(): void
    {
        $patient = $this->fabrique->patient();
        $this->fabrique->dossier($patient);
        self::entityManager()->persist(new DossierMedical($patient));

        $this->expectException(UniqueConstraintViolationException::class);
        self::entityManager()->flush();
    }

    public function testSupprimerUnMedecinNEffaceJamaisSesConsultations(): void
    {
        $medecin = $this->fabrique->medecin();
        $this->fabrique->consultation($this->fabrique->patient(), $medecin);

        $this->expectException(ForeignKeyConstraintViolationException::class);
        self::entityManager()->remove($medecin);
        self::entityManager()->flush();
    }

    public function testSupprimerUnPatientNEffaceJamaisSesRendezVous(): void
    {
        $patient = $this->fabrique->patient();
        $this->fabrique->rendezVous($patient, $this->fabrique->medecin(), statut: StatutRendezVous::Termine);

        $this->expectException(ForeignKeyConstraintViolationException::class);
        self::entityManager()->remove($patient);
        self::entityManager()->flush();
    }
}
