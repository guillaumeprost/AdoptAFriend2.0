<?php

namespace App\Repository\AdoptionRequest;

use SortDirection;
use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus;
use App\Entity\AdoptionRequest\RequestKind;
use App\Entity\Animal\Animal;
use App\Entity\User;
use App\Model\ReceivedRequestsFilter;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<AdoptionRequest>
 */
class AdoptionRequestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AdoptionRequest::class);
    }

    /**
     * Requests received by this user: for animals they posted, or that belong to their organisation.
     *
     * @return AdoptionRequest[]
     */
    public function findReceivedBy(User $user, ReceivedRequestsFilter $filter = new ReceivedRequestsFilter(), ?int $limit = null): array
    {
        $qb = $this->receivedQuery($user, $filter);
        if ($limit !== null) {
            $qb->setMaxResults($limit);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * One page of the received requests (#106): the work view can hold hundreds.
     *
     * @return Paginator<AdoptionRequest>
     */
    public function paginateReceivedBy(User $user, ReceivedRequestsFilter $filter, int $page, int $pageSize): Paginator
    {
        $query = $this->receivedQuery($user, $filter)->getQuery()
            ->setFirstResult($pageSize * (max(1, $page) - 1))
            ->setMaxResults($pageSize);

        return new Paginator($query);
    }

    /** Number of received requests still to be handled (the "À traiter" steps). */
    public function countOpenReceivedBy(User $user): int
    {
        $counts = $this->countReceivedByStatus($user);

        return array_sum(array_map(fn (AdoptionRequestStatus $status) => $counts[$status->value], AdoptionRequestStatus::open()));
    }

    private function receivedQuery(User $user, ReceivedRequestsFilter $filter): QueryBuilder
    {
        $qb = $this->receivedBy($user)
            ->addSelect('animal', 'adopter')
            ->join('request.adopter', 'adopter')
            ->orderBy('request.createdAt', $filter->oldestFirst ? SortDirection::Ascending : SortDirection::Descending)
            ->addOrderBy('request.id', $filter->oldestFirst ? SortDirection::Ascending : SortDirection::Descending);

        if (($statuses = $filter->statuses()) !== null) {
            $qb->andWhere('request.status IN (:statuses)')->setParameter('statuses', $statuses);
        }
        if ($filter->animalId !== null) {
            $qb->andWhere('animal.id = :animalId')->setParameter('animalId', $filter->animalId);
        }
        if ($filter->kind !== null) {
            $qb->andWhere('request.kind = :kind')->setParameter('kind', $filter->kind);
        }

        return $qb;
    }

    /**
     * Number of received requests per step, for the filter tabs.
     *
     * @return array<string, int> keyed by AdoptionRequestStatus value
     */
    public function countReceivedByStatus(User $user, ?int $animalId = null): array
    {
        $qb = $this->receivedBy($user)
            ->select('request.status AS status, COUNT(request.id) AS total')
            ->groupBy('request.status');
        if ($animalId !== null) {
            $qb->andWhere('animal.id = :animalId')->setParameter('animalId', $animalId);
        }

        $counts = array_fill_keys(array_map(fn ($status) => $status->value, AdoptionRequestStatus::cases()), 0);
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $status = $row['status'] instanceof AdoptionRequestStatus ? $row['status']->value : $row['status'];
            $counts[$status] = (int) $row['total'];
        }

        return $counts;
    }

    /**
     * Animals that have received at least one request, for the animal filter.
     *
     * @return Animal[]
     */
    public function findAnimalsWithRequestsReceivedBy(User $user): array
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select('animal')
            ->from(Animal::class, 'animal')
            ->where('animal IN (' . $this->receivedBy($user, 'sub_request', 'sub_animal')->select('sub_animal.id')->getDQL() . ')')
            ->setParameters($this->receivedBy($user, 'sub_request', 'sub_animal')->getParameters())
            ->orderBy('animal.name', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Foster requests the user receives that are under way or being prepared (#120):
     * fosters in progress first, the longest-running first; then the others, oldest first.
     *
     * @return list<AdoptionRequest>
     */
    public function findFostersReceivedBy(User $user): array
    {
        return $this->receivedBy($user)
            ->addSelect('animal', 'adopter')
            ->join('request.adopter', 'adopter')
            ->andWhere('request.kind = :foster')
            ->andWhere('request.status IN (:open)')
            ->setParameter('foster', RequestKind::Foster)
            ->setParameter('open', AdoptionRequestStatus::open())
            ->addOrderBy('request.fosterStartedAt', SortDirection::Ascending)
            ->addOrderBy('request.createdAt', SortDirection::Ascending)
            ->addOrderBy('request.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * The user's own foster requests (#120): in progress first, then the open ones, then the past ones.
     *
     * @return list<AdoptionRequest>
     */
    public function findFostersSentBy(User $user): array
    {
        $requests = $this->createQueryBuilder('request')
            ->addSelect('animal')
            ->join('request.animal', 'animal')
            ->where('request.adopter = :user')
            ->andWhere('request.kind = :foster')
            ->setParameter('user', $user)
            ->setParameter('foster', RequestKind::Foster)
            ->orderBy('request.createdAt', SortDirection::Descending)
            ->addOrderBy('request.id', SortDirection::Descending)
            ->getQuery()
            ->getResult();
        $rank = fn (AdoptionRequest $request) => match (true) {
            $request->status === AdoptionRequestStatus::Fostering => 0,
            $request->isOpen() => 1,
            default => 2,
        };
        usort($requests, fn (AdoptionRequest $a, AdoptionRequest $b) => $rank($a) <=> $rank($b));

        return $requests;
    }

    /**
     * Requests the user sent, newest first.
     *
     * @return AdoptionRequest[]
     */
    public function findSentBy(User $user): array
    {
        return $this->createQueryBuilder('request')
            ->addSelect('animal')
            ->join('request.animal', 'animal')
            ->where('request.adopter = :user')
            ->setParameter('user', $user)
            ->orderBy('request.createdAt', SortDirection::Descending)
            ->addOrderBy('request.id', SortDirection::Descending)
            ->getQuery()
            ->getResult();
    }

    /** @return AdoptionRequest[] */
    /**
     * Requests waiting for the association's answer since before $before, not
     * reminded since $remindedBefore (#134).
     *
     * @return list<AdoptionRequest>
     */
    public function findDormant(\DateTimeImmutable $before, \DateTimeImmutable $remindedBefore): array
    {
        return $this->createQueryBuilder('request')
            ->addSelect('animal')
            ->join('request.animal', 'animal')
            ->where('request.status IN (:waiting)')
            ->andWhere('request.lastAnswerAt < :before')
            ->andWhere('request.remindedAt IS NULL OR request.remindedAt < request.lastAnswerAt OR request.remindedAt < :remindedBefore')
            ->andWhere('animal.status != :deleted')
            ->setParameter('waiting', [AdoptionRequestStatus::New, AdoptionRequestStatus::Reviewing])
            ->setParameter('before', $before)
            ->setParameter('remindedBefore', $remindedBefore)
            ->setParameter('deleted', Animal::STATUS_DELETED)
            ->orderBy('request.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    /**
     * Meetings planned before $until that nobody was reminded of yet (#134).
     *
     * @return list<AdoptionRequest>
     */
    public function findMeetingsToRemind(\DateTimeImmutable $now, \DateTimeImmutable $until): array
    {
        return $this->createQueryBuilder('request')
            ->where('request.status = :meeting')
            ->andWhere('request.meetingAt > :now AND request.meetingAt <= :until')
            ->andWhere('request.meetingRemindedAt IS NULL')
            ->setParameter('meeting', AdoptionRequestStatus::Meeting)
            ->setParameter('now', $now)
            ->setParameter('until', $until)
            ->orderBy('request.meetingAt', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function findOpenForAnimal(Animal $animal): array
    {
        return $this->createQueryBuilder('request')
            ->where('request.animal = :animal')
            ->andWhere('request.status IN (:open)')
            ->setParameter('animal', $animal)
            ->setParameter('open', AdoptionRequestStatus::open())
            ->getQuery()
            ->getResult();
    }

    /**
     * The animal's waiting list, in the order the requests were sent (#46).
     *
     * @return list<AdoptionRequest>
     */
    public function findWaitlisted(Animal $animal): array
    {
        return $this->createQueryBuilder('request')
            ->addSelect('adopter')
            ->join('request.adopter', 'adopter')
            ->where('request.animal = :animal')
            ->andWhere('request.status = :waitlisted')
            ->setParameter('animal', $animal)
            ->setParameter('waitlisted', AdoptionRequestStatus::Waitlisted)
            ->orderBy('request.id', SortDirection::Ascending)
            ->getQuery()
            ->getResult();
    }

    public function findOpenFor(User $adopter, Animal $animal): ?AdoptionRequest
    {
        return $this->createQueryBuilder('request')
            ->where('request.animal = :animal')
            ->andWhere('request.adopter = :adopter')
            ->andWhere('request.status IN (:open)')
            ->setParameter('animal', $animal)
            ->setParameter('adopter', $adopter)
            ->setParameter('open', AdoptionRequestStatus::open())
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    private function receivedBy(User $user, string $alias = 'request', string $animalAlias = 'animal'): QueryBuilder
    {
        $qb = $this->createQueryBuilder($alias)->join("$alias.animal", $animalAlias);

        if ($user->getOrganisation() !== null) {
            $qb->where("($animalAlias.manager = :receiver AND $animalAlias.organisation IS NULL) OR $animalAlias.organisation = :receiverOrganisation")
                ->setParameter('receiverOrganisation', $user->getOrganisation());
        } else {
            $qb->where("$animalAlias.manager = :receiver AND $animalAlias.organisation IS NULL");
        }

        return $qb->setParameter('receiver', $user);
    }
}
