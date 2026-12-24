<?php

namespace App\Entity;

use App\Repository\ConsultationRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ConsultationRepository::class)]
class Consultation
{
    use Identifiant;

    public const array TEMPERATURE = ['min' => 30, 'max' => 45];
    public const array FREQUENCE_CARDIAQUE = ['min' => 40, 'max' => 200];

    private const int TEXTE_MAX = 5000;

    #[ORM\ManyToOne(targetEntity: DossierMedical::class, inversedBy: 'consultations')]
    #[ORM\JoinColumn(nullable: false)]
    private DossierMedical $dossierMedical;

    #[ORM\ManyToOne(targetEntity: Medecin::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Medecin $medecin;

    #[ORM\Column]
    private \DateTimeImmutable $date;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Le motif est obligatoire.')]
    #[Assert\Length(max: self::TEXTE_MAX)]
    private ?string $motif = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: 'Le diagnostic est obligatoire.')]
    #[Assert\Length(max: self::TEXTE_MAX)]
    private ?string $diagnostic = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: self::TEXTE_MAX)]
    private ?string $observations = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: self::TEXTE_MAX)]
    private ?string $symptomes = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Assert\Length(max: self::TEXTE_MAX)]
    private ?string $allergies = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Regex(
        pattern: '#^\d{1,3}([.,]\d)?\s?/\s?\d{1,3}([.,]\d)?$#',
        message: "La tension s'écrit systolique/diastolique, par exemple 120/80.",
    )]
    private ?string $tension = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(
        min: self::TEMPERATURE['min'],
        max: self::TEMPERATURE['max'],
        notInRangeMessage: 'La température doit être entre {{ min }} et {{ max }} °C.',
    )]
    private ?float $temperature = null;

    #[ORM\Column(nullable: true)]
    #[Assert\Range(
        min: self::FREQUENCE_CARDIAQUE['min'],
        max: self::FREQUENCE_CARDIAQUE['max'],
        notInRangeMessage: 'La fréquence cardiaque doit être entre {{ min }} et {{ max }} bpm.',
    )]
    private ?int $frequenceCardiaque = null;

    public function __construct(DossierMedical $dossierMedical, Medecin $medecin)
    {
        $this->dossierMedical = $dossierMedical;
        $this->medecin = $medecin;
        $this->date = new \DateTimeImmutable();
    }

    public function getMedecin(): Medecin
    {
        return $this->medecin;
    }

    public function getDate(): \DateTimeImmutable
    {
        return $this->date;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function setMotif(?string $motif): static
    {
        $this->motif = $motif;

        return $this;
    }

    public function getDiagnostic(): ?string
    {
        return $this->diagnostic;
    }

    public function setDiagnostic(?string $diagnostic): static
    {
        $this->diagnostic = $diagnostic;

        return $this;
    }

    public function getObservations(): ?string
    {
        return $this->observations;
    }

    public function setObservations(?string $observations): static
    {
        $this->observations = $observations;

        return $this;
    }

    public function getSymptomes(): ?string
    {
        return $this->symptomes;
    }

    public function setSymptomes(?string $symptomes): static
    {
        $this->symptomes = $symptomes;

        return $this;
    }

    public function getAllergies(): ?string
    {
        return $this->allergies;
    }

    public function setAllergies(?string $allergies): static
    {
        $this->allergies = $allergies;

        return $this;
    }

    public function getTension(): ?string
    {
        return $this->tension;
    }

    public function setTension(?string $tension): static
    {
        $this->tension = $tension;

        return $this;
    }

    public function getTemperature(): ?float
    {
        return $this->temperature;
    }

    public function setTemperature(?float $temperature): static
    {
        $this->temperature = $temperature;

        return $this;
    }

    public function getFrequenceCardiaque(): ?int
    {
        return $this->frequenceCardiaque;
    }

    public function setFrequenceCardiaque(?int $frequenceCardiaque): static
    {
        $this->frequenceCardiaque = $frequenceCardiaque;

        return $this;
    }
}
