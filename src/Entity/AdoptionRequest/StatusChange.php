<?php

namespace App\Entity\AdoptionRequest;

use App\Entity\User;
use App\Traits\Entity\IdTrait;
use Doctrine\ORM\Mapping as ORM;

/**
 * One step of an adoption request's history: who moved it, from which step to
 * which, when, and an optional message shown to the adopter.
 */
#[ORM\Entity]
class StatusChange
{
    use IdTrait;

    #[ORM\Column]
    public private(set) \DateTimeImmutable $createdAt;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'statusChanges')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) AdoptionRequest $adoptionRequest,

        /** Null for the creation of the request. */
        #[ORM\Column(name: 'fromStatus', nullable: true, enumType: AdoptionRequestStatus::class)]
        public private(set) ?AdoptionRequestStatus $from,

        #[ORM\Column(name: 'toStatus', enumType: AdoptionRequestStatus::class)]
        public private(set) AdoptionRequestStatus $to,

        /** Null when the change was automatic (e.g. closed because the animal was adopted). */
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        public private(set) ?User $author,

        #[ORM\Column(type: 'text', nullable: true)]
        public private(set) ?string $note = null,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }
}
