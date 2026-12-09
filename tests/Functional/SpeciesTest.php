<?php

namespace App\Tests\Functional;

use App\Animal\Species;
use App\Entity\Animal\Animal;
use App\Entity\Animal\Cat;
use App\Entity\Animal\Cat\Lifestyle;
use App\Entity\Animal\Dog;
use App\Entity\User;

/**
 * #34: one declaration of the species; one form per species; fields per species.
 */
final class SpeciesTest extends DatabaseWebTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createUser('owner');
        $this->em->flush();
    }

    public function testEverySpeciesIsDeclaredOnce(): void
    {
        $metadata = $this->em->getClassMetadata(Animal::class);
        self::assertSame(Species::DISCRIMINATOR_MAP, $metadata->discriminatorMap, 'Doctrine reads the same map');
        self::assertNotContains(Animal::class, $metadata->discriminatorMap, 'no abstract entry');

        foreach (Species::cases() as $species) {
            $animal = $species->newAnimal();
            self::assertSame($species, Species::of($animal));
            self::assertTrue(is_subclass_of($species->formType(), \App\Form\Type\Animal\AnimalType::class));
            self::assertSame($species->formType()::RELATED_ENTITY, $species->entityClass());
        }
        self::assertSame(['Chien' => 'dog', 'Chat' => 'cat'], Species::choices());
    }

    public function testTheCreatePageShowsOnlyTheSpeciesOfTheUrl(): void
    {
        $this->client->loginUser($this->owner);

        $crawler = $this->client->request('GET', '/animal/create/cat');
        self::assertCount(1, $crawler->filter('form[name="cat"]'));
        self::assertCount(0, $crawler->filter('form[name="dog"]'));
        self::assertSelectorTextContains('[aria-current="page"]', 'Chat');
        self::assertSelectorExists('[name="cat[lifestyle]"]');
        self::assertSelectorExists('[name="cat[fivFelvTested]"]');
        self::assertSelectorNotExists('[name="cat[size]"]');

        $crawler = $this->client->request('GET', '/animal/create/dog');
        self::assertCount(1, $crawler->filter('form[name="dog"]'));
        self::assertSelectorExists('[name="dog[size]"]');
        self::assertSelectorNotExists('[name="dog[lifestyle]"]');

        $this->client->request('GET', '/animal/create/animal');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/animal/create/unicorn');
        self::assertResponseStatusCodeSame(404);
    }

    public function testCreatingACatWithItsOwnFields(): void
    {
        $this->client->loginUser($this->owner);
        $crawler = $this->client->request('GET', '/animal/create/cat');
        $form = $crawler->filter('form[name="cat"]')->form();
        $form['cat[name]'] = 'Minou';
        $form['cat[sex]'] = 'female';
        $form['cat[description]'] = 'Une chatte câline.';
        $form['cat[lifestyle]'] = 'indoor';
        $form['cat[fivFelvTested]'] = '1';
        $this->client->submit($form);
        self::assertResponseRedirects();

        $cat = $this->em->getRepository(Cat::class)->findOneBy(['name' => 'Minou']);
        self::assertInstanceOf(Cat::class, $cat);
        self::assertSame(Lifestyle::Indoor, $cat->lifestyle);
        self::assertTrue($cat->fivFelvTested);

        $this->client->request('GET', '/animal/display/' . $cat->getId());
        self::assertSelectorTextContains('main', 'Chat d\'intérieur');
        self::assertSelectorTextContains('main', 'Testé FIV / FeLV (négatif)');
    }

    public function testSearchBySpeciesAndSpeciesFilters(): void
    {
        $dog = $this->createDog('Rex', $this->owner);
        $dog->setSize('big');
        $indoor = $this->cat('Indoor', Lifestyle::Indoor);
        $this->cat('Outdoor', Lifestyle::Outdoor);
        $this->em->flush();

        self::assertSame(['Rex'], $this->names('?type=dog'));
        self::assertSame(['Indoor', 'Outdoor'], $this->names('?type=cat'));
        self::assertSame(['Indoor'], $this->names('?lifestyle=indoor'));
        self::assertSame(['Indoor', 'Outdoor', 'Rex'], $this->names('?type=unknown'), 'unknown species: no filter');

        $this->client->request('GET', '/animal/display/' . $dog->getId());
        self::assertSelectorTextContains('main', 'Taille : grand');
        $this->client->request('GET', '/animal/display/' . $indoor->getId());
        self::assertSelectorTextNotContains('main', 'Taille');
    }

    private function cat(string $name, Lifestyle $lifestyle): Cat
    {
        $cat = new Cat();
        $cat->setName($name)->setSex('female')->setSterilized(true)->setDewormed(true)->setManager($this->owner)->setImages([]);
        $cat->setDescription('Un chat.');
        $cat->lifestyle = $lifestyle;
        $this->em->persist($cat);

        return $cat;
    }

    /** @return list<string> */
    private function names(string $query): array
    {
        $crawler = $this->client->request('GET', '/animal/search' . $query);
        $names = $crawler->filter('.aaf-petcard__name')->each(fn ($n) => trim($n->text()));
        sort($names);

        return $names;
    }
}
