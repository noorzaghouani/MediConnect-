<?php

namespace App\Repository;

use App\Entity\Medecin;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class MedecinRepository extends ServiceEntityRepository
{
    private const int RESULTATS_MAX = 20;

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Medecin::class);
    }

    public function findReservables(string $nom, string $prenom, string $specialite): array
    {
        $requete = $this->createQueryBuilder('m')
            ->addSelect('s')
            ->leftJoin('m.specialite', 's')
            ->where('m.estVerifie = true')
            ->andWhere('m.actif = true')
            ->orderBy('m.nom')
            ->addOrderBy('m.prenom')
            ->setMaxResults(self::RESULTATS_MAX);

        $criteres = [
            ["m.nom LIKE :nom ESCAPE '!'", 'nom', $nom],
            ["m.prenom LIKE :prenom ESCAPE '!'", 'prenom', $prenom],
            ["s.nom LIKE :specialite ESCAPE '!'", 'specialite', $specialite],
        ];

        foreach ($criteres as [$condition, $parametre, $valeur]) {
            if ('' !== trim($valeur)) {
                $terme = strtr(trim($valeur), ['!' => '!!', '%' => '!%', '_' => '!_']);
                $requete->andWhere($condition)->setParameter($parametre, "%$terme%");
            }
        }

        return $requete->getQuery()->getResult();
    }

    public function rechercher(string $terme, int $page): Page
    {
        $requete = $this->createQueryBuilder('m')
            ->addSelect('s')
            ->leftJoin('m.specialite', 's')
            ->where('m.adresseConfirmee = true')
            ->andWhere("CONCAT(m.prenom, ' ', m.nom, ' ', m.prenom) LIKE :terme OR m.email LIKE :terme OR s.nom LIKE :terme")
            ->setParameter('terme', '%'.trim($terme).'%')
            ->orderBy('m.nom')
            ->addOrderBy('m.id');

        return Page::depuis($requete->getQuery(), $page);
    }

    public function findEnAttente(): array
    {
        return $this->createQueryBuilder('m')
            ->addSelect('s')
            ->leftJoin('m.specialite', 's')
            ->where('m.estVerifie = false')
            ->andWhere('m.adresseConfirmee = true')
            ->orderBy('m.createdAt')
            ->getQuery()
            ->getResult();
    }

    public function compterEnAttente(): int
    {
        return $this->count(['estVerifie' => false, 'adresseConfirmee' => true]);
    }

    public function compterParSpecialite(): array
    {
        $lignes = $this->createQueryBuilder('m')
            ->select("COALESCE(s.nom, 'Non spécifiée') AS specialite, COUNT(m.id) AS total")
            ->leftJoin('m.specialite', 's')
            ->where('m.estVerifie = true')
            ->groupBy('specialite')
            ->orderBy('specialite')
            ->getQuery()
            ->getArrayResult();

        return array_map(intval(...), array_column($lignes, 'total', 'specialite'));
    }
}
