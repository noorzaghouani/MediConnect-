<?php

namespace App\Twig;

use App\Repository\MedecinRepository;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Attribute\AsTwigFilter;
use Twig\Attribute\AsTwigFunction;

final readonly class MediConnectExtension
{
    public function __construct(private MedecinRepository $medecins, private TranslatorInterface $traducteur)
    {
    }

    #[AsTwigFilter('date_ecrite')]
    public function dateEcrite(\DateTimeInterface $date, string $motif): string
    {
        return (string) \IntlDateFormatter::formatObject($date, $motif, 'fr' === $this->traducteur->getLocale() ? 'fr_FR' : 'en_GB');
    }

    #[AsTwigFilter('majuscule_initiale')]
    public function majusculeInitiale(string $texte): string
    {
        return mb_strtoupper(mb_substr($texte, 0, 1)).mb_substr($texte, 1);
    }

    #[AsTwigFunction('nombre_demandes_en_attente')]
    public function nombreDemandesEnAttente(): int
    {
        return $this->medecins->compterEnAttente();
    }
}
