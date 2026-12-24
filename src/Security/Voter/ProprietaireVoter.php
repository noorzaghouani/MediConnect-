<?php

namespace App\Security\Voter;

use App\Entity\Disponibilite;
use App\Entity\DocumentMedical;
use App\Entity\Medecin;
use App\Entity\Ordonnance;
use App\Entity\Patient;
use App\Entity\RendezVous;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class ProprietaireVoter extends Voter
{
    public const string PROPRIETAIRE = 'PROPRIETAIRE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::PROPRIETAIRE === $attribute
            && ($subject instanceof Disponibilite || $subject instanceof Ordonnance || $subject instanceof RendezVous || $subject instanceof DocumentMedical);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $utilisateur = $token->getUser();

        return match (true) {
            $utilisateur instanceof Medecin => !$subject instanceof DocumentMedical && $subject->getMedecin() === $utilisateur,
            $utilisateur instanceof Patient => ($subject instanceof RendezVous || $subject instanceof DocumentMedical) && $subject->getPatient() === $utilisateur,
            default => false,
        };
    }
}
