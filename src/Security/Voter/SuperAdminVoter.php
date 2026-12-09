<?php

namespace App\Security\Voter;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Super administrators (#49) may edit any animal and organisation and read any
 * adoption request. Moving a request through its steps stays the association's
 * business: ADOPTION_REQUEST_MANAGE is not granted here.
 *
 * @extends Voter<string, mixed>
 */
final class SuperAdminVoter extends Voter
{
    private const ATTRIBUTES = [
        AnimalVoter::MANAGE,
        OrganisationVoter::EDIT,
        AdoptionRequestVoter::VIEW,
    ];

    protected function supports(string $attribute, mixed $subject): bool
    {
        return in_array($attribute, self::ATTRIBUTES, true);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $user = $token->getUser();

        return $user instanceof User && $user->enabled && in_array(User::ROLE_SUPER_ADMIN, $token->getRoleNames(), true);
    }
}
