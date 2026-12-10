<?php

namespace App\Entity;

use App\Entity\Animal\Animal;
use App\Entity\ValueObject\Address;
use App\Entity\ValueObject\GeoPoint;
use App\Repository\OrganisationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\Criteria;
use Doctrine\Common\Collections\Selectable;
use Doctrine\ORM\Mapping\Column;
use Doctrine\ORM\Mapping\OneToMany;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use App\Traits\Entity as EntityTraits;

#[ORM\Entity(repositoryClass: OrganisationRepository::class)]
#[UniqueEntity('slug', message: 'Cette adresse est déjà prise par une autre association.')]
class Organisation
{
    use EntityTraits\IdTrait;
    use EntityTraits\DescriptionTrait;
    use TimestampableEntity;

    /**
     * Readable address of the public page, /organisation/{slug} (#71). Given from the
     * name on creation (OrganisationSlugger), editable by the association's admins.
     */
    #[Column(length: 80, unique: true)]
    #[Assert\Length(min: 3, max: 80)]
    #[Assert\Regex(pattern: '/^(?=.*[a-z])[a-z0-9]+(?:-[a-z0-9]+)*$/', message: 'Lettres minuscules sans accent, chiffres et tirets seulement (ex. les-amis-des-chats).')]
    public ?string $slug = null;

    /** What kind of association (#72): optional, shown on its page and cards. */
    #[Column(length: 30, nullable: true, enumType: AssociationKind::class)]
    public ?AssociationKind $kind = null;

    /** @var list<string> CaredSpecies values: the animals it takes care of (#72) */
    #[Column(type: 'json', options: ['default' => '[]'])]
    private array $caredSpecies = [];

    /** @return list<CaredSpecies> in the enum's order */
    public function getCaredSpecies(): array
    {
        return array_values(array_filter(CaredSpecies::cases(), fn (CaredSpecies $s) => in_array($s->value, $this->caredSpecies, true)));
    }

    /** @param iterable<CaredSpecies> $species */
    public function setCaredSpecies(iterable $species): static
    {
        $values = [];
        foreach ($species as $one) {
            $values[] = $one->value;
        }
        $this->caredSpecies = array_values(array_unique($values));

        return $this;
    }

    /** @var list<string> earlier slugs, still redirected to the current one */
    #[Column(type: 'json', options: ['default' => '[]'])]
    public private(set) array $formerSlugs = [];

    #[Column(nullable:false)]
    private string $name;

    #[Column(nullable:true)]
    private ?string $logo = null;

    #[Column(nullable:true)]
    private ?string $color = null;

    #[Column(nullable:true)]
    private ?array $images = null;

    #[Column(type:'text', nullable:true)]
    private ?string $signature = null;

    /** Whether anyone may ask to join (#113); closed, the team grows through invitation links only. */
    #[Column(options: ['default' => true])]
    public bool $openToMembers = true;

    // Public showcase (#69): all optional, shown on the association's page when filled.
    /** One sentence under the name in the banner. */
    #[Column(length: 160, nullable: true)]
    public ?string $mission = null;

    #[Column(length: 180, nullable: true)]
    public ?string $publicEmail = null;

    #[Column(length: 30, nullable: true)]
    public ?string $phone = null;

    #[Column(length: 255, nullable: true)]
    public ?string $website = null;

    #[Column(length: 255, nullable: true)]
    public ?string $facebook = null;

    #[Column(length: 255, nullable: true)]
    public ?string $instagram = null;

    /** Where the association takes in animals, e.g. "Lyon et sa métropole". */
    #[Column(length: 255, nullable: true)]
    public ?string $interventionArea = null;

    #[Column(type: 'text', nullable: true)]
    public ?string $openingHours = null;

    /** Whether the association places animals in foster families (#125); off hides fostering for its animals. */
    #[Column(options: ['default' => true])]
    public bool $offersFoster = true;

    #[OneToMany(mappedBy: 'organisation', targetEntity: Animal::class)]
    private Collection $animals;

    #[OneToMany(mappedBy: 'organisation', targetEntity: User::class, cascade: ['persist'])] // never 'remove': deleting an association keeps its members' accounts (#32)
    private Collection $users;

    #[ORM\Embedded(class: Address::class, columnPrefix: 'address_')]
    private Address $address;

    #[ORM\Embedded(class: GeoPoint::class, columnPrefix: 'geo_')]
    private GeoPoint $location;


    public function __construct()
    {
        $this->animals = new ArrayCollection();
        $this->users = new ArrayCollection();
        $this->address = new Address();
        $this->location = new GeoPoint();
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;
        return $this;
    }

    public function getLogo(): ?string
    {
        return $this->logo;
    }

    public function setLogo(?string $logo): self
    {
        $this->logo = $logo;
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

    public function getImages(): ?array
    {
        return $this->images;
    }

    public function setImages(?array $images): self
    {
        $this->images = $images;
        return $this;
    }

    /** Whether the page has anything to show in its contact panel. */
    public function hasPublicContact(): bool
    {
        foreach ([$this->publicEmail, $this->phone, $this->website, $this->facebook, $this->instagram, $this->interventionArea, $this->openingHours] as $value) {
            if ($value !== null && trim($value) !== '') {
                return true;
            }
        }

        return false;
    }

    public function getAddress(): Address
    {
        return $this->address;
    }

    /** Coordinates of its address, geocoded when it is saved (#73). */
    public function getLocation(): GeoPoint
    {
        return $this->location;
    }

    /** The address as one line for the geocoder, null when there is no city or postal code. */
    public function geocodingQuery(): ?string
    {
        $address = $this->address;
        if (trim((string) $address->city) === '' && trim((string) $address->postalCode) === '') {
            return null;
        }

        return implode(', ', array_filter([$address->line1, trim($address->postalCode . ' ' . $address->city), $address->country ?? 'FR'], fn ($part) => $part !== null && trim($part) !== ''));
    }

    /** Distance in km from a point, as the crow flies (haversine); null when the association is not located. */
    public function distanceKmFrom(float $lat, float $lng): ?float
    {
        if ($this->location->lat === null || $this->location->lng === null) {
            return null;
        }
        $rad = M_PI / 180;
        $a = sin(($this->location->lat - $lat) * $rad / 2) ** 2
            + cos($lat * $rad) * cos($this->location->lat * $rad) * sin(($this->location->lng - $lng) * $rad / 2) ** 2;

        return 6371 * 2 * asin(min(1, sqrt($a)));
    }

    public function setAddress(Address $address): self
    {
        $this->address = $address;
        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;
        return $this;
    }

    public function getSignature(): ?string
    {
        return $this->signature;
    }

    public function setSignature(?string $signature): self
    {
        $this->signature = $signature;
        return $this;
    }

    public function getAnimals(): Collection
    {
        return $this->animals;
    }

    /**
     * Animals that have not been deleted (filtered in SQL when the collection is not loaded yet).
     *
     * @return Collection<int, Animal>
     */
    public function getActiveAnimals(): Collection
    {
        /** @var Collection<int, Animal>&Selectable<int, Animal> $animals */
        $animals = $this->animals;

        return $animals->matching(
            Criteria::create()->where(Criteria::expr()->neq('status', Animal::STATUS_DELETED))
        );
    }

    public function setAnimals(Collection $animals): self
    {
        $this->animals = $animals;
        return $this;
    }

    public function getUsers(): Collection
    {
        return $this->users;
    }

    public function setUsers(Collection $users): self
    {
        $this->users = $users;
        return $this;
    }

    public function addUser(User $user, OrganisationRole $role = OrganisationRole::Volunteer): self
    {
        $this->users->add($user);
        $user->setOrganisation($this, $role);
        return $this;
    }

    /** @return list<User> */
    public function getAdmins(): array
    {
        return array_values($this->users->filter(fn (User $user) => $user->isAdminOf($this))->toArray());
    }

    public function removeUser(User $user): self
    {
        $this->users->removeElement($user);
        $user->setOrganisation(null);
        return $this;
    }

    /** Keeps the slug the page had, so links already shared keep working (#71). */
    public function rememberSlug(string $former): void
    {
        if ($former !== $this->slug && !in_array($former, $this->formerSlugs, true)) {
            $this->formerSlugs[] = $former;
        }
        $this->formerSlugs = array_values(array_diff($this->formerSlugs, [(string) $this->slug]));
    }

    #[Assert\Callback]
    public function validateSlug(ExecutionContextInterface $context): void
    {
        if ($this->slug !== null && in_array($this->slug, \App\Service\OrganisationSlugger::RESERVED, true)) {
            $context->buildViolation('Cette adresse est réservée par le site : choisis-en une autre.')->atPath('slug')->addViolation();
        }
    }
}
