<?php

namespace App\Repository;

use App\Entity\Medecin;
use App\Entity\Ordonnance;
use App\Entity\Patient;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class OrdonnanceRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Ordonnance::class);
    }

    public function rechercher(Medecin $medecin, string $patient, int $page): Page
    {
        $requete = $this->recentes()
            ->where('o.medecin = :medecin')
            ->andWhere("CONCAT(p.prenom, ' ', p.nom, ' ', p.prenom) LIKE :patient")
            ->setParameter('medecin', $medecin)
            ->setParameter('patient', '%'.trim($patient).'%');

        return Page::depuis($requete->getQuery(), $page);
    }

    public function findDuPatient(Patient $patient): array
    {
        return $this->recentes()
            ->where('o.patient = :patient')
            ->setParameter('patient', $patient)
            ->getQuery()
            ->getResult();
    }

    private function recentes(): QueryBuilder
    {
        return $this->createQueryBuilder('o')
            ->addSelect('p', 'm', 's')
            ->join('o.patient', 'p')
            ->leftJoin('o.medecin', 'm')
            ->leftJoin('m.specialite', 's')
            ->orderBy('o.createdAt', 'DESC')
            ->addOrderBy('o.id', 'DESC');
    }
}
