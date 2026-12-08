<?php

namespace App\Entity\AdoptionRequest\Questionnaire;

enum Housing: string
{
    case House = 'house';
    case Apartment = 'apartment';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::House => 'Maison',
            self::Apartment => 'Appartement',
            self::Other => 'Autre',
        };
    }
}
