<?php

namespace App\Security\Voter;

use App\Entity\Medecin;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class MedecinVerifieVoter extends Voter
{
    public const string MEDECIN_VERIFIE = 'MEDECIN_VERIFIE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::MEDECIN_VERIFIE === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $utilisateur = $token->getUser();

        return $utilisateur instanceof Medecin && $utilisateur->isEstVerifie();
    }
}
