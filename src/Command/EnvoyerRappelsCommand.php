<?php

namespace App\Command;

use App\Service\RappelService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:envoyer-rappels',
    description: 'Rappelle aux patients leurs rendez-vous confirmés des prochaines 24 heures',
)]
final readonly class EnvoyerRappelsCommand
{
    public function __construct(private RappelService $rappels)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $io->success(\sprintf('%d rappel(s) envoyé(s).', $this->rappels->envoyer()));

        return Command::SUCCESS;
    }
}
