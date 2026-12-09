<?php

namespace App\Tests\E2e;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Mailer\Event\SentMessageEvent;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * e2e only: writes every sent email to var/e2e-mail/ as JSON, so Playwright
 * can read it and follow its links (e2e/tests/support.ts: lastEmailTo()).
 */
#[AsEventListener]
final class MailCatcher
{
    public function __construct(
        #[Autowire('%kernel.project_dir%/var/e2e-mail')] private readonly string $dir,
    ) {
    }

    public function __invoke(SentMessageEvent $event): void
    {
        $email = $event->getMessage()->getOriginalMessage();
        if (!$email instanceof Email) {
            return;
        }
        if (!is_dir($this->dir)) {
            mkdir($this->dir, 0777, true);
        }
        file_put_contents(
            sprintf('%s/%s.json', $this->dir, str_replace('.', '', sprintf('%.6F', microtime(true)))),
            json_encode([
                'to' => array_map(fn (Address $a) => $a->getAddress(), $email->getTo()),
                'subject' => $email->getSubject(),
                'html' => $email->getHtmlBody(),
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }
}
