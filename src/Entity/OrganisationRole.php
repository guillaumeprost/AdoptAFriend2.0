<?php

namespace App\Entity;

/** What a member may do in their association (#32). */
enum OrganisationRole: string
{
    /** Everything a volunteer does, plus the association's page, its team and join requests. */
    case Admin = 'admin';
    /** Publishes and manages the association's animals, handles its adoption requests. */
    case Volunteer = 'volunteer';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrateur',
            self::Volunteer => 'Bénévole',
        };
    }
}
