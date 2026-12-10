<?php

namespace App\Controller;

use App\Entity\Membership\MembershipRequest;
use App\Entity\Membership\OrganisationInvitation;
use App\Entity\Organisation;
use App\Entity\OrganisationRole;
use App\Entity\User;
use App\Form\Type\Membership\MembershipApplicationType;
use App\Repository\MembershipRequestRepository;
use App\Repository\OrganisationInvitationRepository;
use App\Security\Voter\OrganisationVoter;
use App\Service\OrganisationMembership;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/** Joining and leaving an organisation, and its team page. */
#[Route('/organisation', name: 'organisation_')]
class MembershipController extends AbstractController
{
    public const CSRF_ID = 'membership';

    public function __construct(private readonly OrganisationMembership $membership)
    {
    }

    /**
     * The application page (#111): a verified account, a few required questions and
     * the volunteer's commitment, instead of a one-click request from the public page.
     */
    #[Route('/{id}/rejoindre', name: 'join', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function join(Organisation $organisation, Request $request, #[CurrentUser] User $user, MembershipRequestRepository $requests): Response
    {
        if ($user->getOrganisation() !== null) {
            $this->addFlash('warning', $user->getOrganisation() === $organisation
                ? 'Tu fais déjà partie de cette association.'
                : 'Tu fais déjà partie d\'une association. Quitte-la avant d\'en rejoindre une autre.');

            return $this->redirectToRoute('organisation_display', ['id' => $organisation->getId()]);
        }
        if ($requests->findPendingOf($user, $organisation) !== null) {
            $this->addFlash('info', sprintf('Ta demande pour rejoindre %s est en cours d\'examen.', $organisation->getName()));

            return $this->redirectToRoute('organisation_display', ['id' => $organisation->getId()]);
        }

        $form = $this->createForm(MembershipApplicationType::class);
        // Closed to requests (#113): the page says so, without a form.
        if ($user->isVerified && $organisation->openToMembers) {
            $form->handleRequest($request);
        }
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array<string, string> $data */
            $data = $form->getData();
            $answers = [];
            foreach (MembershipApplicationType::QUESTIONS as $field => $label) {
                $answers[] = ['label' => $label, 'value' => trim((string) ($data[$field] ?? ''))];
            }
            try {
                $this->membership->request($user, $organisation, null, $answers);
                $this->addFlash('success', sprintf('Ta demande a été envoyée à %s. Elle sera examinée par un administrateur de l\'association.', $organisation->getName()));

                return $this->redirectToRoute('organisation_display', ['id' => $organisation->getId()]);
            } catch (\DomainException $e) {
                $this->addFlash('warning', $e->getMessage());
            }
        }

        return $this->render('organisation/join.html.twig', [
            'organisation' => $organisation,
            'form' => $form->createView(),
        ], new Response(status: $form->isSubmitted() && !$form->isValid() ? 422 : 200));
    }

    /** Joining through an invitation link (#113): a confirmation page, then the user is in the team. */
    #[Route('/invitation/{token}', name: 'invitation', requirements: ['token' => '[0-9a-f]{64}'], methods: ['GET', 'POST'])]
    public function invitation(string $token, Request $request, #[CurrentUser] User $user, OrganisationInvitationRepository $invitations): Response
    {
        $invitation = $invitations->findOneBy(['token' => $token]) ?? throw $this->createNotFoundException('Lien d\'invitation inconnu.');
        if ($request->isMethod('POST')) {
            $this->assertCsrf($request);
            try {
                $this->membership->acceptInvitation($invitation, $user);
                $this->addFlash('success', sprintf('Bienvenue dans l\'équipe de %s !', $invitation->organisation->getName()));

                return $this->redirectToRoute('organisation_dashboard');
            } catch (\DomainException $e) {
                $this->addFlash('warning', $e->getMessage());
            }
        }

        return $this->render('organisation/invitation.html.twig', ['invitation' => $invitation]);
    }

    /** An admin opens or closes the join requests (#113). */
    #[Route('/team/membership-policy', name: 'membership_policy', methods: ['POST'])]
    public function membershipPolicy(Request $request, #[CurrentUser] User $user): Response
    {
        $this->assertCsrf($request);
        $organisation = $user->getOrganisation() ?? throw $this->createAccessDeniedException();
        $this->denyAccessUnlessGranted(OrganisationVoter::EDIT, $organisation);
        $open = $request->getPayload()->getString('open') === '1';
        $this->membership->setOpenToMembers($organisation, $open, $user);
        $this->addFlash('success', $open
            ? 'Les demandes d\'adhésion sont ouvertes : tout le monde peut demander à rejoindre l\'association.'
            : 'Les demandes d\'adhésion sont fermées : l\'équipe s\'agrandit sur invitation uniquement.');

        return $this->redirectToRoute('organisation_team');
    }

    #[Route('/team/invitations', name: 'invite', methods: ['POST'])]
    public function invite(Request $request, #[CurrentUser] User $user): Response
    {
        $this->assertCsrf($request);
        $organisation = $user->getOrganisation() ?? throw $this->createAccessDeniedException();
        $this->denyAccessUnlessGranted(OrganisationVoter::EDIT, $organisation);
        $this->membership->invite($organisation, $user, $request->getPayload()->getString('note'));
        $this->addFlash('success', sprintf('Lien d\'invitation créé : copie-le ci-dessous et envoie-le à la personne. Il est valable %d jours, pour une seule personne.', OrganisationInvitation::VALID_DAYS));

        return $this->redirectToRoute('organisation_team', ['_fragment' => 'invitations-title']);
    }

    #[Route('/team/invitations/{id}/revoke', name: 'invitation_revoke', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function revokeInvitation(OrganisationInvitation $invitation, Request $request, #[CurrentUser] User $user): Response
    {
        $this->assertCsrf($request);
        $this->denyAccessUnlessGranted(OrganisationVoter::EDIT, $invitation->organisation);
        $this->membership->revoke($invitation, $user);
        $this->addFlash('success', 'Le lien d\'invitation est révoqué : il ne fonctionne plus.');

        return $this->redirectToRoute('organisation_team', ['_fragment' => 'invitations-title']);
    }

    #[Route('/join-request/{id}/cancel', name: 'join_cancel', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function cancel(MembershipRequest $joinRequest, Request $request, #[CurrentUser] User $user): Response
    {
        $this->assertCsrf($request);
        try {
            $this->membership->cancel($joinRequest, $user);
            $this->addFlash('success', 'Ta demande a été annulée.');
        } catch (\DomainException $e) {
            $this->addFlash('warning', $e->getMessage());
        }

        return $this->redirectToRoute('organisation_display', ['id' => $joinRequest->organisation->getId()]);
    }

    #[Route('/team', name: 'team')]
    public function team(#[CurrentUser] User $user, MembershipRequestRepository $requests, OrganisationInvitationRepository $invitations): Response
    {
        $organisation = $user->getOrganisation();
        if ($organisation === null) {
            return $this->redirectToRoute('organisation_search');
        }
        $this->denyAccessUnlessGranted(OrganisationVoter::MEMBER, $organisation);

        return $this->render('organisation/team.html.twig', [
            'roles' => OrganisationRole::cases(),
            'organisation' => $organisation,
            'pending' => $requests->findPendingFor($organisation),
            'invitations' => $user->isAdminOf($organisation) ? $invitations->findRecentFor($organisation) : [],
        ]);
    }

    #[Route('/join-request/{id}/{decision}', name: 'join_decide', requirements: ['id' => '\d+', 'decision' => 'accept|refuse'], methods: ['POST'])]
    public function decide(MembershipRequest $joinRequest, string $decision, Request $request, #[CurrentUser] User $user): Response
    {
        $this->assertCsrf($request);
        $this->denyAccessUnlessGranted(OrganisationVoter::EDIT, $joinRequest->organisation);
        $name = $joinRequest->user->firstName . ' ' . $joinRequest->user->name;
        try {
            if ($decision === 'accept') {
                $this->membership->accept($joinRequest, $user);
                $this->addFlash('success', sprintf('%s fait maintenant partie de l\'équipe.', $name));
            } else {
                $this->membership->refuse($joinRequest, $user);
                $this->addFlash('success', sprintf('La demande de %s a été refusée.', $name));
            }
        } catch (\DomainException $e) {
            $this->addFlash('warning', $e->getMessage());
        }

        return $this->redirectToRoute('organisation_team');
    }

    #[Route('/member/{id}/role', name: 'member_role', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function changeRole(User $member, Request $request, #[CurrentUser] User $user): Response
    {
        $this->assertCsrf($request);
        $role = OrganisationRole::tryFrom($request->getPayload()->getString('role'))
            ?? throw $this->createNotFoundException('Rôle inconnu.');
        $this->denyAccessUnlessAdminOf($member);
        try {
            $this->membership->changeRole($member, $role, $user);
            $this->addFlash('success', sprintf('%s %s est maintenant %s.', $member->firstName, $member->name, mb_strtolower($role->label())));
        } catch (\DomainException $e) {
            $this->addFlash('warning', $e->getMessage());
        }

        return $this->redirectToRoute('organisation_team');
    }

    #[Route('/member/{id}/remove', name: 'member_remove', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function removeMember(User $member, Request $request, #[CurrentUser] User $user): Response
    {
        $this->assertCsrf($request);
        $this->denyAccessUnlessAdminOf($member);
        try {
            $organisation = $this->membership->remove($member, $user);
            $this->addFlash('success', sprintf('%s %s ne fait plus partie de %s.', $member->firstName, $member->name, $organisation->getName()));
        } catch (\DomainException $e) {
            $this->addFlash('warning', $e->getMessage());
        }

        return $this->redirectToRoute('organisation_team');
    }

    private function denyAccessUnlessAdminOf(User $member): void
    {
        $organisation = $member->getOrganisation() ?? throw $this->createAccessDeniedException();
        $this->denyAccessUnlessGranted(OrganisationVoter::EDIT, $organisation);
    }

    #[Route('/leave', name: 'leave', methods: ['POST'])]
    public function leave(Request $request, #[CurrentUser] User $user): Response
    {
        $this->assertCsrf($request);
        try {
            $organisation = $this->membership->leave($user);
            $this->addFlash('success', sprintf('Tu as quitté %s.', $organisation->getName()));

            return $this->redirectToRoute('user_dashboard');
        } catch (\DomainException $e) {
            $this->addFlash('warning', $e->getMessage());

            return $this->redirectToRoute('organisation_team');
        }
    }

    private function assertCsrf(Request $request): void
    {
        if (!$this->isCsrfTokenValid(self::CSRF_ID, $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }
    }
}
