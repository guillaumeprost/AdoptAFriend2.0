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
use App\Traits\Entity as EntityTraits;

#[ORM\Entity(repositoryClass: OrganisationRepository::class)]
class Organisation
{
    use EntityTraits\IdTrait;
    use EntityTraits\DescriptionTrait;
    use TimestampableEntity;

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
}
