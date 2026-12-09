<?php

namespace App\EventSubscriber;

use App\Admin\AdminAudit;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Http\Event\SwitchUserEvent;
use Symfony\Component\Security\Http\SecurityEvents;

/** "Se connecter en tant que" and its end go to the back-office log. */
final class ImpersonationAuditSubscriber
{
    public function __construct(
        private readonly AdminAudit $audit,
        private readonly EntityManagerInterface $em,
        private readonly TokenStorageInterface $tokens,
    ) {
    }

    #[AsEventListener(SecurityEvents::SWITCH_USER)]
    public function onSwitchUser(SwitchUserEvent $event): void
    {
        $token = $event->getToken();
        if ($token instanceof SwitchUserToken) {
            $admin = $token->getOriginalToken()->getUser();
            $target = $event->getTargetUser();
            $action = 'user.login-as';
        } else {
            // Back to the administrator's own account; the token is still the impersonated one.
            $admin = $event->getTargetUser();
            $target = $this->tokens->getToken()?->getUser();
            $action = 'user.login-as.exit';
        }
        if (!$admin instanceof User) {
            return;
        }

        $this->audit->log($admin, $action, $target instanceof User
            ? sprintf('Utilisateur %s (#%d)', $target->email, $target->getId())
            : 'Utilisateur inconnu');
        $this->em->flush();
    }
}
