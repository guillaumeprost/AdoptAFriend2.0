<?php

namespace App\Entity\AdoptionRequest;

/**
 * The identity document the association checked before the contract (#133).
 * Only its type is kept: never its number (data minimisation).
 */
enum IdentityDocument: string
{
    case IdCard = 'id_card';
    case Passport = 'passport';
    case ResidencePermit = 'residence_permit';
    case DrivingLicence = 'driving_licence';

    public function label(): string
    {
        return match ($this) {
            self::IdCard => 'Carte nationale d\'identité',
            self::Passport => 'Passeport',
            self::ResidencePermit => 'Titre de séjour',
            self::DrivingLicence => 'Permis de conduire',
        };
    }
}
