<?php

namespace App\Entity\AdoptionRequest\Questionnaire;

/** How long a foster family can keep an animal (#33). */
enum FosterDuration: string
{
    case Weeks = 'weeks';
    case Months = 'months';
    case Long = 'long';
    case UntilAdoption = 'until_adoption';

    public function label(): string
    {
        return match ($this) {
            self::Weeks => 'Quelques semaines',
            self::Months => '1 à 3 mois',
            self::Long => 'Plus de 3 mois',
            self::UntilAdoption => 'Jusqu\'à son adoption',
        };
    }
}
