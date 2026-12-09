<?php

namespace App\Security;

use App\Entity\User;
use App\Mail\Mailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mime\Address;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;
use SymfonyCasts\Bundle\VerifyEmail\VerifyEmailHelperInterface;

/**
 * Email address confirmation: a signed link, valid for a limited time, sent at
 * sign-up and on demand. The link carries the user id so it works even when
 * opened logged out (another browser, the phone's mail app…).
 */
final class EmailVerifier
{
    public const ROUTE = 'verify_email';

    public function __construct(
        private readonly VerifyEmailHelperInterface $helper,
        private readonly Mailer $mailer,
        private readonly EntityManagerInterface $em,
    ) {
    }

    public function sendConfirmation(User $user): bool
    {
        $signature = $this->helper->generateSignature(
            self::ROUTE,
            (string) $user->getId(),
            $user->email,
            ['id' => $user->getId()],
        );

        return $this->mailer->send((new TemplatedEmail())
            ->to(new Address($user->email, trim($user->firstName . ' ' . $user->name)))
            ->subject('Confirme ton adresse e-mail')
            ->htmlTemplate('emails/confirm_email.html.twig')
            ->context([
                'user' => $user,
                'signedUrl' => $signature->getSignedUrl(),
                'expiresAtMessageKey' => $signature->getExpirationMessageKey(),
                'expiresAtMessageData' => $signature->getExpirationMessageData(),
            ]));
    }

    /** @throws VerifyEmailExceptionInterface invalid, tampered or expired link */
    public function confirm(Request $request, User $user): void
    {
        $this->helper->validateEmailConfirmationFromRequest($request, (string) $user->getId(), $user->email);

        $user->setIsVerified(true);
        $this->em->flush();
    }
}
