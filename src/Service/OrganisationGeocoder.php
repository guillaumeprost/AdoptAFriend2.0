<?php

namespace App\Service;

use App\Entity\Organisation;

/** Places an association on the map from its address (#73), for the search by distance. */
final class OrganisationGeocoder
{
    public function __construct(private readonly GeocoderService $geocoder)
    {
    }

    /**
     * Sets the coordinates from the address; clears them when there is no address.
     * Returns false when the address could not be found (the coordinates are then cleared too).
     */
    public function locate(Organisation $organisation): bool
    {
        $location = $organisation->getLocation();
        $query = $organisation->geocodingQuery();
        $point = $query !== null ? $this->geocoder->geocode($query) : null;
        $location->lat = $point['lat'] ?? null;
        $location->lng = $point['lng'] ?? null;

        return $query === null || $point !== null;
    }
}
