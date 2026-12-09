<?php

namespace App\Command;

use App\Alert\SavedSearchMatcher;
use App\Entity\Alert\AlertFrequency;
use App\Repository\SavedSearchRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Emails users about new animals matching their saved searches (#37).
 * Cron: every 10 minutes with --frequency=immediate, once a day with --frequency=daily.
 */
#[AsCommand('app:alerts:send', 'Emails new animals matching the saved searches')]
final class SendSearchAlertsCommand
{
    public function __construct(
        private readonly SavedSearchRepository $searches,
        private readonly SavedSearchMatcher $matcher,
        private readonly EntityManagerInterface $em,
        private readonly MailerInterface $mailer,
        private readonly UrlGeneratorInterface $urls,
        private readonly UriSigner $signer,
        private readonly LoggerInterface $logger,
        #[Autowire(param: 'app.mailer_from')]
        private readonly string $from,
    ) {
    }

    public function __invoke(SymfonyStyle $io, #[Option('immediate or daily')] string $frequency = 'immediate'): int
    {
        $frequency = AlertFrequency::tryFrom($frequency);
        if ($frequency === null) {
            $io->error('--frequency must be "immediate" or "daily".');

            return 1;
        }

        $sent = 0;
        foreach ($this->searches->findEnabled($frequency) as $search) {
            // Whole seconds, as stored: the next run starts exactly where this one stops.
            $now = new \DateTimeImmutable(date('Y-m-d H:i:s'));
            $matches = $this->matcher->newMatches($search, $now);
            $total = count($matches);
            if ($total > 0) {
                $unsubscribe = $this->signer->sign(
                    $this->urls->generate('alert_unsubscribe', ['id' => $search->id], UrlGeneratorInterface::ABSOLUTE_URL),
                    // Every alert email carries a fresh link; an old one stops working after a year.
                    new \DateInterval('P1Y'),
                );
                $criteria = array_diff_key($search->criteria, array_flip([SavedSearchMatcher::LAT, SavedSearchMatcher::LNG]));
                $email = (new TemplatedEmail())
                    ->from(Address::create($this->from))
                    ->to(new Address($search->user->email, $search->user->firstName))
                    ->subject(sprintf('%d nouvel%s animal%s pour « %s »', $total, $total > 1 ? 's' : '', $total > 1 ? 'aux' : '', $search->name))
                    ->htmlTemplate('emails/search_alert.html.twig')
                    ->context([
                        'search' => $search,
                        'animals' => iterator_to_array($matches),
                        'total' => $total,
                        'searchUrl' => $this->urls->generate('animal_search', $criteria, UrlGeneratorInterface::ABSOLUTE_URL),
                        'unsubscribeUrl' => $unsubscribe,
                    ]);
                $email->getHeaders()->addTextHeader('List-Unsubscribe', '<' . $unsubscribe . '>');
                try {
                    $this->mailer->send($email);
                    ++$sent;
                } catch (TransportExceptionInterface $e) {
                    // Not marked as checked: these animals will be sent next time.
                    $this->logger->error('Search alert not sent', ['search' => $search->id, 'exception' => $e]);
                    continue;
                }
            }
            $search->checked($now, $total > 0);
        }
        $this->em->flush();
        $io->success(sprintf('%d alert email(s) sent (%s).', $sent, $frequency->value));

        return 0;
    }
}
