<?php

namespace App\Repository;

use SortDirection;
use App\Entity\Alert\AlertFrequency;
use App\Entity\Alert\SavedSearch;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<SavedSearch> */
class SavedSearchRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SavedSearch::class);
    }

    /** @return list<SavedSearch> */
    public function findFor(User $user): array
    {
        return $this->findBy(['user' => $user], ['createdAt' => SortDirection::Descending, 'id' => SortDirection::Descending]);
    }

    /** @return list<SavedSearch> */
    public function findEnabled(AlertFrequency $frequency): array
    {
        return $this->createQueryBuilder('search')
            ->addSelect('user')
            ->join('search.user', 'user')
            ->where('search.enabled = true')
            ->andWhere('search.frequency = :frequency')
            ->setParameter('frequency', $frequency)
            ->orderBy('search.id')
            ->getQuery()
            ->getResult();
    }
}
