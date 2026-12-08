<?php

namespace App\Entity\AdoptionRequest\Questionnaire;

/** How long the animal would stay alone on a usual day. */
enum HoursAlone: string
{
    case UpTo2 = '0-2';
    case From2To4 = '2-4';
    case From4To6 = '4-6';
    case MoreThan6 = '6+';

    public function label(): string
    {
        return match ($this) {
            self::UpTo2 => 'Moins de 2 h',
            self::From2To4 => 'Entre 2 et 4 h',
            self::From4To6 => 'Entre 4 et 6 h',
            self::MoreThan6 => 'Plus de 6 h',
        };
    }
}
