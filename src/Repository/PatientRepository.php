<?php

namespace App\Repository;

use App\Entity\Consultation;
use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Enum\StatutRendezVous;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class PatientRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Patient::class);
    }

    public function rechercher(string $terme, int $page): Page
    {
        return Page::depuis($this->filtrer($terme)->getQuery(), $page);
    }

    public function rechercherSuivis(Medecin $medecin, string $terme, int $page): Page
    {
        $requete = $this->filtrer($terme)
            ->andWhere(\sprintf(
                'EXISTS (SELECT r.id FROM %s r WHERE r.patient = p AND r.medecin = :medecin AND r.statut IN (:suivi) AND r.dateHeure >= :limite)',
                RendezVous::class,
            ))
            ->setParameter('medecin', $medecin)
            ->setParameter('suivi', StatutRendezVous::SUIVI)
            ->setParameter('limite', new \DateTimeImmutable(RendezVous::DUREE_DU_SUIVI));

        return Page::depuis($requete->getQuery(), $page);
    }

    public function consultesPar(Medecin $medecin): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->where(\sprintf(
                'EXISTS (SELECT c.id FROM %s c JOIN c.dossierMedical d WHERE d.patient = p AND c.medecin = :medecin)',
                Consultation::class,
            ))
            ->setParameter('medecin', $medecin)
            ->orderBy('p.nom')
            ->addOrderBy('p.prenom');
    }

    private function filtrer(string $terme): QueryBuilder
    {
        return $this->createQueryBuilder('p')
            ->where('p.adresseConfirmee = true')
            ->andWhere("CONCAT(p.prenom, ' ', p.nom, ' ', p.prenom) LIKE :terme OR p.email LIKE :terme OR p.telephone LIKE :terme")
            ->setParameter('terme', '%'.trim($terme).'%')
            ->orderBy('p.nom')
            ->addOrderBy('p.prenom')
            ->addOrderBy('p.id');
    }
}
