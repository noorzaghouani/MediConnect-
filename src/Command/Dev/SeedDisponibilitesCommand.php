<?php

namespace App\Command\Dev;

use App\Exception\RegleMetierException;
use App\Form\Model\PlageHoraire;
use App\Repository\MedecinRepository;
use App\Service\DisponibiliteService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'dev')]
#[AsCommand(
    name: 'app:seed-disponibilites',
    description: 'Ouvre une semaine de créneaux de démonstration pour chaque médecin vérifié',
)]
final readonly class SeedDisponibilitesCommand
{
    private const array PLAGES = [['09:00', '12:00'], ['14:00', '18:00']];

    public function __construct(
        private MedecinRepository $medecins,
        private DisponibiliteService $disponibilites,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $crees = 0;

        foreach ($this->medecins->findBy(['estVerifie' => true]) as $medecin) {
            for ($jour = 1; $jour <= 7; ++$jour) {
                foreach (self::PLAGES as [$debut, $fin]) {
                    $plage = new PlageHoraire();
                    $plage->date = new \DateTimeImmutable("+$jour days");
                    $plage->heureDebut = new \DateTimeImmutable($debut);
                    $plage->heureFin = new \DateTimeImmutable($fin);

                    try {
                        $crees += $this->disponibilites->ouvrir($medecin, $plage);
                    } catch (RegleMetierException) {
                    }
                }
            }
        }

        $io->success(\sprintf('%d créneau(x) créé(s).', $crees));

        return Command::SUCCESS;
    }
}
