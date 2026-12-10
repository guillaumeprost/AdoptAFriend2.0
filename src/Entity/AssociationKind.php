<?php

namespace App\Entity;

/** What kind of association it is (#72). */
enum AssociationKind: string
{
    case Shelter = 'shelter';
    case FosterNetwork = 'foster_network';
    case Protection = 'protection';
    case Sanctuary = 'sanctuary';

    public function label(): string
    {
        return match ($this) {
            self::Shelter => 'Refuge',
            self::FosterNetwork => 'Réseau de familles d\'accueil',
            self::Protection => 'Association de protection animale',
            self::Sanctuary => 'Sanctuaire',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::Shelter => 'Les animaux sont accueillis dans vos locaux.',
            self::FosterNetwork => 'Les animaux vivent chez des familles d\'accueil, sans refuge.',
            self::Protection => 'Sauvetages, stérilisations, sensibilisation… avec ou sans refuge.',
            self::Sanctuary => 'Les animaux y finissent leur vie, peu ou pas d\'adoptions.',
        };
    }
}
