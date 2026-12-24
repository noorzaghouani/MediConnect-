<?php

namespace App\Repository;

use App\Entity\Disponibilite;
use App\Entity\Medecin;
use App\Entity\Speciality;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class DisponibiliteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Disponibilite::class);
    }

    public function findAVenir(Medecin $medecin): array
    {
        return $this->duMedecin($medecin)
            ->andWhere('d.dateDebut >= :aujourdhui')
            ->setParameter('aujourdhui', new \DateTimeImmutable('today'))
            ->getQuery()
            ->getResult();
    }

    public function findEntre(Medecin $medecin, \DateTimeImmutable $debut, \DateTimeImmutable $fin): array
    {
        return $this->duMedecin($medecin)
            ->andWhere('d.dateDebut < :fin')
            ->andWhere('d.dateFin > :debut')
            ->setParameter('debut', $debut)
            ->setParameter('fin', $fin)
            ->getQuery()
            ->getResult();
    }

    public function findReservables(Medecin $medecin): array
    {
        return $this->reservables()
            ->andWhere('d.medecin = :medecin')
            ->setParameter('medecin', $medecin)
            ->orderBy('d.dateDebut')
            ->getQuery()
            ->getResult();
    }

    public function findReservablesLe(\DateTimeImmutable $jour, ?Speciality $specialite): array
    {
        $requete = $this->reservables()
            ->andWhere('d.dateDebut >= :debut')
            ->andWhere('d.dateDebut < :fin')
            ->setParameter('debut', $jour->setTime(0, 0))
            ->setParameter('fin', $jour->setTime(0, 0)->modify('+1 day'))
            ->orderBy('m.nom')
            ->addOrderBy('m.id')
            ->addOrderBy('d.dateDebut');

        if (null !== $specialite) {
            $requete->andWhere('m.specialite = :specialite')->setParameter('specialite', $specialite);
        }

        return $requete->getQuery()->getResult();
    }

    private function duMedecin(Medecin $medecin): QueryBuilder
    {
        return $this->createQueryBuilder('d')
            ->addSelect('r')
            ->leftJoin('d.rendezVous', 'r')
            ->where('d.medecin = :medecin')
            ->setParameter('medecin', $medecin)
            ->orderBy('d.dateDebut');
    }

    private function reservables(): QueryBuilder
    {
        return $this->createQueryBuilder('d')
            ->addSelect('r', 'm', 's')
            ->leftJoin('d.rendezVous', 'r')
            ->join('d.medecin', 'm')
            ->leftJoin('m.specialite', 's')
            ->where('r.id IS NULL')
            ->andWhere('d.dateDebut > :maintenant')
            ->andWhere('m.estVerifie = true')
            ->andWhere('m.actif = true')
            ->setParameter('maintenant', new \DateTimeImmutable());
    }
}
