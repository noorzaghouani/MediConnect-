<?php

namespace App\Twig;

use App\Repository\MedecinRepository;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

final readonly class MediConnectExtension
{
    public function __construct(private MedecinRepository $medecins)
    {
    }

    #[AsTwigFilter('date_fr')]
    public function dateFrancaise(\DateTimeInterface $date, string $motif): string
    {
        return (string) \IntlDateFormatter::formatObject($date, $motif, 'fr_FR');
    }

    #[AsTwigFunction('nombre_demandes_en_attente')]
    public function nombreDemandesEnAttente(): int
    {
        return $this->medecins->compterEnAttente();
    }
}
