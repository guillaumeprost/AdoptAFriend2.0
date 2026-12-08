<?php

namespace App\Security\Voter;

use App\Entity\Animal\Animal;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * An animal can be managed (edited, deleted, see its adoption requests)
 * by the user who posted it, or by any member of the organisation it belongs to.
 *
 * @extends Voter<string, Animal>
 */
final class AnimalVoter extends Voter
{
    public const MANAGE = 'ANIMAL_MANAGE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::MANAGE && $subject instanceof Animal;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && self::canManage($user, $subject);
    }

    public static function canManage(User $user, Animal $animal): bool
    {
        if ($animal->getManager() === $user) {
            return true;
        }

        $organisation = $animal->getOrganisation();

        // Both sides must have a real organisation: null === null must not grant access.
        return $organisation !== null && $organisation === $user->getOrganisation();
    }
}
