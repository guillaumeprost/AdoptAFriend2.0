<?php

namespace App\Entity\Animal;

/** How an animal is identified (#48); compulsory in France to give a dog or a cat away. */
enum IdentificationType: string
{
    case Chip = 'chip';
    case Tattoo = 'tattoo';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Chip => 'Puce électronique',
            self::Tattoo => 'Tatouage',
            self::None => 'Non identifié',
        };
    }
}
