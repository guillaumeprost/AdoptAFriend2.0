<?php

namespace App\Animal;

use App\Entity\Animal\Animal;
use App\Entity\Animal\Cat;
use App\Entity\Animal\Dog;
use App\Form\Type\Animal\AnimalType;
use App\Form\Type\Animal\CatType;
use App\Form\Type\Animal\DogType;

/**
 * The one place that declares the species (#34). Adding one: its entity class
 * (extends Animal), its form type (extends AnimalType), a case here and its line in
 * DISCRIMINATOR_MAP. The controller, the search and the templates read from here.
 */
enum Species: string
{
    case Dog = 'dog';
    case Cat = 'cat';

    /** Used by Animal's #[DiscriminatorMap]: value stored in the "species" column => class. */
    public const array DISCRIMINATOR_MAP = [
        'dog' => Dog::class,
        'cat' => Cat::class,
    ];

    public function label(): string
    {
        return match ($this) {
            self::Dog => 'Chien',
            self::Cat => 'Chat',
        };
    }

    /** Icon name of the design system. */
    public function icon(): string
    {
        return $this->value;
    }

    /** @return class-string<Animal> */
    public function entityClass(): string
    {
        return self::DISCRIMINATOR_MAP[$this->value];
    }

    /** @return class-string<AnimalType> */
    public function formType(): string
    {
        return match ($this) {
            self::Dog => DogType::class,
            self::Cat => CatType::class,
        };
    }

    public function newAnimal(): Animal
    {
        $class = $this->entityClass();

        return new $class();
    }

    public static function of(Animal $animal): self
    {
        return self::from($animal->getType());
    }

    /** @return array<string, string> label => value, for choice fields */
    public static function choices(): array
    {
        $choices = [];
        foreach (self::cases() as $species) {
            $choices[$species->label()] = $species->value;
        }

        return $choices;
    }
}
