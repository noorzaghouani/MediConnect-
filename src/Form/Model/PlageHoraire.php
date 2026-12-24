<?php

namespace App\Form\Model;

use App\Entity\Disponibilite;
use Symfony\Component\Validator\Constraints as Assert;

final class PlageHoraire
{
    #[Assert\NotNull(message: 'La date est obligatoire.')]
    public ?\DateTimeImmutable $date = null;

    #[Assert\NotNull(message: "L'heure de début est obligatoire.")]
    public ?\DateTimeImmutable $heureDebut = null;

    #[Assert\NotNull(message: "L'heure de fin est obligatoire.")]
    public ?\DateTimeImmutable $heureFin = null;

    #[Assert\GreaterThan('now', message: 'Vous ne pouvez pas créer de disponibilités dans le passé.')]
    public function getDebut(): ?\DateTimeImmutable
    {
        return $this->assembler($this->heureDebut);
    }

    #[Assert\GreaterThanOrEqual(
        propertyPath: 'finMinimale',
        message: "L'heure de fin doit être au moins ".Disponibilite::DUREE_MINUTES." minutes après l'heure de début.",
    )]
    public function getFin(): ?\DateTimeImmutable
    {
        return $this->assembler($this->heureFin);
    }

    public function getFinMinimale(): ?\DateTimeImmutable
    {
        return $this->getDebut()?->modify(\sprintf('+%d minutes', Disponibilite::DUREE_MINUTES));
    }

    public function decouper(int $minutes): array
    {
        $debut = $this->getDebut();
        $limite = $this->getFin();
        if (null === $debut || null === $limite) {
            return [];
        }

        $creneaux = [];
        while (($fin = $debut->modify(\sprintf('+%d minutes', $minutes))) <= $limite) {
            $creneaux[] = [$debut, $fin];
            $debut = $fin;
        }

        return $creneaux;
    }

    private function assembler(?\DateTimeImmutable $heure): ?\DateTimeImmutable
    {
        return null === $heure ? null : $this->date?->modify($heure->format('H:i'));
    }
}
