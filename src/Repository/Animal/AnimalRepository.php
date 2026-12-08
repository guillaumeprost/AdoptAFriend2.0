<?php

namespace App\Repository\Animal;

use App\Entity\Animal\Animal;
use App\Model\SearchAnimal;
use Doctrine\Common\Collections\Order;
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

    public function findBySearch(
        SearchAnimal $searchAnimal,
        int $page = 1,
        int $pageSize = 20
    ): Paginator {
        $queryBuilder = $this->createQueryBuilder('animal');

        $hasCoords = isset($searchAnimal->geoLat, $searchAnimal->geoLng)
            && $searchAnimal->geoLat !== null && $searchAnimal->geoLng !== null;

        if (isset($searchAnimal->type)) {
            $type = $searchAnimal->type; // 'dog' ou 'cat'
            if (isset(Animal::DISCRIMINATOR_MAP[$type])) {
                // INSTANCE OF attend un FQCN directement dans le DQL
                $queryBuilder->andWhere('animal INSTANCE OF ' . Animal::DISCRIMINATOR_MAP[$type]);
            }
        }

        if (isset($searchAnimal->name)) {
            $queryBuilder->andWhere('animal.name LIKE :name')
                ->setParameter('name', '%' . $searchAnimal->name . '%');
        }
        if (isset($searchAnimal->sex)) {
            $queryBuilder->andWhere('animal.sex = :sex')
                ->setParameter('sex', $searchAnimal->sex);
        }
        if (isset($searchAnimal->fur)) {
            $queryBuilder->andWhere('animal.fur = :fur')
                ->setParameter('fur', $searchAnimal->fur);
        }
        if (isset($searchAnimal->color)) {
            $queryBuilder->andWhere('animal.color = :color')
                ->setParameter('color', $searchAnimal->color);
        }
        if (isset($searchAnimal->vaccination)) {
            $queryBuilder->andWhere('animal.vaccination = :vaccination')
                ->setParameter('vaccination', $searchAnimal->vaccination);
        }
        if (isset($searchAnimal->sterilized)) {
            $queryBuilder->andWhere('animal.sterilized = :sterilized')
                ->setParameter('sterilized', $searchAnimal->sterilized);
        }
        if (isset($searchAnimal->dewormed)) {
            $queryBuilder->andWhere('animal.dewormed = :dewormed')
                ->setParameter('dewormed', $searchAnimal->dewormed);
        }
        if (isset($searchAnimal->dogsAffinities)) {
            $queryBuilder->andWhere('animal.dogsAffinities = :dogsAffinities')
                ->setParameter('dogsAffinities', $searchAnimal->dogsAffinities);
        }
        if (isset($searchAnimal->catsAffinities)) {
            $queryBuilder->andWhere('animal.catsAffinities = :catsAffinities')
                ->setParameter('catsAffinities', $searchAnimal->catsAffinities);
        }
        if (isset($searchAnimal->childAffinities)) {
            $queryBuilder->andWhere('animal.childAffinities = :childAffinities')
                ->setParameter('childAffinities', $searchAnimal->childAffinities);
        }

        if ($searchAnimal->listing === SearchAnimal::LISTING_ADOPTION) {
            $queryBuilder->andWhere('animal.forAdoption = true');
        } elseif ($searchAnimal->listing === SearchAnimal::LISTING_FOSTER) {
            $queryBuilder->andWhere('animal.forFoster = true');
        }

        $queryBuilder
            ->andWhere('animal.status NOT IN (:hidden)')
            ->setParameter('hidden', [Animal::STATUS_ADOPTED, Animal::STATUS_DELETED]);

        if ($hasCoords) {
            $meters = (int) (($searchAnimal->radiusKm ?? 25) * 1000);
            $wkt = sprintf('SRID=4326;POINT(%F %F)', $searchAnimal->geoLng, $searchAnimal->geoLat);

            $queryBuilder
                ->andWhere('animal.location.lat IS NOT NULL AND animal.location.lng IS NOT NULL')
                ->addSelect("ST_Distance(ST_GeogFromText(CONCAT('SRID=4326;POINT(', animal.location.lng, ' ', animal.location.lat, ')')), ST_GeogFromText(:wkt)) AS HIDDEN dist")
                ->andWhere("ST_DWithin(ST_GeogFromText(CONCAT('SRID=4326;POINT(', animal.location.lng, ' ', animal.location.lat, ')')), ST_GeogFromText(:wkt), :meters) = true")
                ->setParameter('wkt', $wkt)
                ->setParameter('meters', $meters)
                ->addOrderBy('dist', 'ASC');
        }

        $query = $queryBuilder->getQuery();

        $query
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
            ->addOrderBy('animal.createdAt', Order::Descending->value)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function findLasts(int $pageSize = 4): array
    {
        return $this
            ->createQueryBuilder('animal')
            ->andWhere('animal.status != :deleted')
            ->setParameter('deleted', Animal::STATUS_DELETED)
            ->addOrderBy('animal.createdAt', 'ASC')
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
            ->addOrderBy('animal.birthDate', Order::Descending->value)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }

    /** Hydrate la colonne geography depuis la WKT stockée (lon lat). */
    public function syncGeography(Animal $animal): void
    {
        if ($animal->getGeo() === null || $animal->getId() === null) return;

        $this->db->executeStatement(
            // ST_GeogFromText attend 'SRID=4326;POINT(lon lat)'
            "UPDATE animal 
             SET geo = ST_GeogFromText(:wkt)
             WHERE id = :id",
            [
                'wkt' => 'SRID=4326;' . $animal->getGeo(),
                'id'  => $animal->getId(),
            ]
        );
    }

    /** Recherche par rayon (km) autour (lat,lng) */
    public function findWithinRadius(float $lat, float $lng, int $radiusKm = 25, int $limit = 100): array
    {
        $meters = $radiusKm * 1000;
        $wkt = sprintf('SRID=4326;POINT(%F %F)', $lng, $lat);

        $qb = $this->createQueryBuilder('a')
            ->andWhere('a.status != :deleted')
            ->setParameter('deleted', Animal::STATUS_DELETED)
            ->andWhere('a.location.lat IS NOT NULL AND a.location.lng IS NOT NULL')
            ->addSelect("ST_Distance(ST_GeogFromText(CONCAT('SRID=4326;POINT(', a.location.lng, ' ', a.location.lat, ')')), ST_GeogFromText(:wkt)) AS HIDDEN dist")
            ->andWhere("ST_DWithin(ST_GeogFromText(CONCAT('SRID=4326;POINT(', a.location.lng, ' ', a.location.lat, ')')), ST_GeogFromText(:wkt), :meters) = true")
            ->setParameter('wkt', $wkt)
            ->setParameter('meters', $meters)
            ->orderBy('dist', 'ASC')
            ->setMaxResults($limit);

        return $qb->getQuery()->getArrayResult();
    }
}
