<?php

namespace App\Home;

use App\Entity\AdoptionRequest\AdoptionRequestStatus;
use App\Entity\Animal\Animal;
use App\Entity\Organisation;
use Doctrine\ORM\EntityManagerInterface;

/**
 * The figures of the home page's band, counted from the database (#101).
 *
 * A figure below MINIMUM is left out (no "2 adoptions réussies" at launch);
 * the band itself is hidden when none is left.
 */
final readonly class HomeStats
{
    public const int MINIMUM = 10;

    public function __construct(private EntityManagerInterface $em)
    {
    }

    /** @return list<array{value: int, label: string, tone: string}> */
    public function figures(): array
    {
        return self::visible($this->counts());
    }

    /** @return array{adoptions: int, upForAdoption: int, organisations: int} */
    public function counts(): array
    {
        return [
            'adoptions' => $this->adoptions(),
            'upForAdoption' => $this->upForAdoption(),
            'organisations' => $this->organisations(),
        ];
    }

    /**
     * @param array{adoptions: int, upForAdoption: int, organisations: int} $counts
     *
     * @return list<array{value: int, label: string, tone: string}>
     */
    public static function visible(array $counts): array
    {
        $figures = [
            ['value' => $counts['adoptions'], 'label' => 'adoptions réussies', 'tone' => 'green'],
            ['value' => $counts['upForAdoption'], 'label' => 'animaux à adopter', 'tone' => 'brand'],
            ['value' => $counts['organisations'], 'label' => 'associations partenaires', 'tone' => 'ink'],
        ];

        return array_values(array_filter($figures, fn (array $figure) => $figure['value'] >= self::MINIMUM));
    }

    /**
     * Animals that found a family: marked adopted, or adopted through a request
     * (still counted if the listing was deleted afterwards).
     */
    private function adoptions(): int
    {
        return (int) $this->em->createQuery(sprintf(
            'SELECT COUNT(DISTINCT animal.id) FROM %s animal
             LEFT JOIN animal.adoptionRequests request WITH request.status = :adoptedRequest
             WHERE animal.status = :adopted OR request.id IS NOT NULL',
            Animal::class,
        ))
            ->setParameter('adoptedRequest', AdoptionRequestStatus::Adopted)
            ->setParameter('adopted', Animal::STATUS_ADOPTED)
            ->getSingleScalarResult();
    }

    /** The same animals as the search's "à l'adoption" listing. */
    private function upForAdoption(): int
    {
        return (int) $this->em->createQuery(sprintf(
            'SELECT COUNT(animal.id) FROM %s animal WHERE animal.status NOT IN (:hidden) AND animal.forAdoption = true',
            Animal::class,
        ))
            ->setParameter('hidden', [Animal::STATUS_ADOPTED, Animal::STATUS_DELETED])
            ->getSingleScalarResult();
    }

    private function organisations(): int
    {
        return (int) $this->em->createQuery(sprintf('SELECT COUNT(organisation.id) FROM %s organisation', Organisation::class))
            ->getSingleScalarResult();
    }
}
