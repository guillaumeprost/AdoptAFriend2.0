<?php

namespace App\Entity\Animal;

use App\Repository\Animal\CatRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: CatRepository::class)]
class Cat extends Animal
{
    const DISCRIMINATOR = 'cat';
    const LABEL = 'Chat';

    #[ORM\Column(nullable: true, enumType: Cat\Lifestyle::class)]
    public ?Cat\Lifestyle $lifestyle = null;

    /** Tested for FIV (feline AIDS) and FeLV (feline leukaemia). */
    #[ORM\Column(nullable: true)]
    public ?bool $fivFelvTested = null;

    public function getType(): string
    {
        return self::DISCRIMINATOR;
    }
}
