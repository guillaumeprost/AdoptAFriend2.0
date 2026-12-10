<?php

namespace App\Tests\Functional;

/**
 * #77: share links (no third-party script) on an animal's page and an association's page.
 */
final class ShareButtonsTest extends DatabaseWebTestCase
{
    public function testAnimalAndAssociationPagesCanBeShared(): void
    {
        $shelter = $this->createOrganisation('Refuge des Collines');
        $member = $this->createUser('member', $shelter);
        $rex = $this->createDog('Rex', $member, $shelter);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/animal/display/' . $rex->getId());
        $share = $crawler->filter('.aaf-share');
        self::assertCount(1, $share);
        $page = 'http://localhost/animal/display/' . $rex->getId();
        self::assertSame($page, $share->attr('data-share-url-value'));
        $links = $share->filter('a')->each(fn ($a) => (string) $a->attr('href'));
        self::assertContains('https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($page), $links);
        self::assertContains('https://wa.me/?text=' . rawurlencode('Rex cherche une famille avec Refuge des Collines : découvre son annonce. ' . $page), $links);
        self::assertStringStartsWith('https://x.com/intent/post?text=', $links[2]);
        self::assertStringStartsWith('mailto:?subject=' . rawurlencode('Rex – Adopt a Friend'), $links[3]);
        self::assertCount(1, $share->filter('button[data-action="share#copy"]'));
        self::assertCount(1, $share->filter('button[data-share-target="native"][hidden]'), 'shown by JavaScript only when the browser can share');
        foreach ($share->filter('a[target="_blank"]')->each(fn ($a) => (string) $a->attr('rel')) as $rel) {
            self::assertStringContainsString('noopener', $rel);
        }

        $crawler = $this->client->request('GET', '/organisation/' . $shelter->slug);
        self::assertSame('http://localhost/organisation/' . $shelter->slug, $crawler->filter('.aaf-share')->attr('data-share-url-value'));
        self::assertStringContainsString('Refuge des Collines sur Adopt a Friend', (string) $crawler->filter('.aaf-share')->attr('data-share-text-value'));
    }
}
