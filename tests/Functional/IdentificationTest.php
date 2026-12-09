<?php

namespace App\Tests\Functional;

use App\Entity\Animal\Dog;
use App\Entity\Animal\IdentificationType;
use App\Entity\User;

/**
 * #48: chip / tattoo identification of an animal.
 */
final class IdentificationTest extends DatabaseWebTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createUser('owner');
        $this->em->flush();
    }

    public function testAChipNumberIsCleanedAndChecked(): void
    {
        $this->client->loginUser($this->owner);

        $this->publish('Puce', 'chip', '250 26 85 00 01 23');
        self::assertFalse($this->client->getResponse()->isRedirect(), 're-rendered with the error');
        self::assertSelectorTextContains('body', 'Un numéro de puce compte 15 chiffres.');

        $this->publish('Puce', 'chip', '250 268-500.012 345');
        self::assertResponseRedirects();
        $dog = $this->em->getRepository(Dog::class)->findOneBy(['name' => 'Puce']);
        self::assertSame(IdentificationType::Chip, $dog?->identificationType);
        self::assertSame('250268500012345', $dog->identificationNumber);
        self::assertSame('Puce électronique 250268500012345', $dog->getIdentification());
    }

    public function testTattooAndInconsistentInputs(): void
    {
        $this->client->loginUser($this->owner);

        $this->publish('Tatoo', 'tattoo', '2abc123');
        self::assertResponseRedirects();
        self::assertSame('2ABC123', $this->em->getRepository(Dog::class)->findOneBy(['name' => 'Tatoo'])?->identificationNumber);

        $this->publish('Trop long', 'tattoo', 'ABCDEFGH1');
        self::assertFalse($this->client->getResponse()->isRedirect(), 're-rendered with the error');
        self::assertSelectorTextContains('body', 'Un numéro de tatouage compte 6 ou 7 lettres et chiffres.');

        $this->publish('Sans type', '', '250268500012345');
        self::assertFalse($this->client->getResponse()->isRedirect(), 're-rendered with the error');
        self::assertSelectorTextContains('body', 'Indique le type d\'identification de ce numéro.');

        $this->publish('Rien', 'none', '');
        self::assertResponseRedirects();
    }

    public function testOnlyTheManagersSeeTheFullNumber(): void
    {
        $dog = $this->createDog('Rex', $this->owner);
        $dog->identificationType = IdentificationType::Chip;
        $dog->identificationNumber = '250268500012345';
        $this->em->flush();

        $this->client->request('GET', '/animal/display/' . $dog->getId());
        self::assertSelectorTextContains('[aria-label="Identification"]', 'Puce électronique ••••••••••••345');
        self::assertStringNotContainsString('250268500012345', (string) $this->client->getResponse()->getContent());

        $this->client->loginUser($this->owner);
        $this->client->request('GET', '/animal/display/' . $dog->getId());
        self::assertSelectorTextContains('[aria-label="Identification"]', 'Puce électronique 250268500012345');
    }

    private function publish(string $name, string $type, string $number): void
    {
        $crawler = $this->client->request('GET', '/animal/create/dog');
        $form = $crawler->filter('form[name="dog"]')->form();
        $this->client->submit($form, [
            'dog[name]' => $name,
            'dog[sex]' => 'male',
            'dog[description]' => 'Un chien.',
            'dog[identificationType]' => $type,
            'dog[identificationNumber]' => $number,
        ]);
    }
}
