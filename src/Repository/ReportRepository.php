<?php

namespace App\Repository;

use SortDirection;
use App\Entity\Report\Report;
use App\Entity\Report\ReportStatus;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Report> */
class ReportRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Report::class);
    }

    /** @return list<Report> */
    public function findByStatus(?ReportStatus $status, int $limit = 100): array
    {
        $qb = $this->createQueryBuilder('report')
            ->addSelect('animal', 'organisation', 'reporter')
            ->leftJoin('report.animal', 'animal')
            ->leftJoin('report.organisation', 'organisation')
            ->leftJoin('report.reporter', 'reporter')
            ->orderBy('report.createdAt', $status === ReportStatus::New ? SortDirection::Ascending : SortDirection::Descending)
            ->addOrderBy('report.id', SortDirection::Ascending)
            ->setMaxResults($limit);
        if ($status !== null) {
            $qb->where('report.status = :status')->setParameter('status', $status);
        }

        return $qb->getQuery()->getResult();
    }

    public function countNew(): int
    {
        return $this->count(['status' => ReportStatus::New]);
    }
}
