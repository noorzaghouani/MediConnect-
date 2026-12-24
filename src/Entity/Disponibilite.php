<?php

namespace App\Entity;

use App\Repository\DisponibiliteRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DisponibiliteRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_disponibilite_medecin_debut', columns: ['medecin_id', 'date_debut'])]
class Disponibilite
{
    use Identifiant;

    public const int DUREE_MINUTES = 20;

    #[ORM\OneToOne(mappedBy: 'disponibilite', targetEntity: RendezVous::class)]
    private ?RendezVous $rendezVous = null;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: Medecin::class)]
        #[ORM\JoinColumn(nullable: false)]
        private Medecin $medecin,

        #[ORM\Column]
        private \DateTimeImmutable $dateDebut,

        #[ORM\Column]
        private \DateTimeImmutable $dateFin,
    ) {
        if ($dateFin <= $dateDebut) {
            throw new \InvalidArgumentException('Un créneau doit se terminer après avoir commencé.');
        }
    }

    public function getMedecin(): Medecin
    {
        return $this->medecin;
    }

    public function getDateDebut(): \DateTimeImmutable
    {
        return $this->dateDebut;
    }

    public function getDateFin(): \DateTimeImmutable
    {
        return $this->dateFin;
    }

    public function getDuree(): int
    {
        return intdiv($this->dateFin->getTimestamp() - $this->dateDebut->getTimestamp(), 60);
    }

    public function estLibre(): bool
    {
        return null === $this->rendezVous;
    }

    public function estPasse(): bool
    {
        return $this->dateDebut <= new \DateTimeImmutable();
    }

    public function definirRendezVous(?RendezVous $rendezVous): void
    {
        $this->rendezVous = $rendezVous;
    }
}
