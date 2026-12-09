<?php

namespace App\Repository;

use SortDirection;
use App\Entity\Notification\Notification;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Notification> */
class NotificationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Notification::class);
    }

    public function countUnread(User $user): int
    {
        return $this->count(['recipient' => $user, 'readAt' => null]);
    }

    /** @return Notification[] newest first */
    public function findLatestFor(User $user, int $limit = 50): array
    {
        return $this->findBy(['recipient' => $user], ['createdAt' => SortDirection::Descending, 'id' => SortDirection::Descending], $limit);
    }

    public function markAllRead(User $user): void
    {
        $this->createQueryBuilder('n')
            ->update()
            ->set('n.readAt', ':now')
            ->where('n.recipient = :user AND n.readAt IS NULL')
            ->setParameter('now', new \DateTimeImmutable())
            ->setParameter('user', $user)
            ->getQuery()
            ->execute();
    }
}
