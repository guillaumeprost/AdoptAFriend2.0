<?php

namespace App\Twig;

use App\Entity\User;
use App\Repository\NotificationRepository;
use Symfony\Bundle\SecurityBundle\Security;
use Twig\Attribute\AsTwigFunction;

/** unread_notifications(): the bell's badge in the menu. */
final class NotificationExtension
{
    public function __construct(
        private readonly NotificationRepository $notifications,
        private readonly Security $security,
    ) {
    }

    #[AsTwigFunction('unread_notifications')]
    public function unreadNotifications(): int
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $this->notifications->countUnread($user) : 0;
    }
}
