<?php

namespace App\Tests\Functional;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\Animal\Animal;
use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\User;

/**
 * Deleting an animal hides it everywhere but keeps the row and its adoption requests.
 */
final class SoftDeleteTest extends DatabaseWebTestCase
{
    private User $manager;
    private User $adopter;
    private Organisation $shelter;
    private Dog $deleted;
    private AdoptionRequest $request;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shelter = $this->createOrganisation('Refuge test');
        $this->manager = $this->createUser('manager', $this->shelter);
        $this->adopter = $this->createUser('adopter');

        $this->createDog('Kept', $this->manager, $this->shelter);
        $this->deleted = $this->createDog('Deleted', $this->manager, $this->shelter);

        $this->request = (new AdoptionRequest())->setAdopter($this->adopter);
        $this->request->setDescription('Je voudrais adopter Deleted');
        $this->deleted->addAdoptionRequest($this->request);
        $this->em->persist($this->request);
        $this->em->flush();

        // Delete through the real UI: the edit page's delete button.
        $this->client->loginUser($this->manager);
        $crawler = $this->client->request('GET', '/animal/update/' . $this->deleted->getId());
        $this->client->submit($crawler->filter('form[action="/animal/delete/' . $this->deleted->getId() . '"]')->form());
        self::assertResponseRedirects('/user/animals');
    }

    public function testRowAndAdoptionRequestAreKept(): void
    {
        $this->em->clear();

        $animal = $this->em->find(Animal::class, $this->deleted->getId());
        self::assertNotNull($animal);
        self::assertTrue($animal->isDeleted());
        self::assertNotNull($this->em->find(AdoptionRequest::class, $this->request->getId()));
    }

    public function testHiddenFromSearchAndHomePage(): void
    {
        foreach (['/animal/search', '/'] as $url) {
            $names = $this->client->request('GET', $url)->filter('.aaf-petcard__name')->each(fn ($n) => trim($n->text()));
            self::assertResponseIsSuccessful();
            self::assertContains('Kept', $names, $url);
            self::assertNotContains('Deleted', $names, $url);
        }
    }

    public function testHiddenFromDashboardsAndOrganisationPage(): void
    {
        foreach (['/user/animals', '/user/dashboard', '/organisation/dashboard', '/organisation/' . $this->shelter->getId()] as $url) {
            // Animal cards only: the received-requests tables still list the deleted animal on purpose.
            $names = $this->client->request('GET', $url)->filter('.aaf-petcard__name')->each(fn ($n) => trim($n->text()));
            self::assertResponseIsSuccessful();
            self::assertContains('Kept', $names, $url);
            self::assertNotContains('Deleted', $names, $url);
        }
    }

    public function testAnimalPagesReturn404(): void
    {
        $id = $this->deleted->getId();
        foreach (['/animal/display/' . $id, '/animal/update/' . $id, '/adoption-request/create/' . $id] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseStatusCodeSame(404, $url);
        }
    }

    public function testAdopterStillSeesTheirRequest(): void
    {
        $this->client->loginUser($this->adopter);

        $crawler = $this->client->request('GET', '/adoption-request/' . $this->request->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Cette annonce a été supprimée');
        // The card no longer links to the (404) animal page.
        self::assertCount(0, $crawler->filter('a[href="/animal/display/' . $this->deleted->getId() . '"]'));

        $this->client->request('GET', '/adoption-request/list');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'annonce supprimée');
    }
}
