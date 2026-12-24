<?php

namespace App\Service;

use App\Entity\Disponibilite;
use App\Entity\Medecin;
use App\Exception\RegleMetierException;
use App\Form\Model\PlageHoraire;
use App\Repository\DisponibiliteRepository;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DisponibiliteService
{
    public function __construct(
        private DisponibiliteRepository $disponibilites,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function ouvrir(Medecin $medecin, PlageHoraire $plage): int
    {
        $demandes = $plage->decouper(Disponibilite::DUREE_MINUTES);
        if ([] === $demandes) {
            throw new RegleMetierException(\sprintf('Une plage horaire dure au moins %d minutes.', Disponibilite::DUREE_MINUTES));
        }

        $existants = $this->disponibilites->findEntre($medecin, $demandes[0][0], $demandes[array_key_last($demandes)][1]);
        $crees = 0;

        foreach ($demandes as [$debut, $fin]) {
            if ($this->chevauche($existants, $debut, $fin)) {
                continue;
            }

            $this->entityManager->persist(new Disponibilite($medecin, $debut, $fin));
            ++$crees;
        }

        if (0 === $crees) {
            throw new RegleMetierException('Vos créneaux sont déjà ouverts sur cette plage horaire.');
        }

        try {
            $this->entityManager->flush();
        } catch (UniqueConstraintViolationException $exception) {
            throw new RegleMetierException('Ces créneaux viennent déjà d\'être créés.', previous: $exception);
        }

        return $crees;
    }

    public function supprimer(Disponibilite $creneau): void
    {
        $refus = "Ce créneau est réservé : annulez d'abord le rendez-vous.";
        if (!$creneau->estLibre()) {
            throw new RegleMetierException($refus);
        }

        try {
            $this->entityManager->remove($creneau);
            $this->entityManager->flush();
        } catch (ForeignKeyConstraintViolationException $exception) {
            throw new RegleMetierException($refus, previous: $exception);
        }
    }

    private function chevauche(array $creneaux, \DateTimeImmutable $debut, \DateTimeImmutable $fin): bool
    {
        return array_any(
            $creneaux,
            static fn (Disponibilite $creneau): bool => $creneau->getDateDebut() < $fin && $creneau->getDateFin() > $debut,
        );
    }
}
