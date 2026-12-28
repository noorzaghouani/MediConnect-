<?php

namespace App\Service;

use App\Entity\Administrateur;
use App\Entity\Medecin;
use App\Entity\RendezVous;
use App\Entity\Speciality;
use App\Entity\User;
use App\Exception\RegleMetierException;
use App\Repository\AdministrateurRepository;
use App\Repository\RendezVousRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final readonly class CompteService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private RendezVousRepository $rendezVous,
        private AdministrateurRepository $administrateurs,
        private DiplomeStorage $diplomes,
        private NotificationService $notifications,
        private LoggerInterface $auditLogger,
    ) {
    }

    public function valider(Medecin $medecin, Speciality $specialite): void
    {
        $medecin->setSpecialite($specialite);
        $medecin->setEstVerifie(true);
        $this->entityManager->flush();
        $this->auditLogger->info('Médecin validé', ['medecin' => $medecin->getId()]);
        $this->notifications->validation($medecin);
    }

    public function refuser(Medecin $medecin): void
    {
        if ($medecin->isEstVerifie()) {
            throw new RegleMetierException('Ce médecin est déjà validé : désactivez son compte au lieu de le refuser.');
        }

        $id = $medecin->getId();
        $diplome = $medecin->getDiplome();
        $this->entityManager->remove($medecin);
        $this->entityManager->flush();

        if (null !== $diplome) {
            $this->diplomes->supprimer($diplome);
        }
        $this->auditLogger->info('Demande de médecin refusée', ['medecin' => $id]);
    }

    public function desactiver(User $compte): int
    {
        if ($compte instanceof Administrateur && $this->administrateurs->count(['actif' => true]) < 2) {
            throw new RegleMetierException('Le dernier administrateur actif ne peut pas être désactivé.');
        }

        $actifs = $this->rendezVous->findActifsAVenir($compte);
        $annules = array_map(static fn (RendezVous $rendezVous): RendezVous => clone $rendezVous, $actifs);
        foreach ($actifs as $rendezVous) {
            $rendezVous->annuler();
        }

        $compte->setActif(false);
        $this->entityManager->flush();
        $this->auditLogger->info('Compte désactivé', ['compte' => $compte->getId(), 'rendez_vous_annules' => \count($annules)]);
        foreach ($annules as $rendezVous) {
            $this->notifications->annulation($rendezVous, $compte);
        }

        return \count($annules);
    }

    public function reactiver(User $compte): void
    {
        $compte->setActif(true);
        $this->entityManager->flush();
        $this->auditLogger->info('Compte réactivé', ['compte' => $compte->getId()]);
    }
}
