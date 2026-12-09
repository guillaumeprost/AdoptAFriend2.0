<?php

namespace App\Entity\AdoptionRequest\Questionnaire;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Questions every adopter answers, so associations can sort requests quickly.
 * All columns are nullable: requests sent before the questionnaire existed have none.
 */
#[ORM\Embeddable]
final class Questionnaire
{
    #[ORM\Column(length: 20, nullable: true)]
    #[Assert\Length(max: 20)]
    public ?string $phone = null;

    #[ORM\Column(nullable: true, enumType: Housing::class)]
    #[Assert\NotNull(message: 'Indique ton type de logement')]
    public ?Housing $housing = null;

    #[ORM\Column(nullable: true)]
    #[Assert\NotNull(message: 'Indique si tu as un jardin ou un extérieur')]
    public ?bool $garden = null;

    #[ORM\Column(nullable: true, enumType: Children::class)]
    #[Assert\NotNull(message: 'Indique s\'il y a des enfants au foyer')]
    public ?Children $children = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $otherPets = null;

    #[ORM\Column(nullable: true, enumType: HoursAlone::class)]
    #[Assert\NotNull(message: 'Indique combien de temps l\'animal resterait seul')]
    public ?HoursAlone $hoursAlone = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $experience = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $availability = null;

    // --- Foster requests only (#33); checked by FosterQuestionnaireType ---

    #[ORM\Column(nullable: true, enumType: FosterDuration::class)]
    public ?FosterDuration $fosterDuration = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    public ?\DateTimeImmutable $fosterFrom = null;

    /** Can take the animal to the vet, to meet adopters… */
    #[ORM\Column(nullable: true)]
    public ?bool $canTravel = null;

    #[ORM\Column(type: 'text', nullable: true)]
    public ?string $fosterExperience = null;

    public function isFilled(): bool
    {
        return $this->housing !== null;
    }
}
