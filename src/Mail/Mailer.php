<?php

namespace App\Mail;

use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;

/**
 * Sends the site's emails. A delivery failure is logged and reported as false
 * instead of breaking the page that triggered it (sign-up, password reset…).
 */
final class Mailer
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function send(TemplatedEmail $email): bool
    {
        try {
            $this->mailer->send($email);

            return true;
        } catch (TransportExceptionInterface $e) {
            $this->logger->error('Email "{subject}" could not be sent: {message}', [
                'subject' => $email->getSubject(),
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
