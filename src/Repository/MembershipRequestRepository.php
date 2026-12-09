<?php

namespace App\Repository;

use SortDirection;
use App\Entity\Membership\MembershipRequest;
use App\Entity\Membership\MembershipRequestStatus;
use App\Entity\Organisation;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<MembershipRequest> */
class MembershipRequestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, MembershipRequest::class);
    }

    /** @return MembershipRequest[] oldest first */
    public function findPendingFor(Organisation $organisation): array
    {
        return $this->findBy(['organisation' => $organisation, 'status' => MembershipRequestStatus::Pending], ['createdAt' => SortDirection::Ascending, 'id' => SortDirection::Ascending]);
    }

    public function countPendingFor(Organisation $organisation): int
    {
        return $this->count(['organisation' => $organisation, 'status' => MembershipRequestStatus::Pending]);
    }

    public function findPendingOf(User $user, Organisation $organisation): ?MembershipRequest
    {
        return $this->findOneBy(['user' => $user, 'organisation' => $organisation, 'status' => MembershipRequestStatus::Pending]);
    }

    /** @return MembershipRequest[] */
    public function findAllPendingOf(User $user): array
    {
        return $this->findBy(['user' => $user, 'status' => MembershipRequestStatus::Pending]);
    }
}
