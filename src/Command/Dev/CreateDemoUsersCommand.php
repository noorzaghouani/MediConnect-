<?php

namespace App\Command\Dev;

use App\Entity\Administrateur;
use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\User;
use App\Enum\Genre;
use App\Repository\SpecialityRepository;
use App\Repository\UserRepository;
use App\Service\InscriptionService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'dev')]
#[AsCommand(
    name: 'app:create-demo-users',
    description: 'Crée un administrateur, un médecin vérifié et un patient de démonstration',
)]
final readonly class CreateDemoUsersCommand
{
    public function __construct(
        private UserRepository $utilisateurs,
        private SpecialityRepository $specialites,
        private InscriptionService $inscriptions,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $specialite = $this->specialites->findOneBy(['nom' => 'Médecine générale']);
        if (null === $specialite) {
            $io->error('Lancez d\'abord « php bin/console app:load-specialities ».');

            return Command::FAILURE;
        }

        $motDePasse = 'Demo-'.bin2hex(random_bytes(6)).'!';
        $crees = [];

        foreach ([
            $this->decrire(new Administrateur(), 'admin@mediconnect.com', 'Admin', 'System'),
            $this->decrire(new Medecin()->setSpecialite($specialite)->setEstVerifie(true), 'medecin@mediconnect.com', 'House', 'Gregory'),
            $this->decrire(new Patient(), 'patient@mediconnect.com', 'Demo', 'Patient'),
        ] as $compte) {
            if (null === $this->utilisateurs->findOneBy(['email' => $compte->getEmail()])) {
                $this->inscriptions->inscrire($compte, $motDePasse);
                $crees[] = [$compte->getEmail(), $motDePasse];
            }
        }

        if ([] === $crees) {
            $io->info('Les comptes de démonstration existent déjà.');
        } else {
            $io->table(['Email', 'Mot de passe (affiché une seule fois)'], $crees);
        }

        return Command::SUCCESS;
    }

    private function decrire(User $compte, string $email, string $nom, string $prenom): User
    {
        return $compte
            ->setEmail($email)
            ->setNom($nom)
            ->setPrenom($prenom)
            ->setTelephone('+21620123456')
            ->setGenre(Genre::Homme)
            ->setDateNaissance(new \DateTimeImmutable('1980-01-01'));
    }
}
