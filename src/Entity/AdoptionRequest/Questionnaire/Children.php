<?php

namespace App\Entity\AdoptionRequest\Questionnaire;

enum Children: string
{
    case None = 'none';
    case Under6 = 'under6';
    case Over6 = 'over6';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::None => 'Pas d\'enfant au foyer',
            self::Under6 => 'Enfants de moins de 6 ans',
            self::Over6 => 'Enfants de 6 ans et plus',
            self::Both => 'Enfants de moins et de plus de 6 ans',
        };
    }
}
