<?php

namespace App\Tests\Functional;

use App\Entity\Organisation;
use Symfony\Component\DomCrawler\Crawler;

/**
 * #76: rich link previews (Open Graph / Twitter Cards) for animals and associations.
 */
final class SharePreviewTest extends DatabaseWebTestCase
{
    private Organisation $shelter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge des Collines');
        $this->em->flush();
    }

    public function testEveryPageHasADefaultPreview(): void
    {
        $crawler = $this->client->request('GET', '/');
        self::assertSame('summary_large_image', $this->meta($crawler, 'twitter:card', 'name'));
        self::assertSame('Adopt a Friend', $this->meta($crawler, 'og:site_name'));
        self::assertSame('http://localhost/images/share-default.png', $this->meta($crawler, 'og:image'));
        self::assertSame('http://localhost/', $this->meta($crawler, 'og:url'));
        self::assertNotSame('', $this->meta($crawler, 'description', 'name'));
        self::assertFileExists(__DIR__ . '/../../public/images/share-default.png');
    }

    public function testAnAnimalSharesItsPhotoAndWhoItIs(): void
    {
        $member = $this->createUser('member', $this->shelter);
        $dog = $this->createDog('Rex', $member, $this->shelter);
        $dog->setImages(['rex.jpg']);
        $dog->getAddress()->city = 'Lyon';
        $this->em->flush();

        $crawler = $this->client->request('GET', '/animal/display/' . $dog->getId() . '?utm_source=x');
        self::assertSame('Rex cherche une famille', $this->meta($crawler, 'og:title'));
        self::assertSame('Rex, chien' . ($dog->getSex() === 'male' ? ' mâle' : ($dog->getSex() === 'female' ? ' femelle' : '')) . ', à Lyon, avec Refuge des Collines. Découvre son annonce et envoie ta demande d\'adoption sur Adopt a Friend.', $this->meta($crawler, 'og:description'));
        self::assertSame('http://localhost/upload/animal/dog/rex.jpg', $this->meta($crawler, 'og:image'));
        self::assertSame('http://localhost/animal/display/' . $dog->getId(), $this->meta($crawler, 'og:url'), 'no query string');

        // No photo: the site's PNG, never the SVG illustration.
        $dog->setImages([]);
        $this->em->flush();
        $crawler = $this->client->request('GET', '/animal/display/' . $dog->getId());
        self::assertSame('http://localhost/images/share-default.png', $this->meta($crawler, 'og:image'));
    }

    public function testAnAssociationSharesItsBannerAndDescription(): void
    {
        $this->shelter->setDescription("<p>Nous recueillons\n\nles chiens   abandonnés.</p>");
        $this->shelter->setImages(['banner.jpg']);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId());
        self::assertSame('Refuge des Collines', $this->meta($crawler, 'og:title'));
        self::assertSame('Nous recueillons les chiens abandonnés.', $this->meta($crawler, 'og:description'));
        self::assertSame('http://localhost/upload/organisation/images/banner.jpg', $this->meta($crawler, 'og:image'));

        $this->shelter->setImages([]);
        $this->shelter->setDescription(str_repeat('Un refuge. ', 40));
        $this->em->flush();
        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId());
        self::assertSame('http://localhost/images/share-default.png', $this->meta($crawler, 'og:image'));
        self::assertLessThanOrEqual(200, mb_strlen($this->meta($crawler, 'og:description')));
        self::assertStringEndsWith('…', $this->meta($crawler, 'og:description'));
    }

    private function meta(Crawler $crawler, string $name, string $attribute = 'property'): string
    {
        $node = $crawler->filter(sprintf('meta[%s="%s"]', $attribute, $name));
        self::assertCount(1, $node, $name);

        return (string) $node->attr('content');
    }
}
