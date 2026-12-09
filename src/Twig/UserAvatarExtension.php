<?php

namespace App\Twig;

use App\Controller\UserController;
use App\Entity\User;
use Symfony\Component\Asset\Packages;
use Twig\Attribute\AsTwigFunction;

/**
 * user_avatar(user): URL of the profile photo, or null to show the initials
 * (components/avatar.html.twig).
 */
final class UserAvatarExtension
{
    public function __construct(private readonly Packages $assets)
    {
    }

    #[AsTwigFunction('user_avatar')]
    public function avatar(?User $user): ?string
    {
        if ($user?->avatar === null || $user->avatar === '') {
            return null;
        }

        return $this->assets->getUrl('/upload/' . UserController::AVATAR_DIR . '/' . $user->avatar);
    }
}
