<?php

namespace App\Security\Voter;

use App\Entity\Animal\Animal;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * An animal can be managed (edited, deleted, see its adoption requests) by its
 * owner: the members of its organisation, or the private person who posted it.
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
        $organisation = $animal->getOrganisation();

        // One owner (#11): an association's animal is managed by its current members only;
        // the member who published it ("bénévole référent") loses access when they leave.
        if ($organisation !== null) {
            return $organisation === $user->getOrganisation();
        }

        return $animal->getManager() === $user;
    }
}
