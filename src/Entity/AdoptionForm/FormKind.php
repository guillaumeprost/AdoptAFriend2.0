<?php

namespace App\Entity\AdoptionForm;

/** Which requests a form is for. */
enum FormKind: string
{
    case Adoption = 'adoption';
    case Foster = 'foster';

    public function label(): string
    {
        return match ($this) {
            self::Adoption => 'Adoption',
            self::Foster => "Famille d'accueil",
        };
    }
}
