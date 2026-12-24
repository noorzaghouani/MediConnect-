<?php

namespace App\Entity;

use App\Repository\OrdonnanceRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: OrdonnanceRepository::class)]
class Ordonnance
{
    use Identifiant;

    public const int LIGNES_MAX = 30;

    #[ORM\ManyToOne(targetEntity: Patient::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Le patient est obligatoire.')]
    private ?Patient $patient = null;

    #[ORM\ManyToOne(targetEntity: Medecin::class)]
    private ?Medecin $medecin;

    #[ORM\OneToMany(mappedBy: 'ordonnance', targetEntity: LigneOrdonnance::class, cascade: ['persist'], fetch: 'EAGER', orphanRemoval: true)]
    #[ORM\OrderBy(['id' => \SortDirection::Ascending])]
    #[Assert\Valid]
    #[Assert\Count(
        min: 1,
        max: self::LIGNES_MAX,
        minMessage: 'Ajoutez au moins un médicament.',
        maxMessage: 'Une ordonnance ne peut pas dépasser {{ limit }} médicaments.',
    )]
    private Collection $lignes;

    #[ORM\Column(name: 'contenu', type: Types::TEXT, nullable: true)]
    private ?string $ancienTexte = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(?Medecin $medecin)
    {
        $this->medecin = $medecin;
        $this->lignes = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getPatient(): ?Patient
    {
        return $this->patient;
    }

    public function setPatient(?Patient $patient): static
    {
        $this->patient = $patient;

        return $this;
    }

    public function getMedecin(): ?Medecin
    {
        return $this->medecin;
    }

    public function getLignes(): Collection
    {
        return $this->lignes;
    }

    public function addLigne(LigneOrdonnance $ligne): static
    {
        if (!$this->lignes->contains($ligne)) {
            $this->lignes->add($ligne);
            $ligne->setOrdonnance($this);
            $this->ancienTexte = null;
        }

        return $this;
    }

    public function removeLigne(LigneOrdonnance $ligne): static
    {
        $this->lignes->removeElement($ligne);

        return $this;
    }

    public function getAncienTexte(): ?string
    {
        return $this->ancienTexte;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
