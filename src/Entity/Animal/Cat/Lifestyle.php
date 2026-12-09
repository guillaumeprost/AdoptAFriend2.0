<?php

namespace App\Entity\Animal\Cat;

/** Where a cat is used to living (#34). */
enum Lifestyle: string
{
    case Indoor = 'indoor';
    case Outdoor = 'outdoor';
    case Both = 'both';

    public function label(): string
    {
        return match ($this) {
            self::Indoor => 'D\'intérieur',
            self::Outdoor => 'Avec accès à l\'extérieur',
            self::Both => 'Intérieur ou extérieur',
        };
    }
}
