<?php

namespace App\Controller;

use App\Entity\Membership\MembershipRequest;
use App\Entity\Organisation;
use App\Entity\OrganisationRole;
use App\Entity\User;
use App\Repository\MembershipRequestRepository;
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

    #[Route('/{id}/join', name: 'join', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function join(Organisation $organisation, Request $request, #[CurrentUser] User $user): Response
    {
        $this->assertCsrf($request);
        $message = $request->getPayload()->getString('message');
        try {
            $this->membership->request($user, $organisation, mb_substr($message, 0, 1000));
            $this->addFlash('success', sprintf('Ta demande a été envoyée à %s. Un membre va l\'examiner.', $organisation->getName()));
        } catch (\DomainException $e) {
            $this->addFlash('warning', $e->getMessage());
        }

        return $this->redirectToRoute('organisation_display', ['id' => $organisation->getId()]);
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
    public function team(#[CurrentUser] User $user, MembershipRequestRepository $requests): Response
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
