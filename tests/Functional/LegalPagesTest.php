<?php

namespace App\Tests\Functional;

use Twig\Environment;

/**
 * #100: legal notice, terms and privacy policy.
 */
final class LegalPagesTest extends DatabaseWebTestCase
{
    public function testThePagesAreReachableFromEveryPage(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertGreaterThan(0, $crawler->filter('footer a[href="/infos-legales"]')->count());
        self::assertGreaterThan(0, $crawler->filter('footer a[href="/confidentialite"]')->count());

        $crawler = $this->client->request('GET', '/infos-legales');
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('#conditions'), 'the anchor the signup form links to');
        self::assertCount(1, $crawler->filter('.aaf-prose a[href="/confidentialite"]'));

        $this->client->request('GET', '/confidentialite');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Politique de confidentialité');
        self::assertStringContainsString('/confidentialite', (string) $this->client->request('GET', '/sitemap.xml')->html());
    }

    public function testMissingDetailsAreFlaggedAndRealOnesShown(): void
    {
        $twig = static::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);

        $empty = array_fill_keys(['publisher', 'status', 'siren', 'address', 'email', 'director', 'host_name', 'host_address', 'host_phone'], '');
        self::assertStringContainsString('à compléter', $twig->load('page/legal.html.twig')->renderBlock('content', ['legal' => $empty]));

        $filled = [
            'publisher' => 'Les Amis des Bêtes', 'status' => 'association loi 1901', 'siren' => 'W123456789',
            'address' => '1 rue des Chats, 69001 Lyon', 'email' => 'contact@example.org', 'director' => 'Camille Martin',
            'host_name' => 'Hébergeur SAS', 'host_address' => '2 rue du Serveur, Paris', 'host_phone' => '01 23 45 67 89',
        ];
        foreach (['page/legal.html.twig', 'page/privacy.html.twig'] as $page) {
            $html = $twig->load($page)->renderBlock('content', ['legal' => $filled]);
            self::assertStringNotContainsString('à compléter', $html, $page);
            self::assertStringContainsString('Les Amis des Bêtes', $html);
            self::assertStringContainsString('mailto:contact@example.org', $html);
        }
    }

    public function testFormsSayWhatHappensToTheData(): void
    {
        $crawler = $this->client->request('GET', '/register');
        self::assertCount(1, $crawler->filter('.aaf-form-notice a[href="/confidentialite"]'));

        $owner = $this->createUser('owner');
        $dog = $this->createDog('Biscotte', $owner, $this->createOrganisation('Refuge des Collines'));
        $adopter = $this->createUser('adopter');
        $this->em->flush();
        $this->client->loginUser($adopter);
        $crawler = $this->client->request('GET', '/adoption-request/create/' . $dog->getId());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('transmis à Refuge des Collines', $crawler->filter('.aaf-form-notice')->text());
    }
}
