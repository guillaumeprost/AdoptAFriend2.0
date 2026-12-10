<?php

namespace App\Entity\Membership;

use App\Entity\Organisation;
use App\Entity\OrganisationRole;
use App\Entity\User;
use App\Repository\OrganisationInvitationRepository;
use App\Traits\Entity\IdTrait;
use Doctrine\ORM\Mapping as ORM;

/**
 * A link an admin shares to bring someone into the team (#113): an unguessable
 * token, for one person, valid a week. Opening it and confirming is the admin's
 * approval: no request to review.
 */
#[ORM\Entity(repositoryClass: OrganisationInvitationRepository::class)]
class OrganisationInvitation
{
    use IdTrait;

    public const int VALID_DAYS = 7;

    #[ORM\Column(length: 64, unique: true)]
    public private(set) string $token;

    #[ORM\Column]
    public private(set) \DateTimeImmutable $createdAt;

    #[ORM\Column]
    public private(set) \DateTimeImmutable $expiresAt;

    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $usedAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public private(set) ?User $usedBy = null;

    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $revokedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Organisation $organisation,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        public private(set) ?User $createdBy,
        #[ORM\Column(enumType: OrganisationRole::class)]
        public private(set) OrganisationRole $role = OrganisationRole::Volunteer,
        /** Who it is for, as a reminder for the admins (not checked). */
        #[ORM\Column(length: 120, nullable: true)]
        public private(set) ?string $note = null,
    ) {
        $this->token = bin2hex(random_bytes(32));
        $this->createdAt = new \DateTimeImmutable();
        $this->expiresAt = $this->createdAt->modify(sprintf('+%d days', self::VALID_DAYS));
    }

    public function isUsable(\DateTimeImmutable $now = new \DateTimeImmutable()): bool
    {
        return $this->usedAt === null && $this->revokedAt === null && $now < $this->expiresAt;
    }

    public function isExpired(\DateTimeImmutable $now = new \DateTimeImmutable()): bool
    {
        return $this->usedAt === null && $this->revokedAt === null && $now >= $this->expiresAt;
    }

    public function use(User $user): void
    {
        if (!$this->isUsable()) {
            throw new \DomainException('Ce lien d\'invitation n\'est plus valable : demande-en un nouveau à l\'association.');
        }
        $this->usedAt = new \DateTimeImmutable();
        $this->usedBy = $user;
    }

    public function revoke(): void
    {
        $this->revokedAt ??= new \DateTimeImmutable();
    }
}
