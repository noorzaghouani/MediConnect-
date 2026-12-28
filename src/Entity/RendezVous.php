<?php

namespace App\Entity;

use Symfony\Component\Translation\TranslatableMessage;
use App\Enum\StatutRendezVous;
use App\Exception\RegleMetierException;
use App\Repository\RendezVousRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: RendezVousRepository::class)]
#[ORM\Table(name: 'rendez_vous')]
#[ORM\HasLifecycleCallbacks]
#[ORM\Index(name: 'idx_rendez_vous_medecin_date', columns: ['medecin_id', 'date_heure'])]
class RendezVous
{
    use Identifiant;

    public const string RAPPEL = '+24 hours';

    public const string DUREE_DU_SUIVI = '-2 years';

    #[ORM\ManyToOne(targetEntity: Patient::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Patient $patient;

    #[ORM\ManyToOne(targetEntity: Medecin::class)]
    #[ORM\JoinColumn(nullable: false)]
    private Medecin $medecin;

    #[ORM\OneToOne(inversedBy: 'rendezVous', targetEntity: Disponibilite::class)]
    private ?Disponibilite $disponibilite = null;

    #[ORM\Column]
    private \DateTimeImmutable $dateHeure;

    #[ORM\Column]
    private int $duree;

    #[ORM\Column(length: 20, enumType: StatutRendezVous::class)]
    private StatutRendezVous $statut = StatutRendezVous::EnAttente;

    #[ORM\Column(options: ['default' => false])]
    private bool $rappelEnvoye = false;

    #[ORM\OneToOne(targetEntity: Consultation::class)]
    private ?Consultation $consultation = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $updatedAt = null;

    public function __construct(Patient $patient, Disponibilite $creneau)
    {
        $this->patient = $patient;
        $this->medecin = $creneau->getMedecin();
        $this->createdAt = new \DateTimeImmutable();
        $this->placer($creneau);
    }

    #[ORM\PreUpdate]
    public function daterLaModification(): void
    {
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function getPatient(): Patient
    {
        return $this->patient;
    }

    public function getMedecin(): Medecin
    {
        return $this->medecin;
    }

    public function getDateHeure(): \DateTimeImmutable
    {
        return $this->dateHeure;
    }

    public function getDuree(): int
    {
        return $this->duree;
    }

    public function getDateFin(): \DateTimeImmutable
    {
        return $this->dateHeure->modify(\sprintf('+%d minutes', $this->duree));
    }

    public function getStatut(): StatutRendezVous
    {
        return $this->statut;
    }

    public function getConsultation(): ?Consultation
    {
        return $this->consultation;
    }

    public function estPasse(): bool
    {
        return $this->dateHeure <= new \DateTimeImmutable();
    }

    public function estActif(): bool
    {
        return !$this->estPasse()
            && \in_array($this->statut, [StatutRendezVous::EnAttente, StatutRendezVous::Confirme], true);
    }

    public function occupe(Disponibilite $creneau): bool
    {
        return $this->dateHeure < $creneau->getDateFin() && $this->getDateFin() > $creneau->getDateDebut();
    }

    public function peutEtreConfirme(): bool
    {
        return $this->statut->peutDevenir(StatutRendezVous::Confirme)
            && null !== $this->disponibilite
            && !$this->estPasse();
    }

    public function peutEtreAnnule(): bool
    {
        return $this->statut->peutDevenir(StatutRendezVous::Annule)
            && !($this->estPasse() && StatutRendezVous::Confirme === $this->statut);
    }

    public function peutEtreConsulte(): bool
    {
        return $this->statut->peutDevenir(StatutRendezVous::Termine) && $this->estPasse();
    }

    public function confirmer(): void
    {
        $this->changerStatut(StatutRendezVous::Confirme, $this->peutEtreConfirme());
        $this->rappelEnvoye = $this->dateHeure <= new \DateTimeImmutable(self::RAPPEL);
    }

    public function annuler(): void
    {
        $this->changerStatut(StatutRendezVous::Annule, $this->peutEtreAnnule());
        $this->occuper(null);
    }

    public function deplacer(Disponibilite $creneau): void
    {
        if (!$this->estActif() || $creneau->getMedecin() !== $this->medecin) {
            throw new RegleMetierException('Action impossible : ce rendez-vous ne peut pas être déplacé.');
        }
        $this->statut = StatutRendezVous::EnAttente;
        $this->placer($creneau);
    }

    public function noterLeRappel(): void
    {
        $this->rappelEnvoye = true;
    }

    public function terminer(Consultation $consultation): void
    {
        $this->changerStatut(StatutRendezVous::Termine, $this->peutEtreConsulte());
        $this->consultation = $consultation;
    }

    private function changerStatut(StatutRendezVous $suivant, bool $autorise): void
    {
        if (!$autorise) {
            throw $this->statut->peutDevenir($suivant)
                ? new RegleMetierException("Action impossible : l'heure de ce rendez-vous est passée ou déjà occupée.")
                : new RegleMetierException('Action impossible : ce rendez-vous a le statut « %s ».', ['%s' => new TranslatableMessage($this->statut->libelle())]);
        }

        $this->statut = $suivant;
    }

    private function placer(Disponibilite $creneau): void
    {
        $this->dateHeure = $creneau->getDateDebut();
        $this->duree = $creneau->getDuree();
        $this->occuper($creneau);
    }

    private function occuper(?Disponibilite $creneau): void
    {
        $this->disponibilite?->definirRendezVous(null);
        $this->disponibilite = $creneau;
        $creneau?->definirRendezVous($this);
    }
}
