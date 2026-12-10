<?php

namespace App\Entity\AdoptionRequest;

use App\Entity\User;
use App\Traits\Entity\IdTrait;
use Doctrine\ORM\Mapping as ORM;

/**
 * One frozen version of the contract (or foster agreement) of a request (#133):
 * the PDF is generated once, stored, and served as is from then on.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['adoptionRequest_id', 'version'])]
class ContractSnapshot
{
    use IdTrait;

    #[ORM\Column]
    public private(set) \DateTimeImmutable $createdAt;

    /** When the adopter (or foster family) agreed to this version online. */
    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $agreedAt = null;

    #[ORM\Column(length: 45, nullable: true)]
    public private(set) ?string $agreedFromIp = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'contracts')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) AdoptionRequest $adoptionRequest,
        #[ORM\Column]
        public private(set) int $version,
        /** "Contrat d'adoption" or "Convention d'accueil". */
        #[ORM\Column(length: 60)]
        public private(set) string $title,
        /** The step that froze it. */
        #[ORM\Column(enumType: AdoptionRequestStatus::class)]
        public private(set) AdoptionRequestStatus $step,
        /** SHA-256 of the stored PDF: the file served must still match it. */
        #[ORM\Column(length: 64)]
        public private(set) string $sha256,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        public private(set) ?User $createdBy = null,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function agree(string $ip): void
    {
        $this->agreedAt = new \DateTimeImmutable();
        $this->agreedFromIp = $ip;
    }

    /** Path of the PDF inside the contracts directory. */
    public function path(): string
    {
        return sprintf('%d/v%d.pdf', $this->adoptionRequest->getId(), $this->version);
    }
}
