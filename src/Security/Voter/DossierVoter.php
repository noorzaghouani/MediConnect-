<?php

namespace App\Security\Voter;

use App\Entity\DocumentMedical;
use App\Entity\Medecin;
use App\Entity\Patient;
use App\Repository\RendezVousRepository;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class DossierVoter extends Voter
{
    public const string CONSULTER_DOSSIER = 'CONSULTER_DOSSIER';

    public function __construct(private readonly RendezVousRepository $rendezVous)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::CONSULTER_DOSSIER === $attribute && ($subject instanceof Patient || $subject instanceof DocumentMedical);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $utilisateur = $token->getUser();

        $patient = $subject instanceof DocumentMedical ? $subject->getPatient() : $subject;

        return match (true) {
            $utilisateur instanceof Medecin => $this->rendezVous->estSuivi($patient, $utilisateur),
            $utilisateur instanceof Patient => $subject instanceof DocumentMedical && $patient === $utilisateur,
            default => false,
        };
    }
}
