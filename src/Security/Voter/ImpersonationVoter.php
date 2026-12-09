<?php

namespace App\Security\Voter;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * "Se connecter en tant que": a super administrator may use the site as another
 * user, to see what they see. Not as another super administrator (that would
 * hand over the back-office), nor as a disabled account, nor while already
 * logged in as someone else.
 *
 * @extends Voter<string, User>
 */
final class ImpersonationVoter extends Voter
{
    public const string SWITCH = 'CAN_SWITCH_USER';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === self::SWITCH && $subject instanceof User;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $admin = $token->getUser();
        if (!$admin instanceof User || !$admin->enabled || $token instanceof SwitchUserToken
            || !in_array(User::ROLE_SUPER_ADMIN, $token->getRoleNames(), true)) {
            return false;
        }

        return $subject !== $admin && $subject->getId() !== $admin->getId() && $subject->enabled && !$subject->isSuperAdmin();
    }
}
