<?php

namespace App\Tests\Functional;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus;
use App\Entity\Animal\Animal;
use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\User;

/**
 * Checks who may manage animals, adoption requests and organisations.
 *
 * Cast:
 *  - alice: no organisation, posted $aliceDog (no organisation either)
 *  - bob:   no organisation, owns nothing (the stranger)
 *  - carol: member of $shelter; $shelterDog belongs to the shelter but was posted by dave
 *  - dave:  member of $shelter, sent an adoption request for $aliceDog
 *
 * Every test runs inside a transaction that is rolled back afterwards.
 */
final class AccessControlTest extends DatabaseWebTestCase
{
    private User $alice;
    private User $bob;
    private User $carol;
    private User $dave;
    private Organisation $shelter;
    private Dog $aliceDog;
    private Dog $shelterDog;
    private AdoptionRequest $request;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shelter = $this->createOrganisation('Refuge test');

        $this->alice = $this->createUser('alice');
        $this->bob = $this->createUser('bob');
        $this->carol = $this->createUser('carol', $this->shelter);
        $this->dave = $this->createUser('dave', $this->shelter);

        $this->aliceDog = $this->createDog('Rex', $this->alice);
        $this->shelterDog = $this->createDog('Médor', $this->dave, $this->shelter);

        $this->request = (new AdoptionRequest())->setAdopter($this->dave);
        $this->request->setDescription('Je voudrais adopter Rex');
        $this->aliceDog->addAdoptionRequest($this->request);
        $this->em->persist($this->request);

        $this->em->flush();
    }

    // --- Animals ---------------------------------------------------------

    public function testAnonymousIsSentToLoginWhenEditingAnAnimal(): void
    {
        $this->client->request('GET', '/animal/update/' . $this->aliceDog->getId());

        self::assertResponseRedirects('/login');
    }

    public function testStrangerCannotEditAnimal(): void
    {
        // Regression: bob and the animal both have no organisation (null == null used to grant access).
        $this->client->loginUser($this->bob);
        $this->client->request('GET', '/animal/update/' . $this->aliceDog->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testManagerCanEditAnimal(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/animal/update/' . $this->aliceDog->getId());

        self::assertResponseIsSuccessful();
    }

    public function testOrganisationMemberCanEditTheOrganisationsAnimal(): void
    {
        $this->client->loginUser($this->carol);
        $this->client->request('GET', '/animal/update/' . $this->shelterDog->getId());

        self::assertResponseIsSuccessful();
    }

    public function testEditButtonOnlyShownToManagers(): void
    {
        $url = '/animal/display/' . $this->aliceDog->getId();
        $editLink = 'a[href="/animal/update/' . $this->aliceDog->getId() . '"]';

        $this->client->loginUser($this->bob);
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertCount(0, $crawler->filter($editLink));

        $this->client->loginUser($this->alice);
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter($editLink));
    }

    public function testDeleteRefusesGet(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/animal/delete/' . $this->aliceDog->getId());

        self::assertResponseStatusCodeSame(405);
    }

    public function testDeleteRequiresCsrfToken(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('POST', '/animal/delete/' . $this->aliceDog->getId());

        self::assertResponseStatusCodeSame(403);
        self::assertNotNull($this->em->find(Animal::class, $this->aliceDog->getId()));
    }

    public function testStrangerCannotDeleteAnimal(): void
    {
        $this->client->loginUser($this->bob);
        $this->client->request('POST', '/animal/delete/' . $this->aliceDog->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testManagerCanDeleteAnimalFromTheEditPage(): void
    {
        $id = $this->aliceDog->getId();
        $this->client->loginUser($this->alice);
        $crawler = $this->client->request('GET', '/animal/update/' . $id);

        $this->client->submit($crawler->filter('form[action="/animal/delete/' . $id . '"]')->form());

        self::assertResponseRedirects('/user/animals');
        $this->em->clear();
        self::assertTrue($this->em->find(Animal::class, $id)->isDeleted());
    }

    // --- Adoption requests -----------------------------------------------

    public function testStrangerCannotSeeAdoptionRequest(): void
    {
        $this->client->loginUser($this->bob);
        $this->client->request('GET', '/adoption-request/' . $this->request->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testAdopterSeesRequestButNotTheStatusForm(): void
    {
        $this->client->loginUser($this->dave);
        $crawler = $this->client->request('GET', '/adoption-request/' . $this->request->getId());

        self::assertResponseIsSuccessful();
        // The adopter can only cancel: none of the association's steps are offered.
        self::assertCount(0, $crawler->filter('input[name="adoption_request_move[to]"][value="reviewing"]'));
        self::assertSelectorTextContains('body', 'Annuler ma demande');
    }

    public function testAdopterCannotChangeStatus(): void
    {
        $this->client->loginUser($this->dave);
        $this->client->request('POST', '/adoption-request/' . $this->request->getId() . '/move', [
            'adoption_request_move' => ['to' => AdoptionRequestStatus::Adopted->value],
        ]);

        self::assertResponseRedirects('/adoption-request/' . $this->request->getId());
        $this->em->clear();
        self::assertSame(AdoptionRequestStatus::New, $this->em->find(AdoptionRequest::class, $this->request->getId())->status);
    }

    public function testStrangerCannotMoveARequest(): void
    {
        $this->client->loginUser($this->bob);
        $this->client->request('POST', '/adoption-request/' . $this->request->getId() . '/move', [
            'adoption_request_move' => ['to' => AdoptionRequestStatus::Reviewing->value],
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnimalManagerSeesTheStatusForm(): void
    {
        $this->client->loginUser($this->alice);
        $crawler = $this->client->request('GET', '/adoption-request/' . $this->request->getId());

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[name="adoption_request_move[to]"][value="reviewing"]'));
    }

    public function testStrangerCannotListAnAnimalsRequests(): void
    {
        $this->client->loginUser($this->bob);
        $this->client->request('GET', '/adoption-request/list/' . $this->aliceDog->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testManagerInAnOrganisationCanListRequestsForAnAnimalWithoutOrganisation(): void
    {
        // Regression: the old check used "or" and refused this case.
        $carolsOwnDog = $this->createDog('Pupuce', $this->carol);
        $carolsOwnDog->setOrganisation(null);
        $this->em->flush();

        $this->client->loginUser($this->carol);
        $this->client->request('GET', '/adoption-request/list/' . $carolsOwnDog->getId());

        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
    }

    // --- Organisations & users -------------------------------------------

    public function testNonMemberCannotEditOrganisation(): void
    {
        $this->client->loginUser($this->bob);
        $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());

        self::assertResponseStatusCodeSame(403);
    }

    public function testMemberCanEditOrganisation(): void
    {
        $this->client->loginUser($this->carol);
        $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());

        self::assertResponseIsSuccessful();
    }

    public function testUserListIsAdminOnly(): void
    {
        $this->client->loginUser($this->alice);
        $this->client->request('GET', '/user/list');

        self::assertResponseStatusCodeSame(403);
    }
}
