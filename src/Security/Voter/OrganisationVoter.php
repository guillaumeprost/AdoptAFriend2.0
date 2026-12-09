<?php

namespace App\Security\Voter;

use App\Entity\Organisation;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Roles in an organisation (#32): its members (any role) see its team;
 * only its administrators edit its page, decide on join requests and manage the team.
 * Animals and adoption requests are open to every member (AnimalVoter).
 *
 * @extends Voter<string, Organisation>
 */
final class OrganisationVoter extends Voter
{
    public const EDIT = 'ORGANISATION_EDIT';
    public const MEMBER = 'ORGANISATION_MEMBER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, [self::EDIT, self::MEMBER], true) && $subject instanceof Organisation;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || $user->getOrganisation() !== $subject) {
            return false;
        }

        return $attribute === self::MEMBER || $user->isAdminOf($subject);
    }
}
