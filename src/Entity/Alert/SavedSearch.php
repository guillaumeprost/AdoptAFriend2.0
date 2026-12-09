<?php

namespace App\Entity\Alert;

use App\Entity\User;
use App\Repository\SavedSearchRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A search a user saved, and is emailed about when new animals match it (#37).
 * The criteria are the search page's query parameters.
 */
#[ORM\Entity(repositoryClass: SavedSearchRepository::class)]
class SavedSearch
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Donne un nom à ton alerte.')]
    #[Assert\Length(max: 120)]
    public string $name = '';

    #[ORM\Column(length: 20, enumType: AlertFrequency::class)]
    public AlertFrequency $frequency = AlertFrequency::Daily;

    #[ORM\Column]
    public private(set) bool $enabled = true;

    #[ORM\Column]
    public private(set) \DateTimeImmutable $createdAt;

    /** Animals published after this moment are new for the alert. */
    #[ORM\Column]
    public private(set) \DateTimeImmutable $checkedUntil;

    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $lastSentAt = null;

    /**
     * @param array<string, string|list<string>> $criteria query parameters of the search page
     */
    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) User $user,
        #[ORM\Column(type: 'json')]
        public private(set) array $criteria,
    ) {
        $this->createdAt = new \DateTimeImmutable(date('Y-m-d H:i:s'));
        $this->checkedUntil = $this->createdAt;
    }

    public function setEnabled(bool $enabled): void
    {
        // Re-enabled: only animals published from now on, not the backlog.
        if ($enabled && !$this->enabled) {
            $this->checkedUntil = new \DateTimeImmutable(date('Y-m-d H:i:s'));
        }
        $this->enabled = $enabled;
    }

    /**
     * New criteria: the alert starts again from now, it doesn't send the animals
     * already published that match them.
     *
     * @param array<string, string|list<string>> $criteria
     */
    public function changeCriteria(array $criteria): void
    {
        $this->criteria = $criteria;
        $this->checkedUntil = new \DateTimeImmutable(date('Y-m-d H:i:s'));
    }

    public function checked(\DateTimeImmutable $until, bool $sent): void
    {
        $this->checkedUntil = $until;
        if ($sent) {
            $this->lastSentAt = $until;
        }
    }
}
