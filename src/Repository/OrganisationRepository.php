<?php

namespace App\Repository;

use SortDirection;
use App\Model\SearchOrganisation;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\Tools\Pagination\Paginator;

class OrganisationRepository extends EntityRepository
{
    public function findBySearch(
        SearchOrganisation $searchOrganisation,
        int $page = 1,
        int $pageSize = 20
    ): Paginator {
        $queryBuilder = $this->createQueryBuilder('organisation');

        if ($searchOrganisation->hasName()) {
            $queryBuilder->andWhere('LOWER(organisation.name) LIKE :name')
                ->setParameter('name', '%' . mb_strtolower(addcslashes(trim((string) $searchOrganisation->name), '%_')) . '%');
        }
        // Within the radius, nearest first (#73), as the animals search does.
        if ($searchOrganisation->hasCoordinates()) {
            $point = "ST_GeogFromText(CONCAT('SRID=4326;POINT(', organisation.location.lng, ' ', organisation.location.lat, ')'))";
            $queryBuilder
                ->andWhere('organisation.location.lat IS NOT NULL AND organisation.location.lng IS NOT NULL')
                ->addSelect("ST_Distance($point, ST_GeogFromText(:wkt)) AS HIDDEN dist")
                ->andWhere("ST_DWithin($point, ST_GeogFromText(:wkt), :meters) = true")
                ->setParameter('wkt', sprintf('SRID=4326;POINT(%F %F)', $searchOrganisation->geoLng, $searchOrganisation->geoLat))
                ->setParameter('meters', $searchOrganisation->radiusKm * 1000)
                ->addOrderBy('dist', SortDirection::Ascending);
        }
        $queryBuilder->addOrderBy('organisation.name', SortDirection::Ascending)->addOrderBy('organisation.id', SortDirection::Ascending);

        $query = $queryBuilder->getQuery();
        $query
            ->setFirstResult($pageSize * ($page - 1))
            ->setMaxResults($pageSize);

        return new Paginator($query);
    }

    public function findLasts(int $pageSize = 4): array
    {
        return $this
            ->createQueryBuilder('organisation')
            ->addOrderBy('organisation.createdAt', SortDirection::Ascending)
            ->setMaxResults($pageSize)
            ->getQuery()
            ->getResult();
    }
}
