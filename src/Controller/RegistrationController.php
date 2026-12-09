<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\RegistrationFormType;
use App\Security\EmailVerifier;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use SymfonyCasts\Bundle\VerifyEmail\Exception\VerifyEmailExceptionInterface;

class RegistrationController extends AbstractController
{
    /** Minimum delay between two confirmation emails asked by the same session. */
    private const RESEND_DELAY = 60;

    public function __construct(
        private readonly EmailVerifier $emailVerifier,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/register', name: 'register')]
    public function register(Request $request, UserPasswordHasherInterface $passwordHasher): Response
    {
        $user = new User();
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword($passwordHasher->hashPassword($user, $form->get('plainPassword')->getData()));
            $this->em->persist($user);
            $this->em->flush();

            $this->addFlash('success', sprintf('Bienvenue %s %s. Votre compte à été créé', $user->firstName, $user->name));
            if ($this->emailVerifier->sendConfirmation($user)) {
                $this->addFlash('info', sprintf('Un e-mail de confirmation a été envoyé à %s.', $user->email));
            }

            return $this->redirectToRoute('homepage');
        }

        return $this->render('registration/register.html.twig', [
            'registrationForm' => $form->createView(),
        ]);
    }

    /** Link from the confirmation email; works logged in or not. */
    #[Route('/verify/email', name: EmailVerifier::ROUTE)]
    public function verifyUserEmail(Request $request): Response
    {
        $user = $this->em->find(User::class, $request->query->getInt('id'));
        if (!$user instanceof User) {
            $this->addFlash('danger', 'Ce lien de confirmation est invalide.');

            return $this->redirectToRoute('homepage');
        }
        if ($user->isVerified) {
            $this->addFlash('info', 'Ton adresse e-mail est déjà confirmée.');

            return $this->redirectToRoute('homepage');
        }

        try {
            $this->emailVerifier->confirm($request, $user);
        } catch (VerifyEmailExceptionInterface) {
            $this->addFlash('danger', 'Ce lien de confirmation est invalide ou a expiré. Connecte-toi pour en recevoir un nouveau.');

            return $this->redirectToRoute('homepage');
        }

        $this->addFlash('success', 'Merci, ton adresse e-mail est confirmée !');

        return $this->redirectToRoute('homepage');
    }

    #[Route('/verify/email/resend', name: 'verify_email_resend', methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function resend(Request $request): Response
    {
        $user = $this->getUser();
        assert($user instanceof User);
        $back = $this->redirect($this->safeReferer($request));

        if (!$this->isCsrfTokenValid('verify-email-resend', $request->getPayload()->getString('_token'))) {
            $this->addFlash('danger', 'La demande a expiré, réessaie.');

            return $back;
        }
        if ($user->isVerified) {
            return $back;
        }

        $session = $request->getSession();
        $last = (int) $session->get('verify_email_sent_at', 0);
        if (time() - $last < self::RESEND_DELAY) {
            $this->addFlash('warning', 'Un e-mail vient d\'être envoyé. Patiente une minute avant d\'en demander un autre.');

            return $back;
        }

        if ($this->emailVerifier->sendConfirmation($user)) {
            $session->set('verify_email_sent_at', time());
            $this->addFlash('success', sprintf('Nouvel e-mail de confirmation envoyé à %s.', $user->email));
        } else {
            $this->addFlash('danger', 'L\'e-mail n\'a pas pu être envoyé. Réessaie plus tard.');
        }

        return $back;
    }

    /** Back to the page the user came from, on this site only. */
    private function safeReferer(Request $request): string
    {
        $referer = (string) $request->headers->get('referer');
        if ($referer !== '' && str_starts_with($referer, $request->getSchemeAndHttpHost() . '/')) {
            return $referer;
        }

        return $this->generateUrl('homepage');
    }
}
