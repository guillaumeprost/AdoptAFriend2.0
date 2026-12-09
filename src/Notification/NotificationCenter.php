<?php

namespace App\Notification;

use App\Entity\Notification\Notification;
use App\Entity\User;
use App\Mail\Mailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Sends a notification: stored for the bell (in the caller's flush), and
 * emailed to recipients who keep email notifications on.
 */
final class NotificationCenter
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Mailer $mailer,
        private readonly UrlGeneratorInterface $urls,
    ) {
    }

    /**
     * @param iterable<User>       $recipients the actor is skipped, and each user notified once
     * @param array<string, mixed> $parameters of $route
     */
    public function notify(
        iterable $recipients,
        string $title,
        string $route,
        array $parameters = [],
        ?string $body = null,
        ?User $actor = null,
    ): void {
        $seen = [];
        foreach ($recipients as $recipient) {
            $key = spl_object_id($recipient);
            if ($recipient === $actor || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;

            $this->em->persist(new Notification(
                $recipient,
                $title,
                $this->urls->generate($route, $parameters),
                $body,
            ));

            if ($recipient->emailNotifications) {
                $this->mailer->send((new TemplatedEmail())
                    ->to(new Address($recipient->email, trim($recipient->firstName . ' ' . $recipient->name)))
                    ->subject($title)
                    ->htmlTemplate('emails/notification.html.twig')
                    ->context([
                        'user' => $recipient,
                        'title' => $title,
                        'body' => $body,
                        'url' => $this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL),
                    ]));
            }
        }
    }
}
