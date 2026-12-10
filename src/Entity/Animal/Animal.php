<?php

namespace App\Entity\Animal;

use App\Animal\Species;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\Organisation;
use App\Entity\User;
use App\Entity\ValueObject\Address;
use App\Entity\ValueObject\GeoPoint;
use App\Repository\Animal\AnimalRepository;
use App\Traits\Entity as EntityTraits;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: AnimalRepository::class)]
#[ORM\InheritanceType('SINGLE_TABLE')]
#[ORM\DiscriminatorColumn(name: 'species', type: 'string')]
#[ORM\DiscriminatorMap(Species::DISCRIMINATOR_MAP)]
abstract class Animal
{

    use EntityTraits\IdTrait;
    use EntityTraits\DescriptionTrait;
    use EntityTraits\StatusTrait;
    use EntityTraits\AffinitiesTrait;
    use TimestampableEntity;

    const STATUS_UP_FOR_ADOPTION = 'up for adoption';
    const STATUS_ADOPTED = 'adopted';
    const STATUS_DELETED = 'deleted';



    /** Looking for an adoptive family. */
    #[ORM\Column(options: ['default' => true])]
    private bool $forAdoption = true;

    /** Looking for a foster family (famille d'accueil). */
    #[ORM\Column(options: ['default' => false])]
    private bool $forFoster = false;

    #[ORM\Column(nullable: false)]
    #[Assert\NotBlank(message: 'Veuillez ajouter un nom')]
    private string $name;

    #[ORM\Column(nullable: false)]
    #[Assert\NotBlank(message: 'Veuillez ajouter un sex')]
    private string $sex;

    #[ORM\Column(type: 'datetime', nullable: true)]
    private ?\DateTime $birthDate = null;

    #[ORM\Column(nullable: true)]
    private ?array $images = null;

    #[ORM\Column(nullable: true)]
    private ?float $weight = null;

    #[ORM\Column(nullable: true)]
    private ?string $fur = null;

    #[ORM\Column(nullable: true)]
    private ?string $color = null;

    #[ORM\Column(nullable: true)]
    private ?bool $vaccination = null;

    #[ORM\Column(nullable: false)]
    private ?bool $sterilized;

    #[ORM\Column(nullable: false)]
    private ?bool $dewormed;

    #[ORM\Column(nullable: true)]
    private ?float $price = null;

    /** Chip, tattoo, or none (#48); null when the publisher did not say. */
    #[ORM\Column(length: 10, nullable: true, enumType: IdentificationType::class)]
    public ?IdentificationType $identificationType = null;

    /** Shown in full only to those who manage the animal, and in the adoption contract. */
    #[ORM\Column(length: 20, nullable: true)]
    public ?string $identificationNumber = null;

    #[ORM\Embedded(class: Address::class, columnPrefix: 'address_')]
    private Address $address;

    #[ORM\Embedded(class: GeoPoint::class, columnPrefix: 'geo_')]
    private GeoPoint $location;


    #[ORM\ManyToOne(targetEntity: Organisation::class, inversedBy: 'animals')]
    #[ORM\JoinColumn(name: 'organisation_id', referencedColumnName: 'id')]
    private ?Organisation $organisation = null;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'animals')]
    #[ORM\JoinColumn(name: 'manager_id', referencedColumnName: 'id')]
    private UserInterface $manager;

    #[ORM\OneToMany(mappedBy: 'animal', targetEntity: AdoptionRequest::class)]
    private Collection $adoptionRequests;

    public function __construct()
    {
        $this->adoptionRequests = new ArrayCollection();
        $this->address = new Address();
        $this->location = new GeoPoint();
    }

    abstract public function getType(): string;

    public function isForAdoption(): bool
    {
        return $this->forAdoption;
    }

    public function setForAdoption(bool $forAdoption): static
    {
        $this->forAdoption = $forAdoption;

        return $this;
    }

    /** Looks for a foster family, and its association offers fostering (#125). */
    public function isForFoster(): bool
    {
        return $this->forFoster && ($this->organisation->offersFoster ?? true);
    }

    public function setForFoster(bool $forFoster): static
    {
        $this->forFoster = $forFoster;

        return $this;
    }

    #[Assert\Callback]
    public function validateIdentification(\Symfony\Component\Validator\Context\ExecutionContextInterface $context): void
    {
        $number = $this->identificationNumber;
        $violation = match ($this->identificationType) {
            // ISO 11784/11785 chip: 15 digits (250 = France).
            IdentificationType::Chip => preg_match('/^\d{15}$/', (string) $number) ? null : 'Un numéro de puce compte 15 chiffres.',
            // French tattoos: 6 or 7 characters, letters and digits (e.g. 2ABC123, ABC123).
            IdentificationType::Tattoo => preg_match('/^[A-Z0-9]{6,7}$/', (string) $number) ? null : 'Un numéro de tatouage compte 6 ou 7 lettres et chiffres.',
            IdentificationType::None, null => $number !== null ? 'Indique le type d\'identification de ce numéro.' : null,
        };
        if ($violation !== null) {
            $context->buildViolation($violation)->atPath('identificationNumber')->addViolation();
        }
    }

    /** "Puce électronique 250268500012345", for the adoption contract (#44). */
    public function getIdentification(): ?string
    {
        return match ($this->identificationType) {
            IdentificationType::Chip, IdentificationType::Tattoo => $this->identificationType->label() . ' ' . $this->identificationNumber,
            IdentificationType::None => 'Non identifié',
            null => null,
        };
    }

    /** The number with all but its last 3 characters hidden, for the public page. */
    public function getMaskedIdentificationNumber(): ?string
    {
        if ($this->identificationNumber === null) {
            return null;
        }

        return str_repeat('•', max(0, strlen($this->identificationNumber) - 3)) . substr($this->identificationNumber, -3);
    }

    #[Assert\IsTrue(message: "Indiquez si l'animal cherche une famille adoptive, une famille d'accueil, ou les deux.")]
    public function isLookingForAFamily(): bool
    {
        // The stored flag: an animal listed for fostering before its association turned it off stays valid.
        // An adopted animal no longer looks for one (#135).
        return $this->status === self::STATUS_ADOPTED || $this->forAdoption || $this->forFoster;
    }

    /**
     * Animals are never removed from the database: deleting one hides it
     * everywhere but keeps its adoption requests (and their history).
     */
    public function softDelete(): static
    {
        $this->setStatus(self::STATUS_DELETED);

        return $this;
    }

    /** Undoes softDelete(): adopted again if one of its requests ended in an adoption. */
    public function restore(): static
    {
        $adopted = $this->adoptionRequests->exists(
            fn ($key, $request) => $request->status === \App\Entity\AdoptionRequest\AdoptionRequestStatus::Adopted,
        );
        $this->setStatus($adopted ? self::STATUS_ADOPTED : self::STATUS_UP_FOR_ADOPTION);

        return $this;
    }

    public function isDeleted(): bool
    {
        return $this->status === self::STATUS_DELETED;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): Animal
    {
        $this->name = $name;
        return $this;
    }

    public function getSex(): string
    {
        return $this->sex;
    }

    public function setSex(string $sex): self
    {
        $this->sex = $sex;
        return $this;
    }

    public function getBirthDate(): ?\DateTime
    {
        return $this->birthDate;
    }

    public function setBirthDate(?\DateTime $birthDate): self
    {
        $this->birthDate = $birthDate;
        return $this;
    }

    public function getImages(): ?array
    {
        return $this->images;
    }

    public function setImages(?array $images): self
    {
        $this->images = $images;
        return $this;
    }

    public function getWeight(): ?float
    {
        return $this->weight;
    }

    public function setWeight(?float $weight): self
    {
        $this->weight = $weight;
        return $this;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function setColor(?string $color): self
    {
        $this->color = $color;
        return $this;
    }

    public function getFur(): ?string
    {
        return $this->fur;
    }

    public function setFur(?string $fur): self
    {
        $this->fur = $fur;
        return $this;
    }

    public function isVaccination(): ?bool
    {
        return $this->vaccination;
    }

    public function setVaccination(?bool $vaccination): self
    {
        $this->vaccination = $vaccination;
        return $this;
    }

    public function isSterilized(): bool
    {
        return $this->sterilized;
    }

    public function setSterilized(bool $sterilized): self
    {
        $this->sterilized = $sterilized;
        return $this;
    }

    public function isDewormed(): bool
    {
        return $this->dewormed;
    }

    public function setDewormed(bool $dewormed): self
    {
        $this->dewormed = $dewormed;
        return $this;
    }

    public function getPrice(): ?float
    {
        return $this->price;
    }

    public function setPrice(?float $price): self
    {
        $this->price = $price;
        return $this;
    }

    public function getAddress(): Address
    {
        return $this->address;
    }

    public function setAddress(Address $address): void
    {
        $this->address = $address;
    }

    public function getLocation(): GeoPoint
    {
        return $this->location;
    }

    public function setLocation(GeoPoint $location): void
    {
        $this->location = $location;
    }



    public function getOrganisation(): ?Organisation
    {
        return $this->organisation;
    }

    public function setOrganisation(?Organisation $organisation): self
    {
        $this->organisation = $organisation;
        return $this;
    }

    public function getManager(): UserInterface
    {
        return $this->manager;
    }

    public function setManager(UserInterface $manager): self
    {
        $this->manager = $manager;
        return $this;
    }

    public function addAdoptionRequest(AdoptionRequest $adoptionRequest): self
    {
        $this->adoptionRequests->add($adoptionRequest);
        $adoptionRequest->setAnimal($this);
        return $this;
    }

    /** The foster in progress, if the animal is in a foster family (#33). */
    public function currentFoster(): ?\App\Entity\AdoptionRequest\AdoptionRequest
    {
        foreach ($this->adoptionRequests as $request) {
            if ($request->status === \App\Entity\AdoptionRequest\AdoptionRequestStatus::Fostering) {
                return $request;
            }
        }

        return null;
    }
}
