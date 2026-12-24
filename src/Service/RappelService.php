<?php

namespace App\Service;

use App\Repository\RendezVousRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class RappelService
{
    public function __construct(
        private RendezVousRepository $rendezVous,
        private NotificationService $notifications,
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function envoyer(): int
    {
        $envoyes = 0;
        foreach ($this->rendezVous->findARappeler() as $rendezVous) {
            if ($this->notifications->rappel($rendezVous)) {
                $rendezVous->noterLeRappel();
                $this->entityManager->flush();
                ++$envoyes;
            }
        }

        return $envoyes;
    }
}
