<?php

namespace App\Service;

use Symfony\Component\Translation\TranslatableMessage;
use App\Entity\Medecin;
use App\Entity\Patient;
use App\Entity\RendezVous;
use App\Entity\User;
use App\Enum\StatutRendezVous;
use App\Security\LienParEmail;

final readonly class NotificationService
{
    private const string EMPECHEMENT = 'Un empêchement ? Annulez ou déplacez ce rendez-vous dans votre espace.';

    public function __construct(
        private Courrier $courrier,
        private LienParEmail $liens,
    ) {
    }

    public function confirmation(RendezVous $rendezVous): bool
    {
        return $this->prevenirLePatient($rendezVous, 'Rendez-vous confirmé', '%s vous attend :', self::EMPECHEMENT);
    }

    public function rappel(RendezVous $rendezVous): bool
    {
        return $this->prevenirLePatient($rendezVous, 'Rappel de votre rendez-vous', '%s vous attend :', self::EMPECHEMENT);
    }

    public function annulation(RendezVous $rendezVous, User $auteur): bool
    {
        return $auteur === $rendezVous->getMedecin()
            ? $this->prevenirLePatient($rendezVous, 'Rendez-vous annulé', '%s ne peut pas vous recevoir :', 'Vous pouvez choisir un autre créneau dans votre espace.')
            : $this->prevenirLeMedecin($rendezVous, 'Rendez-vous annulé', 'Le rendez-vous avec %s est annulé :', 'Ce créneau est de nouveau libre.');
    }

    public function deplacement(RendezVous $avant, RendezVous $apres): bool
    {
        return $this->prevenirLeMedecin($avant, 'Rendez-vous déplacé', 'Le rendez-vous avec %s est déplacé :', 'Cette nouvelle date attend votre confirmation.', [
            'ancienneDate' => $avant->getDateHeure(),
            'date' => $apres->getDateHeure(),
        ]);
    }

    public function validation(Medecin $medecin): bool
    {
        return $this->courrier->envoyer($medecin->getUserIdentifier(), 'Votre compte médecin est validé', 'compte_valide', [
            'lien' => $this->liens->vers('app_login'),
        ], $medecin->getLangue());
    }

    private function prevenirLePatient(RendezVous $rendezVous, string $objet, string $texte, string $suite): bool
    {
        return $this->courrier->envoyer($rendezVous->getPatient()->getUserIdentifier(), $objet, 'rendez_vous', [
            'texte' => new TranslatableMessage($texte, ['%s' => $rendezVous->getMedecin()->getTitre()]),
            'date' => $rendezVous->getDateHeure(),
            'suite' => $suite,
            'lien' => $this->liens->vers('app_patient_dashboard'),
        ], $rendezVous->getPatient()->getLangue());
    }

    private function prevenirLeMedecin(RendezVous $rendezVous, string $objet, string $texte, string $suite, array $dates = []): bool
    {
        if (StatutRendezVous::Confirme !== $rendezVous->getStatut()) {
            return false;
        }

        return $this->courrier->envoyer($rendezVous->getMedecin()->getUserIdentifier(), $objet, 'rendez_vous', $dates + [
            'texte' => new TranslatableMessage($texte, ['%s' => self::initiales($rendezVous->getPatient())]),
            'date' => $rendezVous->getDateHeure(),
            'suite' => $suite,
            'lien' => $this->liens->vers('app_medecin_dashboard'),
        ], $rendezVous->getMedecin()->getLangue());
    }

    private static function initiales(Patient $patient): string
    {
        return implode(' ', array_map(
            static fn (?string $nom): string => mb_strtoupper(mb_substr((string) $nom, 0, 1)).'.',
            [$patient->getPrenom(), $patient->getNom()],
        ));
    }
}
