<?php

namespace App\Model;

use App\Entity\AssociationKind;
use App\Entity\CaredSpecies;

/** Criteria of the associations search: name, and a place with a radius (#73), and what they do (#74). */
class SearchOrganisation
{
    public const RADII = SearchAnimal::RADII;

    public ?string $name = null;

    /** City or address typed by the visitor, geocoded by the server. */
    public ?string $place = null;
    public int $radiusKm = 50;

    // Filters (#74)
    public ?CaredSpecies $species = null;
    public ?AssociationKind $kind = null;
    public bool $offersFoster = false;
    public bool $hasAnimals = false;
    public bool $recruiting = false;

    /** Set by the controller from $place. */
    public ?float $geoLat = null;
    public ?float $geoLng = null;

    public function hasName(): bool
    {
        return $this->name !== null && trim($this->name) !== '';
    }

    public function hasPlace(): bool
    {
        return $this->place !== null && trim($this->place) !== '';
    }

    public function hasCoordinates(): bool
    {
        return $this->geoLat !== null && $this->geoLng !== null;
    }

    /**
     * The criteria as query parameters, for the pagination links.
     *
     * @return array<string, string|int>
     */
    public function toQuery(): array
    {
        return array_filter([
            'name' => $this->hasName() ? $this->name : null,
            'place' => $this->hasPlace() ? $this->place : null,
            'radiusKm' => $this->hasPlace() ? $this->radiusKm : null,
            'species' => $this->species?->value,
            'kind' => $this->kind?->value,
            'offersFoster' => $this->offersFoster ? '1' : null,
            'hasAnimals' => $this->hasAnimals ? '1' : null,
            'recruiting' => $this->recruiting ? '1' : null,
        ], fn ($value) => $value !== null);
    }

    /** Whether a filter of #74 is on, to open the filters panel. */
    public function hasFilters(): bool
    {
        return $this->species !== null || $this->kind !== null || $this->offersFoster || $this->hasAnimals || $this->recruiting;
    }
}
