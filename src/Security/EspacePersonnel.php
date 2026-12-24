<?php

namespace App\Security;

use App\Entity\Administrateur;
use App\Entity\Medecin;
use App\Entity\Patient;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final readonly class EspacePersonnel
{
    public function __construct(private UrlGeneratorInterface $urlGenerator)
    {
    }

    public function nomDe(?UserInterface $utilisateur): ?string
    {
        return match (true) {
            $utilisateur instanceof Administrateur => 'admin',
            $utilisateur instanceof Medecin => 'medecin',
            $utilisateur instanceof Patient => 'patient',
            default => null,
        };
    }

    public function urlDe(?UserInterface $utilisateur): string
    {
        return $this->urlGenerator->generate(match ($this->nomDe($utilisateur)) {
            'admin' => 'app_admin_dashboard',
            'medecin' => 'app_medecin_dashboard',
            'patient' => 'app_patient_dashboard',
            default => 'app_home',
        });
    }
}
