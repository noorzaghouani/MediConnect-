<?php

namespace App\Repository;

use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Entity\User;
use App\Enum\StatutRendezVous;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class RendezVousRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RendezVous::class);
    }

    public function findDuPatient(Patient $patient): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('m', 's')
            ->join('r.medecin', 'm')
            ->leftJoin('m.specialite', 's')
            ->where('r.patient = :patient')
            ->setParameter('patient', $patient)
            ->orderBy('r.dateHeure')
            ->getQuery()
            ->getResult();
    }

    public function findProchains(Medecin $medecin, StatutRendezVous $statut): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('p')
            ->join('r.patient', 'p')
            ->where('r.medecin = :medecin')
            ->andWhere('r.statut = :statut')
            ->andWhere('r.dateHeure >= :aujourdhui')
            ->setParameter('medecin', $medecin)
            ->setParameter('statut', $statut)
            ->setParameter('aujourdhui', new \DateTimeImmutable('today'))
            ->orderBy('r.dateHeure')
            ->getQuery()
            ->getResult();
    }

    public function findConfirmes(Medecin $medecin, array $patients): array
    {
        return $this->findBy(
            ['medecin' => $medecin, 'patient' => $patients, 'statut' => StatutRendezVous::Confirme],
            ['dateHeure' => 'ASC'],
        );
    }

    public function estSuivi(Patient $patient, Medecin $medecin): bool
    {
        return [] !== $this->idsSuivis([$patient], $medecin);
    }

    public function idsSuivis(array $patients, Medecin $medecin): array
    {
        $lignes = $this->createQueryBuilder('r')
            ->select('DISTINCT IDENTITY(r.patient) AS patient')
            ->where('r.patient IN (:patients)')
            ->andWhere('r.medecin = :medecin')
            ->andWhere('r.statut IN (:suivi)')
            ->andWhere('r.dateHeure >= :limite')
            ->setParameter('limite', new \DateTimeImmutable(RendezVous::DUREE_DU_SUIVI))
            ->setParameter('patients', $patients)
            ->setParameter('medecin', $medecin)
            ->setParameter('suivi', StatutRendezVous::SUIVI)
            ->getQuery()
            ->getArrayResult();

        return array_map(intval(...), array_column($lignes, 'patient'));
    }

    public function findARappeler(): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('p', 'm')
            ->join('r.patient', 'p')
            ->join('r.medecin', 'm')
            ->where('r.statut = :confirme')
            ->andWhere('r.rappelEnvoye = false')
            ->andWhere('r.dateHeure BETWEEN :maintenant AND :limite')
            ->setParameter('confirme', StatutRendezVous::Confirme)
            ->setParameter('maintenant', new \DateTimeImmutable())
            ->setParameter('limite', new \DateTimeImmutable(RendezVous::RAPPEL))
            ->orderBy('r.dateHeure')
            ->getQuery()
            ->getResult();
    }

    public function findActifsAVenir(User $compte): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('p', 'm')
            ->join('r.patient', 'p')
            ->join('r.medecin', 'm')
            ->where('r.patient = :compte OR r.medecin = :compte')
            ->andWhere('r.statut IN (:actifs)')
            ->andWhere('r.dateHeure > :maintenant')
            ->setParameter('compte', $compte->getId())
            ->setParameter('actifs', [StatutRendezVous::EnAttente, StatutRendezVous::Confirme])
            ->setParameter('maintenant', new \DateTimeImmutable())
            ->getQuery()
            ->getResult();
    }
}
