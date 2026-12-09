<?php

namespace App\Entity\Report;

enum ReportStatus: string
{
    case New = 'new';
    case Handled = 'handled';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Nouveau',
            self::Handled => 'Traité',
            self::Rejected => 'Rejeté',
        };
    }
}
