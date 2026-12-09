<?php

namespace App\Repository;

use SortDirection;
use App\Entity\Admin\AdminLog;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<AdminLog> */
class AdminLogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AdminLog::class);
    }

    /** @return AdminLog[] newest first */
    public function latest(int $limit = 100): array
    {
        return $this->findBy([], ['createdAt' => SortDirection::Descending, 'id' => SortDirection::Descending], $limit);
    }
}
