<?php

namespace App\Tests\Functional;

/**
 * #114: associations open to join requests say they recruit volunteers.
 */
final class RecruitingBadgeTest extends DatabaseWebTestCase
{
    public function testShownOnlyWhileRequestsAreOpen(): void
    {
        $open = $this->createOrganisation('Refuge ouvert');
        $closed = $this->createOrganisation('Refuge sur invitation');
        $closed->openToMembers = false;
        $this->em->flush();

        $crawler = $this->client->request('GET', '/organisation/' . $open->getId());
        self::assertSelectorTextContains('.aaf-orgbanner .aaf-recruiting', 'Recrute des bénévoles');
        $this->client->request('GET', '/organisation/' . $closed->getId());
        self::assertSelectorNotExists('.aaf-recruiting');

        $crawler = $this->client->request('GET', '/organisation/search');
        $cards = $crawler->filter('.aaf-orgcard')->reduce(fn ($card) => in_array(trim($card->filter('.aaf-orgcard__name')->text()), ['Refuge ouvert', 'Refuge sur invitation'], true));
        $badges = $cards->each(fn ($card) => [trim($card->filter('.aaf-orgcard__name')->text()), $card->filter('.aaf-recruiting')->count()]);
        self::assertContains(['Refuge ouvert', 1], $badges);
        self::assertContains(['Refuge sur invitation', 0], $badges);
    }
}
