<?php

namespace App\Entity\AdoptionRequest;

/** What the person asks for (#33): to adopt the animal, or to foster it for a while. */
enum RequestKind: string
{
    case Adoption = 'adoption';
    case Foster = 'foster';

    public function label(): string
    {
        return match ($this) {
            self::Adoption => 'Adoption',
            self::Foster => 'Accueil',
        };
    }
}
