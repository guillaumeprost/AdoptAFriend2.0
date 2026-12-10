<?php

namespace App\Entity;

/**
 * The animals an association takes care of (#72). Wider than the species listed on
 * the site (App\Animal\Species): dog and cat share their values with it.
 */
enum CaredSpecies: string
{
    case Dog = 'dog';
    case Cat = 'cat';
    case SmallPets = 'small_pets';
    case Birds = 'birds';
    case Horses = 'horses';
    case FarmAnimals = 'farm_animals';
    case Wildlife = 'wildlife';

    public function label(): string
    {
        return match ($this) {
            self::Dog => 'Chiens',
            self::Cat => 'Chats',
            self::SmallPets => 'Lapins et NAC',
            self::Birds => 'Oiseaux',
            self::Horses => 'Chevaux et équidés',
            self::FarmAnimals => 'Animaux de ferme',
            self::Wildlife => 'Faune sauvage',
        };
    }
}
