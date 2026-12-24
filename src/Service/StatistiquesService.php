<?php

namespace App\Service;

use App\Repository\ConsultationRepository;
use App\Repository\MedecinRepository;
use App\Repository\PatientRepository;

final readonly class StatistiquesService
{
    private const int JOURS_AFFICHES = 7;

    public function __construct(
        private MedecinRepository $medecins,
        private PatientRepository $patients,
        private ConsultationRepository $consultations,
    ) {
    }

    public function tableauDeBord(): array
    {
        $parJour = $this->consultationsParJour();

        return [
            'medecins' => $this->medecins->count(['adresseConfirmee' => true]),
            'patients' => $this->patients->count(['adresseConfirmee' => true]),
            'consultations' => $this->consultations->count(),
            'consultationsDuJour' => $parJour[array_key_last($parJour)],
            'parSpecialite' => $this->medecins->compterParSpecialite(),
            'parJour' => $parJour,
        ];
    }

    private function consultationsParJour(): array
    {
        $premierJour = new \DateTimeImmutable(\sprintf('today -%d days', self::JOURS_AFFICHES - 1));
        $total = $this->consultations->compterParJour($premierJour);

        $jours = [];
        for ($i = 0; $i < self::JOURS_AFFICHES; ++$i) {
            $jour = $premierJour->modify("+$i days")->format('Y-m-d');
            $jours[$jour] = $total[$jour] ?? 0;
        }

        return $jours;
    }
}
