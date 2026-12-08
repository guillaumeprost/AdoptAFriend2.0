<?php

namespace App\Entity;

use App\Entity\Animal\Animal;
use App\Repository\FavoriteRepository;
use App\Traits\Entity\IdTrait;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;

/** An animal a user saved to look at later ("Mes favoris"). */
#[ORM\Entity(repositoryClass: FavoriteRepository::class)]
#[ORM\UniqueConstraint(name: 'favorite_user_animal', columns: ['user_id', 'animal_id'])]
class Favorite
{
    use IdTrait;
    use TimestampableEntity;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
        public private(set) User $user,

        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'animal_id', nullable: false, onDelete: 'CASCADE')]
        public private(set) Animal $animal,
    ) {
    }
}
