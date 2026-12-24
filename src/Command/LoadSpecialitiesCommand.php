<?php

namespace App\Command;

use App\Entity\Speciality;
use App\Repository\SpecialityRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:load-specialities',
    description: 'Ajoute à la base les spécialités médicales qui n\'y sont pas encore',
)]
final readonly class LoadSpecialitiesCommand
{
    private const array SPECIALITES = [
        'Allergologie' => 'Étude des allergies et de leurs traitements.',
        'Anesthésiologie' => "Gestion de l'anesthésie et de la douleur.",
        'Cardiologie' => 'Maladies du cœur et des vaisseaux sanguins.',
        'Chirurgie générale' => "Opérations chirurgicales sur l'abdomen, les seins, etc.",
        'Dermatologie' => 'Maladies de la peau, des ongles et des cheveux.',
        'Endocrinologie' => 'Troubles hormonaux et maladies métaboliques.',
        'Gastro-entérologie' => 'Maladies du système digestif.',
        'Gériatrie' => 'Médecine des personnes âgées.',
        'Gynécologie' => "Santé de l'appareil reproducteur féminin.",
        'Hématologie' => 'Maladies du sang.',
        'Infectiologie' => 'Maladies infectieuses et tropicales.',
        'Médecine générale' => 'Soins de santé primaires et suivi global.',
        'Médecine interne' => 'Maladies systémiques et complexes.',
        'Néphrologie' => 'Maladies des reins.',
        'Neurologie' => 'Maladies du système nerveux.',
        'Oncologie' => 'Diagnostic et traitement des cancers.',
        'Ophtalmologie' => 'Maladies des yeux et de la vision.',
        'Orthopédie' => "Maladies de l'appareil locomoteur (os, articulations).",
        'Oto-rhino-laryngologie (ORL)' => 'Oreilles, nez et gorge.',
        'Pédiatrie' => 'Médecine des enfants et adolescents.',
        'Pneumologie' => 'Maladies des poumons et des voies respiratoires.',
        'Psychiatrie' => 'Troubles mentaux et comportementaux.',
        'Radiologie' => 'Imagerie médicale (rayons X, IRM, etc.).',
        'Rhumatologie' => 'Maladies des os, articulations et muscles.',
        'Urologie' => 'Appareil urinaire et appareil reproducteur masculin.',
    ];

    public function __construct(
        private SpecialityRepository $specialites,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $existantes = array_map(
            static fn (Speciality $specialite): string => (string) $specialite->getNom(),
            $this->specialites->findAll(),
        );
        $nouvelles = array_diff_key(self::SPECIALITES, array_flip($existantes));

        foreach ($nouvelles as $nom => $description) {
            $this->entityManager->persist(new Speciality()->setNom($nom)->setDescription($description));
        }
        $this->entityManager->flush();

        $io->success(\sprintf('%d spécialité(s) ajoutée(s).', \count($nouvelles)));

        return Command::SUCCESS;
    }
}
