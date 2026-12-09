<?php

namespace App\Tests\Functional;

/**
 * Animals and organisations without photos show an illustration, committed with
 * the code (public/upload/ is not).
 */
final class DefaultPhotoTest extends DatabaseWebTestCase
{
    public function testAnAnimalWithoutPhotoShowsTheIllustrationOfItsSpecies(): void
    {
        $organisation = $this->createOrganisation('Les Pattounes');
        $dog = $this->createDog('Sans Photo', $this->createUser('owner', $organisation), $organisation);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/animal/search?name=Sans+Photo');
        self::assertStringEndsWith('/images/defaults/animal-dog.svg', (string) $crawler->filter('.aaf-petcard__media img')->attr('src'));

        $crawler = $this->client->request('GET', '/animal/display/' . $dog->getId());
        self::assertStringEndsWith('/images/defaults/animal-dog.svg', (string) $crawler->filter('#animalCarousel img')->attr('src'));

        $this->client->request('GET', '/animal/search.geojson?name=Sans+Photo');
        self::assertResponseIsSuccessful();
    }

    public function testAnAnimalWithPhotosShowsTheFirstOne(): void
    {
        $dog = $this->createDog('Avec Photo', $this->createUser('owner'));
        $dog->setImages(['rex.jpg', 'rex2.jpg']);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/animal/search?name=Avec+Photo');
        self::assertStringEndsWith('/upload/animal/dog/rex.jpg', (string) $crawler->filter('.aaf-petcard__media img')->attr('src'));
    }

    public function testAnOrganisationWithoutLogoNorPhotoShowsTheIllustrations(): void
    {
        $organisation = $this->createOrganisation('Refuge Sans Image');
        $this->em->flush();

        $crawler = $this->client->request('GET', '/organisation/' . $organisation->getId());
        self::assertStringEndsWith('/images/defaults/organisation-banner.svg', (string) $crawler->filter('.aaf-orgbanner__img')->attr('src'));
        self::assertStringEndsWith('/images/defaults/organisation-logo.svg', (string) $crawler->filter('.aaf-orgbanner__logo img')->attr('src'));
    }

    public function testTheIllustrationsAreCommitted(): void
    {
        foreach (['animal-dog', 'animal-cat', 'animal', 'organisation-banner', 'organisation-logo'] as $name) {
            self::assertFileExists(__DIR__ . '/../../public/images/defaults/' . $name . '.svg');
        }
    }
}
