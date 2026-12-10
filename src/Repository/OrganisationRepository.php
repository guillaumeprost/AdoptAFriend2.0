<?php

namespace App\Repository;

use SortDirection;
use App\Model\SearchOrganisation;
use App\Entity\Animal\Animal;
use App\Entity\Organisation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\ORM\Tools\Pagination\Paginator;

/** @extends ServiceEntityRepository<Organisation> */
class OrganisationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Organisation::class);
    }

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
        // What they do (#74)
        if ($searchOrganisation->species !== null) {
            $ids = $this->getEntityManager()->getConnection()->fetchFirstColumn(
                'SELECT id FROM organisation WHERE jsonb_exists(caredSpecies::jsonb, :species)',
                ['species' => $searchOrganisation->species->value],
            );
            $queryBuilder->andWhere('organisation.id IN (:speciesIds)')->setParameter('speciesIds', $ids === [] ? [0] : $ids);
        }
        if ($searchOrganisation->kind !== null) {
            $queryBuilder->andWhere('organisation.kind = :kind')->setParameter('kind', $searchOrganisation->kind);
        }
        if ($searchOrganisation->offersFoster) {
            $queryBuilder->andWhere('organisation.offersFoster = true');
        }
        if ($searchOrganisation->recruiting) {
            $queryBuilder->andWhere('organisation.openToMembers = true');
        }
        if ($searchOrganisation->hasAnimals) {
            $queryBuilder->andWhere(sprintf(
                'EXISTS (SELECT available.id FROM %s available WHERE available.organisation = organisation AND available.status NOT IN (:gone) AND (available.forAdoption = true OR available.forFoster = true))',
                Animal::class,
            ))->setParameter('gone', [Animal::STATUS_ADOPTED, Animal::STATUS_DELETED]);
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

    public function findOneBySlug(string $slug): ?Organisation
    {
        return $this->findOneBy(['slug' => $slug]);
    }

    /** The association that used this slug before changing it (#71). */
    public function findOneByFormerSlug(string $slug): ?Organisation
    {
        $id = $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT id FROM organisation WHERE jsonb_exists(formerSlugs::jsonb, :slug) LIMIT 1',
            ['slug' => $slug],
        );

        return $id === false ? null : $this->find((int) $id);
    }
}
