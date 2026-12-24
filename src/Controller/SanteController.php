<?php

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SanteController extends AbstractController
{
    #[Route('/health', name: 'app_health', methods: ['GET'])]
    public function __invoke(Connection $connexion, LoggerInterface $logger): JsonResponse
    {
        try {
            $connexion->executeQuery('SELECT 1');
        } catch (\Throwable $exception) {
            $logger->error('Base de données injoignable', ['exception' => $exception]);

            return $this->json(['status' => 'error'], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        return $this->json(['status' => 'ok']);
    }
}
