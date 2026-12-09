<?php

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Disabled accounts (#49) cannot log in. */
final class UserChecker implements UserCheckerInterface
{
    public const DISABLED_MESSAGE = 'Ce compte a été désactivé. Contacte l\'équipe Adopt a Friend si tu penses que c\'est une erreur.';

    public function checkPreAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
        if ($user instanceof User && !$user->enabled) {
            throw new CustomUserMessageAccountStatusException(self::DISABLED_MESSAGE);
        }
    }

    public function checkPostAuth(UserInterface $user, ?TokenInterface $token = null): void
    {
    }
}
