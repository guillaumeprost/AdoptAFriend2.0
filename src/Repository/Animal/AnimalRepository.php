<?php

namespace App\Repository\Animal;

use SortDirection;
use App\Animal\Species;
use App\Entity\Animal\Cat;

use App\Entity\Animal\Animal;
use App\Entity\Animal\Dog;
use App\Model\SearchAnimal;
use App\Utils\Animal\Affinities;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;

class AnimalRepository extends EntityRepository
{
    public function search(
        int $page = 1,
        int $pageSize = 20
    ): Paginator {
        $queryBuilder = $this->createQueryBuilder('animal');
        $queryBuilder
            ->andWhere('animal.status NOT IN (:hidden)')
            ->setParameter('hidden', [Animal::STATUS_ADOPTED, Animal::STATUS_DELETED]);
        $query = $queryBuilder->getQuery();
        $query
            ->setFirstResult($pageSize * ($page - 1))
            ->setMaxResults($pageSize);

        return new Paginator($query);
    }

    /** @return Paginator<Animal> */
    public function findBySearch(
        SearchAnimal $searchAnimal,
        int $page = 1,
        int $pageSize = 20
    ): Paginator {
        $queryBuilder = $this->createQueryBuilder('animal')
            ->andWhere('animal.status NOT IN (:hidden)')
            ->setParameter('hidden', [Animal::STATUS_ADOPTED, Animal::STATUS_DELETED]);

        if ($searchAnimal->createdAfter !== null) {
            $queryBuilder->andWhere('animal.createdAt >= :createdAfter')
                ->setParameter('createdAfter', \DateTime::createFromImmutable($searchAnimal->createdAfter));
        }
        if ($searchAnimal->createdBefore !== null) {
            $queryBuilder->andWhere('animal.createdAt < :createdBefore')
                ->setParameter('createdBefore', \DateTime::createFromImmutable($searchAnimal->createdBefore));
        }
        if ($searchAnimal->type !== null && ($species = Species::tryFrom($searchAnimal->type)) !== null) {
            $queryBuilder->andWhere('animal INSTANCE OF ' . $species->entityClass());
        }
        if ($searchAnimal->name !== null && trim($searchAnimal->name) !== '') {
            $queryBuilder->andWhere('LOWER(animal.name) LIKE :name')
                ->setParameter('name', '%' . mb_strtolower(addcslashes(trim($searchAnimal->name), '%_')) . '%');
        }
        foreach (['sex', 'fur', 'color'] as $field) {
            if ($searchAnimal->$field !== null && $searchAnimal->$field !== '') {
                $queryBuilder->andWhere("animal.$field = :$field")->setParameter($field, $searchAnimal->$field);
            }
        }
        if ($searchAnimal->size !== null && $searchAnimal->size !== '') {
            // A Dog field: not reachable from the root alias in single-table inheritance.
            $queryBuilder->andWhere('animal.id IN (SELECT dog.id FROM ' . Dog::class . ' dog WHERE dog.size = :size)')
                ->setParameter('size', $searchAnimal->size);
        }
        if ($searchAnimal->lifestyle !== null) {
            $queryBuilder->andWhere('animal.id IN (SELECT cat.id FROM ' . Cat::class . ' cat WHERE cat.lifestyle = :lifestyle)')
                ->setParameter('lifestyle', $searchAnimal->lifestyle);
        }
        foreach (['vaccination', 'sterilized', 'dewormed'] as $field) {
            if (in_array($searchAnimal->$field, [SearchAnimal::YES, SearchAnimal::NO], true)) {
                $queryBuilder->andWhere("animal.$field = :$field")
                    ->setParameter($field, $searchAnimal->$field === SearchAnimal::YES);
            }
        }
        $affinityFields = [
            SearchAnimal::GOOD_WITH_CHILDREN => 'childAffinities',
            SearchAnimal::GOOD_WITH_CATS => 'catsAffinities',
            SearchAnimal::GOOD_WITH_DOGS => 'dogsAffinities',
        ];
        if ($searchAnimal->provider === SearchAnimal::PROVIDER_ORGANISATION) {
            $queryBuilder->andWhere('animal.organisation IS NOT NULL');
        } elseif ($searchAnimal->provider === SearchAnimal::PROVIDER_INDIVIDUAL) {
            $queryBuilder->andWhere('animal.organisation IS NULL');
        }

        foreach ($searchAnimal->goodWith as $with) {
            if (isset($affinityFields[$with])) {
                $queryBuilder->andWhere(sprintf('animal.%s = :good', $affinityFields[$with]));
            }
        }
        if (array_intersect($searchAnimal->goodWith, array_keys($affinityFields)) !== []) {
            $queryBuilder->setParameter('good', Affinities::Good);
        }

        if ($searchAnimal->listing === SearchAnimal::LISTING_ADOPTION) {
            $queryBuilder->andWhere('animal.forAdoption = true');
        } elseif ($searchAnimal->listing === SearchAnimal::LISTING_FOSTER) {
            // Not for associations that turned fostering off (#125).
            $queryBuilder->andWhere('animal.forFoster = true')
                ->leftJoin('animal.organisation', 'fosterOrganisation')
                ->andWhere('fosterOrganisation.id IS NULL OR fosterOrganisation.offersFoster = true');
        }

        if ($searchAnimal->hasCoordinates()) {
            $point = "ST_GeogFromText(CONCAT('SRID=4326;POINT(', animal.location.lng, ' ', animal.location.lat, ')'))";
            $queryBuilder
                ->andWhere('animal.location.lat IS NOT NULL AND animal.location.lng IS NOT NULL')
                ->addSelect("ST_Distance($point, ST_GeogFromText(:wkt)) AS HIDDEN dist")
                ->andWhere("ST_DWithin($point, ST_GeogFromText(:wkt), :meters) = true")
                ->setParameter('wkt', sprintf('SRID=4326;POINT(%F %F)', $searchAnimal->geoLng, $searchAnimal->geoLat))
                ->setParameter('meters', $searchAnimal->radiusKm * 1000)
                ->addOrderBy('dist', SortDirection::Ascending);
        }
        // Newest first; the id keeps the order stable between pages.
        $queryBuilder->addOrderBy('animal.createdAt', SortDirection::Descending)->addOrderBy('animal.id', SortDirection::Descending);

        $query = $queryBuilder->getQuery()
            ->setFirstResult($pageSize * ($page - 1))
            ->setMaxResults($pageSize);

        return new Paginator($query);
    }

    /**
     * Other animals of the same organisation that are still looking for a family.
     *
     * @return Animal[]
     */
    public function findOthersFromOrganisation(Animal $animal, int $limit = 4): array
    {
        if ($animal->getOrganisation() === null) {
            return [];
        }

        return $this->createQueryBuilder('animal')
            ->andWhere('animal.organisation = :organisation')
            ->andWhere('animal != :animal')
            ->andWhere('animal.status NOT IN (:hidden)')
            ->setParameter('organisation', $animal->getOrganisation())
            ->setParameter('animal', $animal)
            ->setParameter('hidden', [Animal::STATUS_ADOPTED, Animal::STATUS_DELETED])
            ->addOrderBy('animal.createdAt', SortDirection::Descending)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * One page of an association's animals that are not deleted, newest first (#106).
     *
     * @return Paginator<Animal>
     */
    public function paginateActiveOf(\App\Entity\Organisation $organisation, int $page, int $pageSize): Paginator
    {
        $query = $this->createQueryBuilder('animal')
            ->andWhere('animal.organisation = :organisation')
            ->andWhere('animal.status != :deleted')
            ->setParameter('organisation', $organisation)
            ->setParameter('deleted', Animal::STATUS_DELETED)
            ->orderBy('animal.createdAt', SortDirection::Descending)
            ->addOrderBy('animal.id', SortDirection::Descending)
            ->getQuery()
            ->setFirstResult($pageSize * (max(1, $page) - 1))
            ->setMaxResults($pageSize);

        return new Paginator($query);
    }

    public function findLasts(int $pageSize = 4): array
    {
        return $this
            ->createQueryBuilder('animal')
            ->andWhere('animal.status != :deleted')
            ->setParameter('deleted', Animal::STATUS_DELETED)
            ->addOrderBy('animal.createdAt', SortDirection::Ascending)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }

    public function findOldest(int $pageSize = 5): array
    {
        return $this
            ->createQueryBuilder('animal')
            ->andWhere('animal.status != :deleted')
            ->setParameter('deleted', Animal::STATUS_DELETED)
            ->addOrderBy('animal.birthDate', SortDirection::Descending)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }
}
