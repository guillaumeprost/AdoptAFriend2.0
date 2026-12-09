<?php

namespace App\Entity\Report;

enum ReportReason: string
{
    case Fraud = 'fraud';
    case Abuse = 'abuse';
    case Duplicate = 'duplicate';
    case Inappropriate = 'inappropriate';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Fraud => 'Fraude ou arnaque (vente déguisée, demande d\'argent…)',
            self::Abuse => 'Maltraitance suspectée',
            self::Duplicate => 'Annonce en double',
            self::Inappropriate => 'Contenu inapproprié',
            self::Other => 'Autre',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Fraud => 'Fraude',
            self::Abuse => 'Maltraitance',
            self::Duplicate => 'Doublon',
            self::Inappropriate => 'Contenu inapproprié',
            self::Other => 'Autre',
        };
    }
}
