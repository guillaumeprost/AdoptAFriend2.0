<?php

namespace App\Entity\Alert;

enum AlertFrequency: string
{
    /** Checked every few minutes (cron), one email per run with new matches. */
    case Immediate = 'immediate';
    /** One digest a day. */
    case Daily = 'daily';

    public function label(): string
    {
        return match ($this) {
            self::Immediate => 'Dès qu\'un animal correspond',
            self::Daily => 'Un récapitulatif par jour',
        };
    }
}
