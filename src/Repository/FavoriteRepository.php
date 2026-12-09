<?php

namespace App\Repository;

use SortDirection;
use App\Entity\Animal\Animal;
use App\Entity\Favorite;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Favorite>
 */
class FavoriteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Favorite::class);
    }

    public function findOneFor(User $user, Animal $animal): ?Favorite
    {
        return $this->findOneBy(['user' => $user, 'animal' => $animal]);
    }

    /**
     * The user's favorite animals, most recently added first. Deleted animals are left out.
     *
     * @return Animal[]
     */
    public function findAnimalsOf(User $user): array
    {
        /** @var Favorite[] $favorites */
        $favorites = $this->createQueryBuilder('favorite')
            ->addSelect('animal')
            ->join('favorite.animal', 'animal')
            ->andWhere('favorite.user = :user')
            ->andWhere('animal.status != :deleted')
            ->setParameter('user', $user)
            ->setParameter('deleted', Animal::STATUS_DELETED)
            ->orderBy('favorite.createdAt', SortDirection::Descending)
            ->addOrderBy('favorite.id', SortDirection::Descending)
            ->getQuery()
            ->getResult();

        return array_map(static fn (Favorite $favorite) => $favorite->animal, $favorites);
    }

    /** @return array<int, true> ids of the user's favorite animals, as keys */
    public function findAnimalIdsOf(User $user): array
    {
        $ids = $this->createQueryBuilder('favorite')
            ->select('IDENTITY(favorite.animal) AS id')
            ->andWhere('favorite.user = :user')
            ->setParameter('user', $user)
            ->getQuery()
            ->getSingleColumnResult();

        return array_fill_keys(array_map('intval', $ids), true);
    }
}
