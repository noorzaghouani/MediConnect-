<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
class LigneOrdonnance
{
    use Identifiant;

    public const array DUREE = ['min' => 1, 'max' => 365];

    #[ORM\ManyToOne(targetEntity: Ordonnance::class, inversedBy: 'lignes')]
    #[ORM\JoinColumn(nullable: false)]
    private ?Ordonnance $ordonnance = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'Le médicament est obligatoire.')]
    #[Assert\Length(max: 255)]
    private ?string $medicament = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'La posologie est obligatoire.')]
    #[Assert\Length(max: 255)]
    private ?string $posologie = null;

    #[ORM\Column(length: 255)]
    #[Assert\NotBlank(message: 'La fréquence est obligatoire.')]
    #[Assert\Length(max: 255)]
    private ?string $frequence = null;

    #[ORM\Column]
    #[Assert\NotNull(message: 'La durée est obligatoire.')]
    #[Assert\Range(
        min: self::DUREE['min'],
        max: self::DUREE['max'],
        notInRangeMessage: 'La durée doit être entre {{ min }} et {{ max }} jours.',
    )]
    private ?int $dureeJours = null;

    public function getOrdonnance(): ?Ordonnance
    {
        return $this->ordonnance;
    }

    public function setOrdonnance(?Ordonnance $ordonnance): static
    {
        $this->ordonnance = $ordonnance;

        return $this;
    }

    public function getMedicament(): ?string
    {
        return $this->medicament;
    }

    public function setMedicament(?string $medicament): static
    {
        $this->medicament = $medicament;

        return $this;
    }

    public function getPosologie(): ?string
    {
        return $this->posologie;
    }

    public function setPosologie(?string $posologie): static
    {
        $this->posologie = $posologie;

        return $this;
    }

    public function getFrequence(): ?string
    {
        return $this->frequence;
    }

    public function setFrequence(?string $frequence): static
    {
        $this->frequence = $frequence;

        return $this;
    }

    public function getDureeJours(): ?int
    {
        return $this->dureeJours;
    }

    public function setDureeJours(?int $dureeJours): static
    {
        $this->dureeJours = $dureeJours;

        return $this;
    }
}
