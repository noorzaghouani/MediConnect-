<?php

namespace App\Entity;

use App\Repository\DossierMedicalRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DossierMedicalRepository::class)]
class DossierMedical
{
    use Identifiant;

    public const int DOCUMENTS_MAX = 20;

    #[ORM\OneToOne(targetEntity: Patient::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Patient $patient;

    #[ORM\Column]
    private \DateTimeImmutable $dateCreation;

    #[ORM\OneToMany(mappedBy: 'dossierMedical', targetEntity: Consultation::class)]
    #[ORM\OrderBy(['date' => \SortDirection::Descending])]
    private Collection $consultations;

    #[ORM\OneToMany(mappedBy: 'dossierMedical', targetEntity: DocumentMedical::class)]
    #[ORM\OrderBy(['id' => \SortDirection::Descending])]
    private Collection $documents;

    public function __construct(Patient $patient)
    {
        $this->patient = $patient;
        $this->dateCreation = new \DateTimeImmutable();
        $this->consultations = new ArrayCollection();
        $this->documents = new ArrayCollection();
    }

    public function getPatient(): Patient
    {
        return $this->patient;
    }

    public function getDateCreation(): \DateTimeImmutable
    {
        return $this->dateCreation;
    }

    public function getConsultations(): Collection
    {
        return $this->consultations;
    }

    public function getDocuments(): Collection
    {
        return $this->documents;
    }

    public function estPlein(): bool
    {
        return $this->documents->count() >= self::DOCUMENTS_MAX;
    }
}
