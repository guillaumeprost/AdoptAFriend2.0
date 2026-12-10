<?php

namespace App\Repository;

use App\Entity\Membership\OrganisationInvitation;
use App\Entity\Organisation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/** @extends ServiceEntityRepository<OrganisationInvitation> */
class OrganisationInvitationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OrganisationInvitation::class);
    }

    /**
     * The organisation's invitations of the last 30 days, newest first: the team page lists them.
     *
     * @return list<OrganisationInvitation>
     */
    public function findRecentFor(Organisation $organisation): array
    {
        return $this->createQueryBuilder('invitation')
            ->where('invitation.organisation = :organisation')
            ->andWhere('invitation.createdAt > :since')
            ->setParameter('organisation', $organisation)
            ->setParameter('since', new \DateTimeImmutable('-30 days'))
            ->orderBy('invitation.createdAt', SortDirection::Descending)
            ->addOrderBy('invitation.id', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }
}
