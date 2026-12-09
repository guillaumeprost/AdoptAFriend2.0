<?php

namespace App\Tests\Functional;

use App\Utils\Animal\Affinities;

/**
 * #104: small accessibility fixes.
 */
final class AccessibilityFixesTest extends DatabaseWebTestCase
{
    public function testCardIconsReadAsSentencesAndUnknownOnesAreHidden(): void
    {
        $dog = $this->createDog('Biscotte', $this->createUser('owner'));
        $dog->setDogsAffinities(Affinities::Good)
            ->setCatsAffinities(Affinities::Bad)
            ->setChildAffinities(Affinities::Unknown);
        $dog->setVaccination(false);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/');
        $card = $crawler->filter('.aaf-petcard')->reduce(fn ($node) => str_contains($node->text(), 'Biscotte'));
        $labels = $card->filter('.aaf-statusdot[role="img"]')->each(fn ($icon) => $icon->attr('aria-label'));

        self::assertContains("S'entend avec les chiens", $labels);
        self::assertContains("Ne s'entend pas avec les chats", $labels);
        self::assertContains('Non vacciné·e', $labels);
        self::assertContains('Stérilisé·e', $labels);
        foreach ($labels as $label) {
            self::assertStringNotContainsString('enfants', (string) $label, 'unknown: no icon, not "ne s\'entend pas"');
        }
    }

    public function testTheTermsAreLinkedAndPasswordsLookEmpty(): void
    {
        $crawler = $this->client->request('GET', '/register');
        self::assertResponseIsSuccessful();
        $link = $crawler->filter('label[for$="agreeTerms"] a');
        self::assertSame("conditions d'utilisation", $link->text());
        self::assertSame('/infos-legales#conditions', $link->attr('href'));
        self::assertSame('_blank', $link->attr('target'));
        self::assertCount(0, $crawler->filter('input[type="password"][placeholder]'), 'a dotted placeholder looks already filled');

        $crawler = $this->client->request('GET', '/login');
        self::assertCount(0, $crawler->filter('input[type="password"][placeholder]'));
    }
}
