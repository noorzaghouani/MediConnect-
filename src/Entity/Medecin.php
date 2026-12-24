<?php

namespace App\Entity;

use App\Repository\MedecinRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: MedecinRepository::class)]
class Medecin extends User
{
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $diplome = null;

    #[ORM\ManyToOne(targetEntity: Speciality::class)]
    #[Assert\NotNull(message: 'La spécialité est obligatoire.')]
    private ?Speciality $specialite = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $estVerifie = false;

    public function __construct()
    {
        parent::__construct();
        $this->setRoles(['ROLE_MEDECIN']);
    }

    public function getDiplome(): ?string
    {
        return $this->diplome;
    }

    public function setDiplome(?string $diplome): static
    {
        $this->diplome = $diplome;

        return $this;
    }

    public function getSpecialite(): ?Speciality
    {
        return $this->specialite;
    }

    public function setSpecialite(?Speciality $specialite): static
    {
        $this->specialite = $specialite;

        return $this;
    }

    public function isEstVerifie(): bool
    {
        return $this->estVerifie;
    }

    public function setEstVerifie(bool $estVerifie): static
    {
        $this->estVerifie = $estVerifie;

        return $this;
    }

    public function getTitre(): string
    {
        return 'Dr. '.$this->getNomComplet();
    }

    public function getLibelleSpecialite(): string
    {
        return $this->specialite?->getNom() ?? 'Médecin généraliste';
    }

    public function peutRecevoir(): bool
    {
        return $this->estVerifie && $this->isActif();
    }
}
