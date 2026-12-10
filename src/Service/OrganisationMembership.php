<?php

namespace App\Service;

use App\Entity\Membership\MembershipRequest;
use App\Entity\Membership\MembershipRequestStatus;
use App\Entity\Membership\OrganisationInvitation;
use App\Entity\Organisation;
use App\Entity\OrganisationRole;
use App\Entity\User;
use App\Repository\MembershipRequestRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Who belongs to an organisation: join requests, decisions, leaving.
 * Rules broken by a user's action throw a \DomainException with a message for them.
 */
final class OrganisationMembership
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MembershipRequestRepository $requests,
    ) {
    }

    /** @param list<array{label: string, value: string}>|null $answers the application form (#111) */
    public function request(User $user, Organisation $organisation, ?string $message, ?array $answers = null): MembershipRequest
    {
        if ($user->getOrganisation() !== null) {
            throw new \DomainException($user->getOrganisation() === $organisation
                ? 'Tu fais déjà partie de cette association.'
                : 'Tu fais déjà partie d\'une association. Quitte-la avant d\'en rejoindre une autre.');
        }
        if ($existing = $this->requests->findPendingOf($user, $organisation)) {
            return $existing;
        }

        $message = $message !== null ? trim($message) : null;
        if (!$organisation->openToMembers) {
            throw new \DomainException(sprintf('%s recrute sur invitation : demande un lien à un de ses administrateurs.', $organisation->getName()));
        }
        if (!$user->isVerified) {
            throw new \DomainException('Confirme d\'abord ton adresse e-mail : le lien t\'a été envoyé à ' . $user->email . '.');
        }
        $request = new MembershipRequest($organisation, $user, $message === '' ? null : $message, $answers);
        $this->em->persist($request);
        $this->em->flush();

        return $request;
    }

    public function accept(MembershipRequest $request, User $member): void
    {
        $this->assertCanDecide($request, $member);
        $candidate = $request->user;
        if ($candidate->getOrganisation() !== null) {
            $request->close(MembershipRequestStatus::Cancelled);
            $this->em->flush();
            throw new \DomainException(sprintf('%s a déjà rejoint une autre association entre-temps.', $candidate->firstName));
        }

        $request->close(MembershipRequestStatus::Accepted, $member);
        $request->organisation->addUser($candidate);
        // One organisation per user: their other pending requests are dropped.
        foreach ($this->requests->findAllPendingOf($candidate) as $other) {
            if ($other !== $request) {
                $other->close(MembershipRequestStatus::Cancelled);
            }
        }
        $this->em->flush();
    }

    /** An admin opens or closes the join requests (#113); the pending ones stay to be decided. */
    public function setOpenToMembers(Organisation $organisation, bool $open, User $admin): void
    {
        if (!$admin->isAdminOf($organisation)) {
            throw new \DomainException('Seul un administrateur peut changer ce réglage.');
        }
        $organisation->openToMembers = $open;
        $this->em->flush();
    }

    /** @throws \DomainException when $admin is not an admin of the organisation */
    public function invite(Organisation $organisation, User $admin, ?string $note = null): OrganisationInvitation
    {
        if (!$admin->isAdminOf($organisation)) {
            throw new \DomainException('Seul un administrateur peut inviter quelqu\'un.');
        }
        $note = $note !== null ? mb_substr(trim($note), 0, 120) : null;
        $invitation = new OrganisationInvitation($organisation, $admin, OrganisationRole::Volunteer, $note === '' ? null : $note);
        $this->em->persist($invitation);
        $this->em->flush();

        return $invitation;
    }

    public function revoke(OrganisationInvitation $invitation, User $admin): void
    {
        if (!$admin->isAdminOf($invitation->organisation)) {
            throw new \DomainException('Seul un administrateur peut révoquer une invitation.');
        }
        $invitation->revoke();
        $this->em->flush();
    }

    /** Joining through an invitation: the link is the admin's approval. */
    public function acceptInvitation(OrganisationInvitation $invitation, User $user): void
    {
        $organisation = $invitation->organisation;
        if ($user->getOrganisation() !== null) {
            throw new \DomainException($user->getOrganisation() === $organisation
                ? 'Tu fais déjà partie de cette association.'
                : 'Tu fais déjà partie d\'une association. Quitte-la avant d\'en rejoindre une autre.');
        }
        if (!$user->isVerified) {
            throw new \DomainException('Confirme d\'abord ton adresse e-mail : le lien t\'a été envoyé à ' . $user->email . '.');
        }
        $invitation->use($user);
        $organisation->addUser($user, $invitation->role);
        foreach ($this->requests->findAllPendingOf($user) as $pending) {
            $pending->close(MembershipRequestStatus::Cancelled);
        }
        $this->em->flush();
    }

    public function refuse(MembershipRequest $request, User $member): void
    {
        $this->assertCanDecide($request, $member);
        $request->close(MembershipRequestStatus::Refused, $member);
        $this->em->flush();
    }

    public function cancel(MembershipRequest $request, User $user): void
    {
        if ($request->user !== $user) {
            throw new \DomainException('Seule la personne qui a fait la demande peut l\'annuler.');
        }
        $request->close(MembershipRequestStatus::Cancelled, $user);
        $this->em->flush();
    }

    /** The organisation's animals stay with it. The last member, or the last administrator, cannot leave. */
    public function leave(User $user): Organisation
    {
        $organisation = $user->getOrganisation() ?? throw new \DomainException('Tu ne fais partie d\'aucune association.');
        if ($organisation->getUsers()->count() <= 1) {
            throw new \DomainException('Tu es le dernier membre : l\'association ne peut pas rester sans membre.');
        }
        $this->assertNotLastAdmin($user, 'Tu es le dernier administrateur : nomme un autre administrateur avant de partir.');
        $organisation->removeUser($user);
        $this->em->flush();

        return $organisation;
    }

    /** An administrator changes a member's role (#32). */
    public function changeRole(User $member, OrganisationRole $role, User $admin): void
    {
        $this->assertAdminOfMember($admin, $member);
        // Nobody locks themselves out of the team management (#107): another admin does it.
        if ($member === $admin) {
            throw new \DomainException('Tu ne peux pas changer ton propre rôle : demande à un autre administrateur.');
        }
        if ($role !== OrganisationRole::Admin) {
            $this->assertNotLastAdmin($member, 'Il faut au moins un administrateur : nomme quelqu\'un d\'autre avant.');
        }
        $member->setOrganisationRole($role);
        $this->em->flush();
    }

    /** An administrator removes a member from the team (#32); the animals stay with the association. */
    public function remove(User $member, User $admin): Organisation
    {
        $this->assertAdminOfMember($admin, $member);
        if ($member === $admin) {
            throw new \DomainException('Pour partir toi-même, utilise « Quitter l\'association ».');
        }
        $organisation = $member->getOrganisation();
        \assert($organisation !== null);
        $organisation->removeUser($member);
        $this->em->flush();

        return $organisation;
    }

    private function assertAdminOfMember(User $admin, User $member): void
    {
        $organisation = $member->getOrganisation();
        if ($organisation === null || !$admin->isAdminOf($organisation)) {
            throw new \DomainException('Seuls les administrateurs de l\'association peuvent gérer son équipe.');
        }
    }

    private function assertNotLastAdmin(User $member, string $message): void
    {
        $organisation = $member->getOrganisation();
        if ($organisation !== null && $member->isAdminOf($organisation) && count($organisation->getAdmins()) <= 1) {
            throw new \DomainException($message);
        }
    }

    private function assertCanDecide(MembershipRequest $request, User $member): void
    {
        if (!$member->isAdminOf($request->organisation)) {
            throw new \DomainException('Seuls les administrateurs de l\'association peuvent traiter cette demande.');
        }
    }
}
