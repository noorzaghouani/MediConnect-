<?php

namespace App\Controller\Api;

use App\Entity\Disponibilite;
use App\Entity\Medecin;
use App\Repository\DisponibiliteRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

class CreneauController extends AbstractController
{
    #[Route('/api/medecin/{id:medecin<\d+>}/disponibilites', name: 'api_medecin_disponibilites', methods: ['GET'])]
    public function __invoke(
        Medecin $medecin,
        DisponibiliteRepository $disponibilites,
        #[MapQueryParameter(options: ['min_range' => 1])] ?int $deplacer = null,
    ): JsonResponse {
        if (!$medecin->peutRecevoir()) {
            return $this->json(['error' => 'Médecin non disponible'], Response::HTTP_FORBIDDEN);
        }

        return $this->json(array_map(
            fn (Disponibilite $creneau): array => [
                'id' => $creneau->getId(),
                'start' => $creneau->getDateDebut()->format('Y-m-d H:i'),
                'end' => $creneau->getDateFin()->format('Y-m-d H:i'),
                'display_date' => $creneau->getDateDebut()->format('d/m/Y'),
                'display_time' => $creneau->getDateDebut()->format('H:i').' - '.$creneau->getDateFin()->format('H:i'),
                'reservation' => null === $deplacer
                    ? $this->generateUrl('app_patient_book_appointment', ['id' => $creneau->getId()])
                    : $this->generateUrl('app_patient_move_appointment', ['id' => $deplacer, 'creneau' => $creneau->getId()]),
            ],
            $disponibilites->findReservables($medecin),
        ));
    }
}
