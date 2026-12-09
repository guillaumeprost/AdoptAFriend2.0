<?php

namespace App\Admin;

use App\Entity\Admin\AdminLog;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/** Records a back-office action; stored with the caller's flush. */
final class AdminAudit
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function log(?User $admin, string $action, string $target): void
    {
        $this->em->persist(new AdminLog($admin, $action, $target));
    }
}
