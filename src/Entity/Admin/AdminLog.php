<?php

namespace App\Entity\Admin;

use App\Entity\User;
use App\Repository\AdminLogRepository;
use Doctrine\ORM\Mapping as ORM;

/** One sensitive action taken in the back-office: who, when, what (#49). */
#[ORM\Entity(repositoryClass: AdminLogRepository::class)]
#[ORM\Index(columns: ['createdAt'])]
class AdminLog
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    public private(set) ?int $id = null;

    #[ORM\Column]
    public private(set) \DateTimeImmutable $createdAt;

    /** Kept as text: the log must outlive the accounts it mentions. */
    #[ORM\Column(length: 180)]
    public private(set) string $adminEmail;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
        public private(set) ?User $admin,
        /** e.g. user.disable, animal.restore */
        #[ORM\Column(length: 50)]
        public private(set) string $action,
        /** Human readable target, e.g. "Utilisateur jean@x.fr (#12)" */
        #[ORM\Column(length: 255)]
        public private(set) string $target,
    ) {
        $this->createdAt = new \DateTimeImmutable();
        $this->adminEmail = $admin !== null ? $admin->email : 'console';
    }
}
