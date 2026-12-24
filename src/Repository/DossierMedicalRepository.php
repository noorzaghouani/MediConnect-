<?php

namespace App\Repository;

use App\Entity\DossierMedical;
use App\Entity\Patient;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class DossierMedicalRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DossierMedical::class);
    }

    public function findAvecConsultations(Patient $patient): ?DossierMedical
    {
        return $this->createQueryBuilder('d')
            ->addSelect('c', 'm', 's')
            ->leftJoin('d.consultations', 'c')
            ->leftJoin('c.medecin', 'm')
            ->leftJoin('m.specialite', 's')
            ->where('d.patient = :patient')
            ->setParameter('patient', $patient)
            ->orderBy('c.date', 'DESC')
            ->getQuery()
            ->getOneOrNullResult();
    }
}
