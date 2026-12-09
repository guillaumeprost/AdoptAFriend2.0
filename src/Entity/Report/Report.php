<?php

namespace App\Entity\Report;

use App\Entity\Animal\Animal;
use App\Entity\Organisation;
use App\Entity\User;
use App\Repository\ReportRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** A listing or an association reported by a visitor, for the moderators (#43). */
#[ORM\Entity(repositoryClass: ReportRepository::class)]
#[ORM\Index(columns: ['status'])]
class Report
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    public private(set) ?Animal $animal = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    public private(set) ?Organisation $organisation = null;

    /** Null for a visitor who is not logged in, or a deleted account. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public private(set) ?User $reporter = null;

    #[ORM\Column(length: 30, enumType: ReportReason::class)]
    #[Assert\NotNull(message: 'Choisis un motif.')]
    public ?ReportReason $reason = null;

    #[ORM\Column(type: 'text')]
    #[Assert\NotBlank(message: 'Explique en quelques mots ce qui ne va pas.')]
    #[Assert\Length(max: 2000)]
    public string $message = '';

    /** To answer a visitor who is not logged in (optional). */
    #[ORM\Column(length: 180, nullable: true)]
    #[Assert\Email(message: 'Cette adresse e-mail n\'est pas valide.')]
    public ?string $contactEmail = null;

    #[ORM\Column(length: 20, enumType: ReportStatus::class)]
    public private(set) ReportStatus $status = ReportStatus::New;

    #[ORM\Column]
    public private(set) \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $handledAt = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public private(set) ?User $handledBy = null;

    private function __construct(?User $reporter)
    {
        $this->reporter = $reporter;
        $this->createdAt = new \DateTimeImmutable();
    }

    public static function ofAnimal(Animal $animal, ?User $reporter): self
    {
        $report = new self($reporter);
        $report->animal = $animal;

        return $report;
    }

    public static function ofOrganisation(Organisation $organisation, ?User $reporter): self
    {
        $report = new self($reporter);
        $report->organisation = $organisation;

        return $report;
    }

    public function close(ReportStatus $status, User $moderator): void
    {
        $this->status = $status;
        $this->handledAt = $status === ReportStatus::New ? null : new \DateTimeImmutable();
        $this->handledBy = $status === ReportStatus::New ? null : $moderator;
    }

    public function targetLabel(): string
    {
        return $this->animal !== null
            ? sprintf('Annonce « %s »', $this->animal->getName())
            : sprintf('Association « %s »', $this->organisation?->getName() ?? '?');
    }
}
