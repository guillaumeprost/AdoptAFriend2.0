<?php

namespace App\Tests\Functional;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\User;
use App\Security\Voter\AnimalVoter;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * #11: an animal belongs either to an association or to a private person.
 */
final class AnimalOwnerTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $member;
    private User $colleague;
    private User $individual;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge');
        $this->member = $this->createUser('member', $this->shelter);
        $this->colleague = $this->createUser('colleague', $this->shelter);
        $this->individual = $this->createUser('individual');
        $this->em->flush();
    }

    public function testAMemberPublishesForTheAssociationByDefault(): void
    {
        $this->publish('Biscotte', null);

        $dog = $this->dog('Biscotte');
        self::assertSame($this->shelter->getId(), $dog->getOrganisation()?->getId());
        self::assertSame($this->member->getId(), $dog->getManager()?->getId());
    }

    public function testAMemberCanPublishInTheirOwnName(): void
    {
        $this->publish('Pistache', 'self');

        self::assertNull($this->dog('Pistache')->getOrganisation());
    }

    public function testAPrivatePersonIsNotAsked(): void
    {
        $this->client->loginUser($this->individual);
        $crawler = $this->client->request('GET', '/animal/create/dog');
        self::assertCount(0, $crawler->filter('[name="dog[publishAs]"]'));
    }

    public function testAMemberWhoLeavesLosesTheAssociationsAnimals(): void
    {
        $assoDog = $this->createDog('Biscotte', $this->member, $this->shelter);
        $ownDog = $this->createDog('Pistache', $this->member);
        $request = $this->requestFor($assoDog);
        $this->em->flush();

        self::assertTrue(AnimalVoter::canManage($this->member, $assoDog));
        self::assertTrue(AnimalVoter::canManage($this->colleague, $assoDog), 'any member manages it');
        self::assertFalse(AnimalVoter::canManage($this->colleague, $ownDog), "members don't manage a member's own animals");

        $this->member->setOrganisation(null);
        $this->em->flush();

        self::assertFalse(AnimalVoter::canManage($this->member, $assoDog), 'the publisher alone has no rights');
        self::assertTrue(AnimalVoter::canManage($this->member, $ownDog));

        $this->client->loginUser($this->member);
        $this->client->request('GET', '/animal/update/' . $assoDog->getId());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/adoption-request/received');
        self::assertSelectorTextNotContains('body', 'Biscotte');
        $names = $this->client->request('GET', '/user/animals')->filter('.aaf-petcard__name')->each(fn ($n) => trim($n->text()));
        self::assertSame(['Pistache'], $names);
    }

    public function testBadgesOnCardsAndAnimalPage(): void
    {
        $assoDog = $this->createDog('Biscotte', $this->member, $this->shelter);
        $ownDog = $this->createDog('Pistache', $this->individual);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/animal/search');
        $providers = $crawler->filter('.aaf-petcard')->each(fn ($card) => [
            trim($card->filter('.aaf-petcard__name')->text()),
            trim($card->filter('[title="Proposé par"]')->text()),
        ]);
        self::assertContains(['Biscotte', 'Refuge'], $providers);
        self::assertContains(['Pistache', 'Particulier'], $providers);

        $this->client->request('GET', '/animal/display/' . $assoDog->getId());
        self::assertSelectorTextContains('[aria-label="Proposé par une association"]', 'Refuge');
        $this->client->request('GET', '/animal/display/' . $ownDog->getId());
        self::assertSelectorTextContains('[aria-label="Proposé par un particulier"]', 'Individual');
    }

    public function testSearchFilterByProvider(): void
    {
        $this->createDog('Biscotte', $this->member, $this->shelter);
        $this->createDog('Pistache', $this->individual);
        $this->em->flush();

        foreach (['' => ['Biscotte', 'Pistache'], 'organisation' => ['Biscotte'], 'individual' => ['Pistache']] as $provider => $expected) {
            $crawler = $this->client->request('GET', '/animal/search?provider=' . $provider);
            $names = $crawler->filter('.aaf-petcard__name')->each(fn ($n) => trim($n->text()));
            sort($names);
            self::assertSame($expected, $names, "provider=$provider");
        }
    }

    public function testAMemberEntrustsTheirOwnAnimalToTheAssociation(): void
    {
        $ownDog = $this->createDog('Pistache', $this->member);
        $request = $this->requestFor($ownDog);
        $this->em->flush();

        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/animal/display/' . $ownDog->getId());
        $this->client->submit($crawler->selectButton('Confier à Refuge')->form());
        self::assertResponseRedirects('/animal/display/' . $ownDog->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Pistache est maintenant une annonce de Refuge.');

        self::assertSame($this->shelter->getId(), $this->dog('Pistache')->getOrganisation()?->getId());
        // Its open requests follow: the colleague now sees them.
        $this->client->loginUser($this->colleague);
        $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertResponseIsSuccessful();

        // No button on an association's animal; and the route refuses it.
        $crawler = $this->client->request('GET', '/animal/display/' . $ownDog->getId());
        self::assertCount(0, $crawler->selectButton('Confier à Refuge'));
        $this->client->request('POST', '/animal/entrust/' . $ownDog->getId(), ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);
    }

    public function testAPrivatePersonCannotEntrust(): void
    {
        $ownDog = $this->createDog('Pistache', $this->individual);
        $this->em->flush();

        $this->client->loginUser($this->individual);
        $crawler = $this->client->request('GET', '/animal/display/' . $ownDog->getId());
        self::assertCount(0, $crawler->filter('form[action$="/entrust/' . $ownDog->getId() . '"]'));
        $this->client->request('POST', '/animal/entrust/' . $ownDog->getId(), ['_token' => 'x']);
        self::assertResponseStatusCodeSame(403);
    }

    private function publish(string $name, ?string $publishAs): void
    {
        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/animal/create/dog');
        $form = $crawler->filter('form[name="dog"]')->form();
        $form['dog[name]'] = $name;
        $form['dog[description]'] = 'Un chien adorable.';
        $form['dog[sex]'] = 'male';
        $choice = $form['dog[publishAs]'];
        self::assertInstanceOf(ChoiceFormField::class, $choice);
        self::assertSame('organisation', $choice->getValue(), 'the association by default');
        if ($publishAs !== null) {
            $choice->select($publishAs);
        }
        $this->client->submit($form);
        self::assertResponseRedirects();
    }

    private function dog(string $name): Dog
    {
        $this->em->clear();
        $dog = $this->em->getRepository(Dog::class)->findOneBy(['name' => $name]);
        self::assertInstanceOf(Dog::class, $dog);

        return $dog;
    }

    private function requestFor(Dog $dog): AdoptionRequest
    {
        $request = (new AdoptionRequest())->setAdopter($this->createUser('adopter'));
        $request->setDescription('Bonjour');
        $dog->addAdoptionRequest($request);
        $this->em->persist($request);

        return $request;
    }
}
