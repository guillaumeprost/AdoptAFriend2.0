<?php

namespace App\EventSubscriber;

use App\Entity\User;
use App\Security\UserChecker;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The user checker only runs at login: an account disabled while its owner is
 * logged in is logged out on their next request (#49).
 */
final class DisabledUserSubscriber
{
    public function __construct(
        private readonly Security $security,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    // After the firewall (priority 8), so the user is known.
    #[AsEventListener(priority: 7)]
    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User || $user->enabled) {
            return;
        }

        $this->security->logout(false);
        $request = $event->getRequest();
        $session = $request->hasSession() ? $request->getSession() : null;
        if ($session instanceof FlashBagAwareSessionInterface) {
            $session->getFlashBag()->add('danger', UserChecker::DISABLED_MESSAGE);
        }
        $event->setResponse(new RedirectResponse($this->urls->generate('login')));
    }
}
