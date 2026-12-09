<?php

namespace App\Tests\Functional;

use App\Utils\Animal\Sex;

/**
 * #103: no "Sexe inconnu" chip — an unknown sex is simply not shown.
 */
final class AnimalSexChipTest extends DatabaseWebTestCase
{
    public function testAKnownSexIsShown(): void
    {
        $dog = $this->createDog('Biscotte', $this->createUser('owner'));
        $this->em->flush();

        $crawler = $this->client->request('GET', '/animal/display/' . $dog->getId());
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Mâle', $crawler->filter('.aaf-petcard__chips')->text());
    }

    public function testAnUnknownSexIsHiddenOnThePageAndTheCard(): void
    {
        $dog = $this->createDog('Pistache', $this->createUser('owner'));
        $dog->setSex(Sex::Unknown);
        $this->em->flush();

        $this->client->request('GET', '/animal/display/' . $dog->getId());
        self::assertResponseIsSuccessful();
        self::assertAnySelectorTextNotContains('.aaf-petcard__chips', 'inconnu');

        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Pistache', (string) $this->client->getResponse()->getContent());
        self::assertStringNotContainsString('Sexe inconnu', (string) $this->client->getResponse()->getContent());
    }
}
