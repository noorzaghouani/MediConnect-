<?php

namespace App\Repository;

use App\Entity\Consultation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class ConsultationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Consultation::class);
    }

    public function compterParJour(\DateTimeImmutable $depuis): array
    {
        $lignes = $this->createQueryBuilder('c')
            ->select('SUBSTRING(c.date, 1, 10) AS jour, COUNT(c.id) AS total')
            ->where('c.date >= :depuis')
            ->setParameter('depuis', $depuis)
            ->groupBy('jour')
            ->getQuery()
            ->getArrayResult();

        return array_map(intval(...), array_column($lignes, 'total', 'jour'));
    }
}
