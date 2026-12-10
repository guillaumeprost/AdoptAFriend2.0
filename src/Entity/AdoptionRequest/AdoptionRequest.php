<?php

namespace App\Entity\AdoptionRequest;

use App\Entity\ValueObject\Address;
use App\Entity\AdoptionRequest\Questionnaire\FosterDuration;
use SortDirection;
use App\Entity\AdoptionRequest\Questionnaire\Questionnaire;
use App\Entity\Animal\Animal;
use App\Entity\User;
use App\Repository\AdoptionRequest\AdoptionRequestRepository;
use App\Traits\Entity as EntityTraits;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Timestampable\Traits\TimestampableEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A user's request to adopt an animal. Its steps are in AdoptionRequestStatus;
 * changes go through App\Service\AdoptionWorkflow so they are checked and recorded.
 */
#[ORM\Entity(repositoryClass: AdoptionRequestRepository::class)]
class AdoptionRequest
{
    use EntityTraits\IdTrait;
    use EntityTraits\DescriptionTrait;
    use TimestampableEntity;

    #[ORM\Column(enumType: AdoptionRequestStatus::class)]
    public private(set) AdoptionRequestStatus $status = AdoptionRequestStatus::New;

    /** Adoption or foster (#33); set once, when the request is sent. */
    #[ORM\Column(length: 20, enumType: RequestKind::class, options: ['default' => 'adoption'])]
    public private(set) RequestKind $kind = RequestKind::Adoption;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'adoptionRequests')]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id')]
    private User $adopter;

    #[ORM\ManyToOne(targetEntity: Animal::class, inversedBy: 'adoptionRequests')]
    #[ORM\JoinColumn(name: 'animal_id', referencedColumnName: 'id')]
    private Animal $animal;

    #[ORM\Embedded(class: Questionnaire::class, columnPrefix: 'q_')]
    #[Assert\Valid]
    public Questionnaire $questionnaire;

    /** The association's form used for this request (#35), null for the standard questionnaire. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    public private(set) ?\App\Entity\AdoptionForm\AdoptionForm $form = null;

    /**
     * Answers to that form, with the questions as they were when answered.
     *
     * @var list<array{label: string, type: string, value: string|list<string>|null}>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    public private(set) ?array $answers = null;

    /** A foster's dates (#121): set when it starts, ends, or by the association for the planned end. */
    /** Days without an answer from the association before a request counts as dormant (#134). */
    public const int DORMANT_AFTER_DAYS = 7;

    /**
     * Last time the association answered: the request was sent, moved by someone
     * else than the adopter, or got a message from the association (#134).
     */
    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $lastAnswerAt = null;

    /** Last reminder sent to the association about this dormant request. */
    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $remindedAt = null;

    /** Planned meeting with the family, at the "Rencontre" step (#134). */
    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $meetingAt = null;

    #[ORM\Column(nullable: true)]
    public ?\DateTimeImmutable $meetingRemindedAt = null;

    /** The adopter's postal address, given for the contract (#133). */
    #[ORM\Embedded(class: Address::class, columnPrefix: 'adopter_address_')]
    public Address $adopterAddress;

    /** The identity document the association checked (#133): its type only, never its number. */
    #[ORM\Column(length: 30, nullable: true, enumType: IdentityDocument::class)]
    public private(set) ?IdentityDocument $identityDocument = null;

    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $identityCheckedAt = null;

    /** @var Collection<int, ContractSnapshot> frozen contract versions (#133), oldest first */
    #[ORM\OneToMany(targetEntity: ContractSnapshot::class, mappedBy: 'adoptionRequest')]
    #[ORM\OrderBy(['version' => 'ASC'])]
    private Collection $contracts;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    public private(set) ?\DateTimeImmutable $fosterStartedAt = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    public ?\DateTimeImmutable $fosterPlannedEndAt = null;

    #[ORM\Column(type: 'date_immutable', nullable: true)]
    public private(set) ?\DateTimeImmutable $fosterEndedAt = null;

    /** @var Collection<int, Comment> */
    #[ORM\OneToMany(mappedBy: 'adoptionRequest', targetEntity: Comment::class, orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => SortDirection::Ascending, 'id' => SortDirection::Ascending])]
    private Collection $comments;

    /** @var Collection<int, StatusChange> */
    #[ORM\OneToMany(mappedBy: 'adoptionRequest', targetEntity: StatusChange::class, cascade: ['persist'])]
    #[ORM\OrderBy(['createdAt' => SortDirection::Ascending, 'id' => SortDirection::Ascending])]
    private Collection $statusChanges;

    /** @param list<array{label: string, type: string, value: string|list<string>|null}> $answers */
    public function answerForm(\App\Entity\AdoptionForm\AdoptionForm $form, array $answers): void
    {
        $this->form = $form;
        $this->answers = $answers;
    }

    /** Phone to reach the adopter: from the standard questionnaire or the association's form. */
    public function phone(): ?string
    {
        if ($this->questionnaire->phone) {
            return $this->questionnaire->phone;
        }
        foreach ($this->answers ?? [] as $answer) {
            if ($answer['type'] === 'phone' && is_string($answer['value']) && $answer['value'] !== '') {
                return $answer['value'];
            }
        }

        return null;
    }

    public function __construct()
    {
        $this->comments = new ArrayCollection();
        $this->contracts = new ArrayCollection();
        $this->adopterAddress = new Address();
        $this->statusChanges = new ArrayCollection();
        $this->questionnaire = new Questionnaire();
    }

    /**
     * Moves the request to another step and records it in the history.
     * Use AdoptionWorkflow, which checks the step is allowed and handles side effects.
     */
    public function moveTo(AdoptionRequestStatus $to, ?User $author, ?string $note = null): StatusChange
    {
        $from = $this->statusChanges->isEmpty() ? null : $this->status;
        $change = new StatusChange($this, $from, $to, $author, $note);
        $this->statusChanges->add($change);
        $this->status = $to;
        $this->recordFosterDates($from, $to);
        if ($from === null || !isset($this->adopter) || $author !== $this->adopter) {
            $this->lastAnswerAt = $change->createdAt;
        }
        if ($to !== AdoptionRequestStatus::Meeting) {
            $this->meetingAt = null;
        }

        return $change;
    }

    /**
     * Position in the progress bar (index in AdoptionRequestStatus::MAIN_PATH).
     * For a refused or cancelled request: the furthest step it had reached.
     */
    public function progressIndex(): int
    {
        $path = $this->mainPath();
        $index = array_search($this->status, $path, true);
        if ($index !== false) {
            return $index;
        }

        $furthest = 0;
        foreach ($this->statusChanges as $change) {
            $furthest = max($furthest, (int) array_search($change->to, $path, true));
        }

        return $furthest;
    }

    /** @return list<AdoptionRequestStatus> the steps of the progress bar */
    public function mainPath(): array
    {
        // A foster family that adopts: the foster path, ending on "Adopté !".
        if ($this->kind === RequestKind::Foster && $this->status === AdoptionRequestStatus::Adopted) {
            return [...array_slice(AdoptionRequestStatus::FOSTER_PATH, 0, 4), AdoptionRequestStatus::Adopted];
        }

        return AdoptionRequestStatus::mainPath($this->kind);
    }

    public function setKind(RequestKind $kind): static
    {
        if (!$this->statusChanges->isEmpty()) {
            throw new \LogicException('The kind of a request is set before it is sent.');
        }
        $this->kind = $kind;

        return $this;
    }

    /**
     * The foster's dates follow its steps (#121): the start is kept when a foster
     * ended by mistake is reopened, the end is cleared then.
     */
    private function recordFosterDates(?AdoptionRequestStatus $from, AdoptionRequestStatus $to): void
    {
        $today = new \DateTimeImmutable('today');
        if ($to === AdoptionRequestStatus::Fostering) {
            $this->fosterStartedAt ??= $today;
            $this->fosterEndedAt = null;
            $this->fosterPlannedEndAt ??= self::plannedEnd($this->fosterStartedAt, $this->questionnaire->fosterDuration);
        } elseif ($from === AdoptionRequestStatus::Fostering) {
            // Ended, or adopted by the foster family itself.
            $this->fosterEndedAt = $today;
        }
    }

    /** Planned end from the duration the family offered; none when open-ended. */
    public static function plannedEnd(\DateTimeImmutable $start, ?FosterDuration $duration): ?\DateTimeImmutable
    {
        return match ($duration) {
            FosterDuration::Weeks => $start->modify('+4 weeks'),
            FosterDuration::Months => $start->modify('+3 months'),
            default => null,
        };
    }

    /** Days the animal has spent (or spends) in this foster family, null before it starts. */
    public function fosterDays(): ?int
    {
        if ($this->fosterStartedAt === null) {
            return null;
        }

        return (int) $this->fosterStartedAt->diff($this->fosterEndedAt ?? new \DateTimeImmutable('today'))->days;
    }

    public function isFoster(): bool
    {
        return $this->kind === RequestKind::Foster;
    }

    public function checkIdentity(?IdentityDocument $document): void
    {
        $this->identityDocument = $document;
        $this->identityCheckedAt = $document !== null ? new \DateTimeImmutable() : null;
    }

    public function hasAdopterAddress(): bool
    {
        return trim((string) $this->adopterAddress->line1) !== '' && trim((string) $this->adopterAddress->postalCode) !== '' && trim((string) $this->adopterAddress->city) !== '';
    }

    /** @return Collection<int, ContractSnapshot> */
    public function getContracts(): Collection
    {
        return $this->contracts;
    }

    /** The latest frozen version of the document titled $title, if any. */
    public function latestContract(string $title): ?ContractSnapshot
    {
        $latest = null;
        foreach ($this->contracts as $contract) {
            if ($contract->title === $title && ($latest === null || $contract->version > $latest->version)) {
                $latest = $contract;
            }
        }

        return $latest;
    }

    public function addContract(ContractSnapshot $contract): void
    {
        $this->contracts->add($contract);
    }

    /** Plans (or clears) the meeting; a new date gets its own reminder. */
    public function planMeeting(?\DateTimeImmutable $at): void
    {
        $this->meetingAt = $at;
        $this->meetingRemindedAt = null;
    }

    /** Whether the request waits for the association's answer: sent or under study, untouched for a while. */
    public function isDormant(?\DateTimeImmutable $now = null): bool
    {
        return $this->dormantDays($now) !== null;
    }

    /** Days the family has been waiting for an answer, when the request is dormant (#134); null otherwise. */
    public function dormantDays(?\DateTimeImmutable $now = null): ?int
    {
        if ($this->lastAnswerAt === null || !in_array($this->status, [AdoptionRequestStatus::New, AdoptionRequestStatus::Reviewing], true)) {
            return null;
        }
        $days = (int) $this->lastAnswerAt->diff($now ?? new \DateTimeImmutable())->days;

        return $days >= self::DORMANT_AFTER_DAYS ? $days : null;
    }

    public function isOpen(): bool
    {
        return $this->status->isOpen();
    }

    public function lastChange(): ?StatusChange
    {
        $last = $this->statusChanges->last();

        return $last instanceof StatusChange ? $last : null;
    }

    /** @return Collection<int, StatusChange> */
    public function getStatusChanges(): Collection
    {
        return $this->statusChanges;
    }

    public function getAdopter(): User
    {
        return $this->adopter;
    }

    public function setAdopter(User $adopter): static
    {
        $this->adopter = $adopter;
        return $this;
    }

    public function getAnimal(): Animal
    {
        return $this->animal;
    }

    public function setAnimal(Animal $animal): static
    {
        $this->animal = $animal;
        return $this;
    }

    /** @return Collection<int, Comment> */
    public function getComments(): Collection
    {
        return $this->comments;
    }

    public function addComment(Comment $comment): static
    {
        if (!$this->comments->contains($comment)) {
            $this->comments->add($comment);
            $comment->setAdoptionRequest($this);
            if (!$comment->internal && $comment->getAuthor() !== $this->adopter) {
                $this->lastAnswerAt = new \DateTimeImmutable();
            }
        }
        return $this;
    }
}
