<?php

namespace App\Service;

use App\Entity\Medecin;
use App\Entity\RendezVous;
use App\Enum\StatutRendezVous;
use App\Repository\RendezVousRepository;

final readonly class SuiviService
{
    public function __construct(private RendezVousRepository $rendezVous)
    {
    }

    public function aConsulter(Medecin $medecin, array $patients): array
    {
        $retenus = [];
        foreach ($this->rendezVous->findConfirmes($medecin, $patients) as $rendezVous) {
            if ($rendezVous->peutEtreConsulte()) {
                $retenus[(int) $rendezVous->getPatient()->getId()] = $rendezVous;
            }
        }

        return $retenus;
    }

    public function medecinAReproposer(array $rendezVous): ?Medecin
    {
        if ([] === $rendezVous) {
            return null;
        }

        $dernier = array_reduce(
            $rendezVous,
            static fn (?RendezVous $a, RendezVous $b): RendezVous => null !== $a && $a->getId() > $b->getId() ? $a : $b,
        );
        $medecin = $dernier->getMedecin();
        $dejaPrevu = array_any(
            $rendezVous,
            static fn (RendezVous $autre): bool => $autre->getMedecin() === $medecin && $autre->estActif(),
        );

        return StatutRendezVous::Annule === $dernier->getStatut() && $medecin->peutRecevoir() && !$dejaPrevu
            ? $medecin
            : null;
    }
}
