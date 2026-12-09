<?php

namespace App\Security;

use App\Entity\User;
use App\Mail\Mailer;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Mime\Address;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/** Emails a password reset link (asked by the user, or by an administrator). */
final class PasswordResetMailer
{
    public function __construct(
        private readonly ResetPasswordHelperInterface $helper,
        private readonly Mailer $mailer,
    ) {
    }

    /** @throws ResetPasswordExceptionInterface e.g. a link was already sent less than 15 minutes ago */
    public function send(User $user): bool
    {
        $resetToken = $this->helper->generateResetToken($user);

        return $this->mailer->send((new TemplatedEmail())
            ->to(new Address($user->email, trim($user->firstName . ' ' . $user->name)))
            ->subject('Réinitialise ton mot de passe')
            ->htmlTemplate('emails/reset_password.html.twig')
            ->context(['user' => $user, 'resetToken' => $resetToken]));
    }
}
