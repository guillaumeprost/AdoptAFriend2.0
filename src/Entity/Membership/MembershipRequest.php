<?php

namespace App\Entity\Membership;

use App\Entity\Organisation;
use App\Entity\User;
use App\Repository\MembershipRequestRepository;
use App\Traits\Entity\IdTrait;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A user asking to join an organisation. A member of the organisation accepts or
 * refuses it; nobody becomes a member without that.
 */
#[ORM\Entity(repositoryClass: MembershipRequestRepository::class)]
#[ORM\Index(columns: ['status'])]
class MembershipRequest
{
    use IdTrait;

    #[ORM\Column]
    public private(set) \DateTimeImmutable $createdAt;

    #[ORM\Column(enumType: MembershipRequestStatus::class)]
    public private(set) MembershipRequestStatus $status = MembershipRequestStatus::Pending;

    /** Member who accepted or refused it. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public private(set) ?User $decidedBy = null;

    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $decidedAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) Organisation $organisation,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) User $user,
        #[ORM\Column(type: 'text', nullable: true)]
        #[Assert\Length(max: 1000)]
        public private(set) ?string $message = null,
        /**
         * Answers to the application form (#111), in order; older requests only have a message.
         *
         * @var list<array{label: string, value: string}>|null
         */
        #[ORM\Column(type: 'json', nullable: true)]
        public private(set) ?array $answers = null,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function isPending(): bool
    {
        return $this->status === MembershipRequestStatus::Pending;
    }

    public function close(MembershipRequestStatus $status, ?User $decidedBy = null): void
    {
        if (!$this->isPending()) {
            throw new \DomainException('Cette demande a déjà été traitée.');
        }
        $this->status = $status;
        $this->decidedBy = $decidedBy;
        $this->decidedAt = new \DateTimeImmutable();
    }
}
