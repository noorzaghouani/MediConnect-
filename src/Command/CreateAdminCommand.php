<?php

namespace App\Command;

use App\Entity\Administrateur;
use App\Exception\RegleMetierException;
use App\Repository\AdministrateurRepository;
use App\Service\InscriptionService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Validator\Exception\ValidationFailedException;

#[AsCommand(
    name: 'app:create-admin',
    description: 'Crée le premier compte administrateur, s\'il n\'en existe aucun',
    aliases: ['app:init-admin'],
)]
final readonly class CreateAdminCommand
{
    private const string EMAIL_PAR_DEFAUT = 'admin@mediconnect.com';

    public function __construct(
        private AdministrateurRepository $administrateurs,
        private InscriptionService $inscriptions,
        #[Autowire(env: 'default::ADMIN_EMAIL')]
        private ?string $email,
        #[Autowire(env: 'default::ADMIN_PASSWORD')]
        #[\SensitiveParameter]
        private ?string $motDePasse,
    ) {
    }

    public function __invoke(InputInterface $input, SymfonyStyle $io): int
    {
        if ($this->administrateurs->count() > 0) {
            $io->info('Un compte administrateur existe déjà : il est conservé tel quel.');

            return Command::SUCCESS;
        }

        if (!$input->isInteractive() && null === $this->motDePasse) {
            $io->warning('Aucun administrateur : définissez ADMIN_PASSWORD ou lancez « php bin/console app:create-admin ».');

            return Command::SUCCESS;
        }

        $administrateur = $this->decrire($io);
        $motDePasse = $input->isInteractive() ? $io->askHidden('Mot de passe') : $this->motDePasse;

        if ($input->isInteractive() && $motDePasse !== $io->askHidden('Confirmer le mot de passe')) {
            $io->error('Les mots de passe ne correspondent pas.');

            return Command::FAILURE;
        }

        try {
            $this->inscriptions->inscrire($administrateur, (string) $motDePasse);
        } catch (ValidationFailedException $exception) {
            foreach ($exception->getViolations() as $erreur) {
                $io->error((string) $erreur->getMessage());
            }

            return Command::FAILURE;
        } catch (RegleMetierException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(\sprintf('Compte administrateur créé : %s', $administrateur->getEmail()));

        return Command::SUCCESS;
    }

    private function decrire(SymfonyStyle $io): Administrateur
    {
        return new Administrateur()
            ->setEmail($io->ask('Email', $this->email ?? self::EMAIL_PAR_DEFAUT))
            ->setNom($io->ask('Nom', 'Admin'))
            ->setPrenom($io->ask('Prénom', 'Principal'))
            ->setTelephone($io->ask('Téléphone', '+21620000000'))
            ->setDateNaissance(new \DateTimeImmutable('1990-01-01'));
    }
}
