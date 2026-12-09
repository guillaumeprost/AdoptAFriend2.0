<?php

namespace App\Entity\Notification;

use App\Entity\User;
use App\Repository\NotificationRepository;
use Doctrine\ORM\Mapping as ORM;

/** Something that happened for a user, shown under the bell and possibly emailed (#15). */
#[ORM\Entity(repositoryClass: NotificationRepository::class)]
#[ORM\Index(columns: ['recipient_id', 'readAt'])]
class Notification
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column]
    public private(set) \DateTimeImmutable $createdAt;

    #[ORM\Column(nullable: true)]
    public private(set) ?\DateTimeImmutable $readAt = null;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public private(set) User $recipient,
        #[ORM\Column(length: 255)]
        public private(set) string $title,
        /** Site path the notification leads to, e.g. /adoption-request/12 */
        #[ORM\Column(length: 255)]
        public private(set) string $link,
        #[ORM\Column(type: 'text', nullable: true)]
        public private(set) ?string $body = null,
    ) {
        $this->createdAt = new \DateTimeImmutable();
    }

    public function isRead(): bool
    {
        return $this->readAt !== null;
    }

    public function markRead(): void
    {
        $this->readAt ??= new \DateTimeImmutable();
    }
}
