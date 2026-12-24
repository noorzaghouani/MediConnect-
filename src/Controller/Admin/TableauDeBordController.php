<?php

namespace App\Controller\Admin;

use App\Service\StatistiquesService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class TableauDeBordController extends AbstractController
{
    #[Route('/admin/dashboard', name: 'app_admin_dashboard', methods: ['GET'])]
    public function __invoke(StatistiquesService $statistiques): Response
    {
        return $this->render('admin/dashboard.html.twig', ['statistiques' => $statistiques->tableauDeBord()]);
    }
}
