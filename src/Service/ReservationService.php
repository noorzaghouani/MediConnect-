<?php

namespace App\Service;

use App\Entity\Consultation;
use App\Entity\Disponibilite;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Entity\User;
use App\Exception\RegleMetierException;
use App\Repository\RendezVousRepository;
use Doctrine\DBAL\Exception\ConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final readonly class ReservationService
{
    private const string CRENEAU_PRIS = "Ce créneau n'est plus disponible.";

    private const int ACTIFS_MAX = 5;

    public function __construct(
        private EntityManagerInterface $entityManager,
        private RendezVousRepository $rendezVous,
        private NotificationService $notifications,
        private LoggerInterface $auditLogger,
    ) {
    }

    public function reserver(Patient $patient, Disponibilite $creneau): RendezVous
    {
        $rendezVous = $this->prendre($creneau, fn (): RendezVous => $this->entityManager->wrapInTransaction(function () use ($patient, $creneau): RendezVous {
            $this->verifierLAgenda($patient, $creneau);
            $rendezVous = new RendezVous($patient, $creneau);
            $this->entityManager->persist($rendezVous);

            return $rendezVous;
        }));
        $this->journaliser('Rendez-vous demandé', $rendezVous);

        return $rendezVous;
    }

    public function confirmer(RendezVous $rendezVous): void
    {
        $this->modifier($rendezVous, $rendezVous->confirmer(...));
        $this->journaliser('Rendez-vous confirmé', $rendezVous);
        $this->notifications->confirmation($rendezVous);
    }

    public function annuler(RendezVous $rendezVous, User $auteur): void
    {
        $avant = $this->modifier($rendezVous, $rendezVous->annuler(...));
        $this->journaliser('Rendez-vous annulé', $rendezVous);
        $this->notifications->annulation($avant, $auteur);
    }

    public function deplacer(RendezVous $rendezVous, Disponibilite $creneau): void
    {
        $avant = $this->prendre($creneau, fn (): RendezVous => $this->modifier($rendezVous, function () use ($rendezVous, $creneau): void {
            $this->verifierLAgenda($rendezVous->getPatient(), $creneau, $rendezVous);
            $rendezVous->deplacer($creneau);
        }));
        $this->journaliser('Rendez-vous déplacé', $rendezVous);
        $this->notifications->deplacement($avant, $rendezVous);
    }

    public function terminer(RendezVous $rendezVous, Consultation $consultation): void
    {
        $this->modifier($rendezVous, function () use ($rendezVous, $consultation): void {
            $rendezVous->terminer($consultation);
            $this->entityManager->persist($consultation);
        });
        $this->journaliser('Consultation enregistrée', $rendezVous);
    }

    private function prendre(Disponibilite $creneau, \Closure $ecriture): RendezVous
    {
        if (!$creneau->estLibre() || $creneau->estPasse() || !$creneau->getMedecin()->peutRecevoir()) {
            throw new RegleMetierException(self::CRENEAU_PRIS);
        }

        try {
            return $ecriture();
        } catch (ConstraintViolationException $exception) {
            throw new RegleMetierException(self::CRENEAU_PRIS, previous: $exception);
        }
    }

    private function verifierLAgenda(Patient $patient, Disponibilite $creneau, ?RendezVous $deplace = null): void
    {
        $this->entityManager->lock($patient, LockMode::PESSIMISTIC_WRITE);
        $autres = array_filter(
            $this->rendezVous->findActifsAVenir($patient),
            static fn (RendezVous $autre): bool => $autre !== $deplace,
        );

        if (null === $deplace && \count($autres) >= self::ACTIFS_MAX) {
            throw new RegleMetierException(\sprintf('Vous avez déjà %d rendez-vous à venir.', self::ACTIFS_MAX));
        }
        if (array_any($autres, static fn (RendezVous $autre): bool => $autre->occupe($creneau))) {
            throw new RegleMetierException('Vous avez déjà un rendez-vous à cette heure.');
        }
    }

    private function modifier(RendezVous $rendezVous, \Closure $transition): RendezVous
    {
        return $this->entityManager->wrapInTransaction(function () use ($rendezVous, $transition): RendezVous {
            $this->entityManager->refresh($rendezVous, LockMode::PESSIMISTIC_WRITE);
            $avant = clone $rendezVous;
            $transition();

            return $avant;
        });
    }

    private function journaliser(string $evenement, RendezVous $rendezVous): void
    {
        $this->auditLogger->info($evenement, [
            'rendez_vous' => $rendezVous->getId(),
            'patient' => $rendezVous->getPatient()->getId(),
            'medecin' => $rendezVous->getMedecin()->getId(),
        ]);
    }
}
