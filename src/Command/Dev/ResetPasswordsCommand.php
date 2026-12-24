<?php

namespace App\Command\Dev;

use App\Entity\Administrateur;
use App\Entity\Medecin;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\MotDePasseService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'dev')]
#[AsCommand(
    name: 'app:reset-passwords',
    description: 'Liste les comptes de la base locale et leur donne à tous un même nouveau mot de passe',
)]
final readonly class ResetPasswordsCommand
{
    public function __construct(
        private UserRepository $utilisateurs,
        private MotDePasseService $motsDePasse,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $motDePasse = 'Local-'.bin2hex(random_bytes(6)).'!';
        $lignes = [];

        foreach ($io->progressIterate($this->utilisateurs->findBy([], ['id' => 'ASC'])) as $compte) {
            $this->motsDePasse->remplacer($compte, $motDePasse);
            $lignes[] = [$compte->getEmail(), $compte->getNomListe(), $this->decrire($compte)];
        }

        $io->table(['Email', 'Nom', 'Compte'], $lignes);
        $io->text(\sprintf('Mot de passe de ces %d compte(s), affiché une seule fois :', \count($lignes)));
        $io->writeln(['', '  '.$motDePasse, '']);

        return Command::SUCCESS;
    }

    private function decrire(User $compte): string
    {
        return match (true) {
            !$compte->isActif() => 'Désactivé',
            $compte instanceof Administrateur => 'Administrateur',
            $compte instanceof Medecin => $compte->isEstVerifie() ? 'Médecin' : 'Médecin, en attente de validation',
            default => 'Patient',
        };
    }
}
