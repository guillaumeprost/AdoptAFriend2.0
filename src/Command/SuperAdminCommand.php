<?php

namespace App\Command;

use App\Admin\AdminAudit;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/** Gives (or takes back) the super administrator role: the way to create the first one. */
#[AsCommand(name: 'app:super-admin', description: 'Grant or revoke ROLE_SUPER_ADMIN for an account')]
final class SuperAdminCommand
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly AdminAudit $audit,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Email of the account')] string $email,
        #[Option('Revoke the role instead of granting it')] bool $revoke = false,
    ): int {
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        if (!$user instanceof User) {
            $io->error(sprintf('No account for "%s".', $email));

            return Command::FAILURE;
        }

        $user->setSuperAdmin(!$revoke);
        $this->audit->log(null, $revoke ? 'user.demote' : 'user.promote', sprintf('Utilisateur %s (#%d), en console', $user->email, $user->getId()));
        $this->em->flush();

        $io->success(sprintf('%s is %s a super administrator.', $email, $revoke ? 'no longer' : 'now'));

        return Command::SUCCESS;
    }
}
