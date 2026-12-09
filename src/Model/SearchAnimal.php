<?php

namespace App\Model;

/**
 * Criteria of the animal search. Read from the query string (GET), so a search
 * can be shared and survives pagination. A null / empty criterion is ignored.
 */
class SearchAnimal
{
    public const LISTING_ADOPTION = 'adoption';
    public const LISTING_FOSTER = 'foster';
    public const LISTINGS = [self::LISTING_ADOPTION, self::LISTING_FOSTER];

    public const YES = 'yes';
    public const NO = 'no';

    public const GOOD_WITH_CHILDREN = 'children';
    public const GOOD_WITH_CATS = 'cats';
    public const GOOD_WITH_DOGS = 'dogs';

    public const RADII = [10, 25, 50, 100, 200];

    /** null = every animal; otherwise one of LISTINGS. */
    public ?string $listing = null;

    /** Species: Dog::DISCRIMINATOR or Cat::DISCRIMINATOR. */
    public ?string $type = null;

    public ?string $name = null;

    public ?string $sex = null;

    /** Dogs only (Dog::$size). */
    public ?string $size = null;

    public ?string $fur = null;

    public ?string $color = null;

    /** self::YES, self::NO or null for "peu importe". */
    public ?string $vaccination = null;
    public ?string $sterilized = null;
    public ?string $dewormed = null;

    /** Cats only (#34). */
    public ?\App\Entity\Animal\Cat\Lifestyle $lifestyle = null;

    public const PROVIDER_ORGANISATION = 'organisation';
    public const PROVIDER_INDIVIDUAL = 'individual';

    /** Who offers the animal (#11): PROVIDER_* or null for "peu importe". */
    public ?string $provider = null;

    /** @var list<string> GOOD_WITH_* the animal must get along with */
    public array $goodWith = [];

    /** City or address typed by the visitor, geocoded by the server. */
    public ?string $place = null;
    public int $radiusKm = 50;

    /** Set by the controller from $place. */
    public ?float $geoLat = null;
    public ?float $geoLng = null;

    /** Only animals published after this moment (saved-search alerts, #37); not a form field. */
    public ?\DateTimeImmutable $createdAfter = null;
    /** …and before this one (exclusive): together, a half-open window [after, before). */
    public ?\DateTimeImmutable $createdBefore = null;

    public function hasPlace(): bool
    {
        return $this->place !== null && trim($this->place) !== '';
    }

    public function hasCoordinates(): bool
    {
        return $this->geoLat !== null && $this->geoLng !== null;
    }
}
