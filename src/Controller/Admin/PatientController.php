<?php

namespace App\Controller\Admin;

use App\Repository\PatientRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapQueryParameter;
use Symfony\Component\Routing\Attribute\Route;

class PatientController extends AbstractController
{
    #[Route('/admin/patients', name: 'app_admin_patients', methods: ['GET'])]
    public function liste(
        PatientRepository $patients,
        #[MapQueryParameter] string $q = '',
        #[MapQueryParameter] int $page = 1,
    ): Response {
        return $this->render('admin/patients.html.twig', [
            'page' => $patients->rechercher($q, $page),
            'recherche' => $q,
        ]);
    }
}
