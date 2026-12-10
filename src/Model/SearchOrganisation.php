<?php

namespace App\Model;

/** Criteria of the associations search: name, and a place with a radius (#73). */
class SearchOrganisation
{
    public const RADII = SearchAnimal::RADII;

    public ?string $name = null;

    /** City or address typed by the visitor, geocoded by the server. */
    public ?string $place = null;
    public int $radiusKm = 50;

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

    /** The criteria as query parameters, for the pagination links. */
    public function toQuery(): array
    {
        return array_filter([
            'name' => $this->hasName() ? $this->name : null,
            'place' => $this->hasPlace() ? $this->place : null,
            'radiusKm' => $this->hasPlace() ? $this->radiusKm : null,
        ], fn ($value) => $value !== null);
    }
}
