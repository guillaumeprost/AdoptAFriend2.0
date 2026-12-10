<?php

namespace App\Command;

use App\Service\AdoptionWorkflow;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Reminders for adoption requests (#134): requests left without an answer, and
 * tomorrow's meetings. Cron: once a day, e.g. at 9:00.
 */
#[AsCommand('app:adoption-requests:remind', 'Reminds associations of dormant requests, and both sides of upcoming meetings')]
final class SendAdoptionRemindersCommand
{
    public function __construct(private readonly AdoptionWorkflow $workflow)
    {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $sent = $this->workflow->sendReminders(new \DateTimeImmutable());
        $io->success(sprintf('%d relance(s) de demande sans réponse, %d rappel(s) de rencontre.', $sent['dormant'], $sent['meetings']));

        return 0;
    }
}
