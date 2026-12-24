<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class DocumentMedical
{
    use Identifiant;

    public const int TITRE_MAX = 100;

    #[ORM\Column]
    private \DateTimeImmutable $ajouteLe;

    public function __construct(
        #[ORM\ManyToOne(targetEntity: DossierMedical::class, inversedBy: 'documents')]
        #[ORM\JoinColumn(nullable: false)]
        private DossierMedical $dossierMedical,
        #[ORM\Column(length: self::TITRE_MAX)]
        private string $titre,
        #[ORM\Column(length: 40)]
        private string $fichier,
    ) {
        $this->ajouteLe = new \DateTimeImmutable();
    }

    public function getPatient(): Patient
    {
        return $this->dossierMedical->getPatient();
    }

    public function getTitre(): string
    {
        return $this->titre;
    }

    public function getFichier(): string
    {
        return $this->fichier;
    }

    public function getAjouteLe(): \DateTimeImmutable
    {
        return $this->ajouteLe;
    }
}
