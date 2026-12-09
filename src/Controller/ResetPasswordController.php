<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\Security\ChangePasswordFormType;
use App\Form\Security\ResetPasswordRequestFormType;
use App\Mail\Mailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use SymfonyCasts\Bundle\ResetPassword\Controller\ResetPasswordControllerTrait;
use SymfonyCasts\Bundle\ResetPassword\Exception\ResetPasswordExceptionInterface;
use SymfonyCasts\Bundle\ResetPassword\ResetPasswordHelperInterface;

/**
 * "Mot de passe oublié" (#41): email → link valid one hour, single use → new
 * password. The answer never says whether an account exists for the address.
 */
#[Route('/reset-password', name: 'reset_password_')]
class ResetPasswordController extends AbstractController
{
    use ResetPasswordControllerTrait;

    public function __construct(
        private readonly ResetPasswordHelperInterface $resetPasswordHelper,
        private readonly EntityManagerInterface $em,
        private readonly Mailer $mailer,
    ) {
    }

    #[Route('', name: 'request')]
    public function request(Request $request): Response
    {
        $form = $this->createForm(ResetPasswordRequestFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            return $this->sendResetEmail((string) $form->get('email')->getData());
        }

        return $this->render('reset_password/request.html.twig', ['requestForm' => $form]);
    }

    #[Route('/check-email', name: 'check_email')]
    public function checkEmail(): Response
    {
        return $this->render('reset_password/check_email.html.twig');
    }

    #[Route('/reset/{token}', name: 'reset')]
    public function reset(Request $request, UserPasswordHasherInterface $passwordHasher, ?string $token = null): Response
    {
        if ($token !== null) {
            // Keep the token out of the URL (browser history, Referer header).
            $this->storeTokenInSession($token);

            return $this->redirectToRoute('reset_password_reset');
        }

        $token = $this->getTokenFromSession();
        if ($token === null) {
            throw $this->createNotFoundException('Aucun lien de réinitialisation en cours.');
        }

        try {
            $user = $this->resetPasswordHelper->validateTokenAndFetchUser($token);
        } catch (ResetPasswordExceptionInterface) {
            $this->addFlash('danger', 'Ce lien de réinitialisation est invalide, a déjà servi ou a expiré. Demande-en un nouveau.');

            return $this->redirectToRoute('reset_password_request');
        }
        assert($user instanceof User);

        $form = $this->createForm(ChangePasswordFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->resetPasswordHelper->removeResetRequest($token);
            $user->setPassword($passwordHasher->hashPassword($user, (string) $form->get('plainPassword')->getData()));
            // The link reached their mailbox: the address is theirs.
            $user->setIsVerified(true);
            $this->em->flush();
            $this->cleanSessionAfterReset();

            $this->addFlash('success', 'Ton mot de passe a été modifié. Tu peux te connecter.');

            return $this->redirectToRoute('login');
        }

        return $this->render('reset_password/reset.html.twig', ['resetForm' => $form]);
    }

    private function sendResetEmail(string $email): RedirectResponse
    {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => mb_strtolower(trim($email))])
            ?? $this->em->getRepository(User::class)->findOneBy(['email' => trim($email)]);

        // Same answer whether the account exists or not, and when throttled.
        if ($user instanceof User) {
            try {
                $resetToken = $this->resetPasswordHelper->generateResetToken($user);
                $this->mailer->send((new TemplatedEmail())
                    ->to(new Address($user->email, trim($user->firstName . ' ' . $user->name)))
                    ->subject('Réinitialise ton mot de passe')
                    ->htmlTemplate('emails/reset_password.html.twig')
                    ->context(['user' => $user, 'resetToken' => $resetToken]));
            } catch (ResetPasswordExceptionInterface) {
                // Too many requests: say nothing more.
            }
        }

        return $this->redirectToRoute('reset_password_check_email');
    }
}
