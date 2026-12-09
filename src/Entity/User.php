<?php

namespace App\Entity;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\Animal\Animal;
use App\Repository\UserRepository;
use App\Traits\Entity\IdTrait;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\Criteria;
use Doctrine\Common\Collections\Selectable;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
#[UniqueEntity(fields: ['email'], message: "There is already an account with this email")]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    use IdTrait;
    use TimestampableEntity;

    public const ROLE_SUPER_ADMIN = 'ROLE_SUPER_ADMIN';

    #[ORM\Column(length: 180, unique: true)]
    public private(set) string $email;

    #[ORM\Column(nullable: false)]
    public private(set) string $name;

    #[ORM\Column(nullable: false)]
    public private(set) string $firstName;

    #[ORM\Column(type: 'json')]
    private array $roles = [];

    #[ORM\Column]
    private string $password;

    #[ORM\Column]
    public private(set) bool $isVerified = false;

    /** A disabled account cannot log in (super administration, #49). */
    #[ORM\Column(options: ['default' => true])]
    public private(set) bool $enabled = true;

    /** Profile photo: file name under public/upload/user/avatar/, null for the initials. */
    #[ORM\Column(length: 255, nullable: true)]
    public ?string $avatar = null;

    /** Also receive the notifications by email (#15). */
    #[ORM\Column(options: ['default' => true])]
    public bool $emailNotifications = true;

    #[ORM\ManyToOne(targetEntity: Organisation::class, inversedBy: 'users')]
    #[ORM\JoinColumn(name: 'organisation_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?Organisation $organisation = null;

    /** Role in the organisation (#32), null without one. */
    #[ORM\Column(nullable: true, enumType: OrganisationRole::class)]
    public private(set) ?OrganisationRole $organisationRole = null;

    #[ORM\OneToMany(mappedBy: 'manager', targetEntity: Animal::class)]
    private Collection $animals;

    #[ORM\OneToMany(mappedBy: 'adopter', targetEntity: AdoptionRequest::class)]
    private Collection $adoptionRequests;

    public function __construct()
    {
        $this->animals = new ArrayCollection();
        $this->adoptionRequests = new ArrayCollection();
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getUsername(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;
        return $this;
    }

    public function setName(string $name): static
    {
        $this->name = $name;
        return $this;
    }

    public function setFirstName(string $firstName): static
    {
        $this->firstName = $firstName;
        return $this;
    }

    public function getRoles(): array
    {
        $roles = $this->roles;
        $roles[] = 'ROLE_USER';
        return array_unique($roles);
    }

    public function setRoles(array $roles): static
    {
        $this->roles = $roles;
        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;
        return $this;
    }

    public function setIsVerified(bool $isVerified): static
    {
        $this->isVerified = $isVerified;
        return $this;
    }

    public function setEnabled(bool $enabled): static
    {
        $this->enabled = $enabled;
        return $this;
    }

    public function isSuperAdmin(): bool
    {
        return in_array(self::ROLE_SUPER_ADMIN, $this->roles, true);
    }

    public function setSuperAdmin(bool $superAdmin): static
    {
        $roles = array_values(array_diff($this->roles, [self::ROLE_SUPER_ADMIN]));
        if ($superAdmin) {
            $roles[] = self::ROLE_SUPER_ADMIN;
        }
        $this->roles = $roles;
        return $this;
    }

    public function eraseCredentials(): void {}

    public function getOrganisation(): ?Organisation
    {
        return $this->organisation;
    }

    /** Joining makes a volunteer unless said otherwise; leaving drops the role. */
    public function setOrganisation(?Organisation $organisation, OrganisationRole $role = OrganisationRole::Volunteer): static
    {
        $this->organisation = $organisation;
        $this->organisationRole = $organisation === null ? null : $role;

        return $this;
    }

    public function setOrganisationRole(OrganisationRole $role): static
    {
        if ($this->organisation === null) {
            throw new \LogicException('No role without an organisation.');
        }
        $this->organisationRole = $role;

        return $this;
    }

    public function isAdminOf(?Organisation $organisation): bool
    {
        return $organisation !== null && $this->organisation === $organisation && $this->organisationRole === OrganisationRole::Admin;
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
            Criteria::create()
                ->where(Criteria::expr()->neq('status', Animal::STATUS_DELETED))
                // #11: personal animals, and those published for the current association;
                // not those left behind in an association the user has left.
                ->andWhere($this->organisation === null
                    ? Criteria::expr()->isNull('organisation')
                    : Criteria::expr()->orX(Criteria::expr()->isNull('organisation'), Criteria::expr()->eq('organisation', $this->organisation)))
        );
    }

    public function getAdoptionRequests(): Collection
    {
        return $this->adoptionRequests;
    }
}
