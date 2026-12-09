<?php

namespace App\Alert;

use App\Entity\Alert\SavedSearch;
use App\Entity\Animal\Animal;
use App\Form\Type\Search\AnimalType;
use App\Model\SearchAnimal;
use Doctrine\Persistence\ManagerRegistry;
use App\Service\GeocoderService;
use Doctrine\ORM\Tools\Pagination\Paginator;
use Symfony\Component\Form\FormFactoryInterface;

/**
 * Turns a search page's criteria into a search, through the same form and
 * repository as the page itself (#37), so an alert finds what the page shows.
 */
final class SavedSearchMatcher
{
    /** Query parameters that are not criteria. */
    private const array IGNORED = ['page', 'pageSize'];
    /** Coordinates found when the search was saved, to avoid geocoding at every run. */
    public const string LAT = '_lat';
    public const string LNG = '_lng';

    public function __construct(
        private readonly FormFactoryInterface $forms,
        private readonly ManagerRegistry $doctrine,
        private readonly GeocoderService $geocoder,
    ) {
    }

    /**
     * The criteria worth keeping from a search page's query: known, non-empty, valid.
     *
     * @param array<string, mixed> $query
     *
     * @return array<string, string|list<string>>|null null when the criteria are invalid
     */
    public function criteriaFrom(array $query): ?array
    {
        $search = $this->search($query);
        if ($search === null) {
            return null;
        }

        $form = $this->forms->create(AnimalType::class);
        $criteria = [];
        foreach ($query as $key => $value) {
            if (in_array($key, self::IGNORED, true) || !$form->has((string) $key) || $value === '' || $value === [] || $value === null) {
                continue;
            }
            $criteria[(string) $key] = is_array($value) ? array_values(array_map('strval', $value)) : (string) $value;
        }
        if ($search->hasPlace()) {
            $point = $this->geocoder->geocode($search->place . ', France');
            if ($point !== null) {
                $criteria[self::LAT] = (string) $point['lat'];
                $criteria[self::LNG] = (string) $point['lng'];
            }
        }

        return $criteria;
    }

    /** @param array<string, mixed> $criteria */
    public function search(array $criteria): ?SearchAnimal
    {
        $search = new SearchAnimal();
        $form = $this->forms->create(AnimalType::class, $search);
        $form->submit(array_diff_key($criteria, array_flip([self::LAT, self::LNG, ...self::IGNORED])), false);
        if (!$form->isValid()) {
            return null;
        }
        if (isset($criteria[self::LAT], $criteria[self::LNG])) {
            $search->geoLat = (float) $criteria[self::LAT];
            $search->geoLng = (float) $criteria[self::LNG];
        }

        return $search;
    }

    /**
     * Animals published since the alert was last checked, until $until, that match it.
     *
     * @return Paginator<Animal>
     */
    public function newMatches(SavedSearch $savedSearch, \DateTimeImmutable $until, int $limit = 10): Paginator
    {
        $search = $this->search($savedSearch->criteria) ?? new SearchAnimal();
        // [checkedUntil, until): each animal is in exactly one run's window.
        $search->createdAfter = $savedSearch->checkedUntil;
        $search->createdBefore = $until;

        /** @var \App\Repository\Animal\AnimalRepository $animals */
        $animals = $this->doctrine->getRepository(Animal::class);

        return $animals->findBySearch($search, 1, $limit);
    }

    /**
     * A short name for the alert, from its criteria: "Chiens · Lyon (50 km)".
     *
     * @param array<string, string|list<string>> $criteria
     */
    public function describe(array $criteria): string
    {
        $parts = [];
        $parts[] = match ($criteria['type'] ?? null) {
            'dog' => 'Chiens',
            'cat' => 'Chats',
            default => 'Tous les animaux',
        };
        if (($criteria['listing'] ?? null) === SearchAnimal::LISTING_FOSTER) {
            $parts[] = 'famille d\'accueil';
        }
        if (is_string($criteria['name'] ?? null)) {
            $parts[] = '« ' . $criteria['name'] . ' »';
        }
        if (is_string($criteria['place'] ?? null)) {
            $parts[] = sprintf('%s (%s km)', $criteria['place'], is_string($criteria['radiusKm'] ?? null) ? $criteria['radiusKm'] : '50');
        }

        return mb_substr(implode(' · ', $parts), 0, 120);
    }
}
