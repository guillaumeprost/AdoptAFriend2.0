<?php

namespace App\Tests\Functional;

final class PagesTest extends DatabaseWebTestCase
{
    public function testFooterHowToAdoptLinkPointsToAnExistingSection(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();

        $link = $crawler->filter('footer a')->reduce(fn ($a) => trim($a->text()) === 'Comment adopter');
        self::assertCount(1, $link);
        [$path, $anchor] = explode('#', $link->attr('href'));

        $page = $this->client->request('GET', $path);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $page->filter('#' . $anchor));
    }

    public function testFooterHasNoDeadLinks(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertCount(0, $crawler->filter('footer a[href="#"]'));
    }
}
