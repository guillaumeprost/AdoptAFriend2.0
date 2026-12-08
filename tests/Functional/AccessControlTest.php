<?php

namespace App\Tests\Functional;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\Animal\Animal;
use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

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
final class AccessControlTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;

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
        $this->client = static::createClient();
        $this->client->disableReboot();

        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();

        $this->shelter = (new Organisation())
            ->setName('Refuge test')
            ->setColor('#5a8a6a')
            ->setSignature('Le refuge')
            ->setDescription('Un refuge de test');
        $this->em->persist($this->shelter);

        $this->alice = $this->user('alice');
        $this->bob = $this->user('bob');
        $this->carol = $this->user('carol', $this->shelter);
        $this->dave = $this->user('dave', $this->shelter);

        $this->aliceDog = $this->dog('Rex', $this->alice);
        $this->shelterDog = $this->dog('Médor', $this->dave, $this->shelter);

        $this->request = (new AdoptionRequest())->setAdopter($this->dave);
        $this->request->setDescription('Je voudrais adopter Rex');
        $this->aliceDog->addAdoptionRequest($this->request);
        $this->em->persist($this->request);

        $this->em->flush();
    }

    protected function tearDown(): void
    {
        $connection = $this->em->getConnection();
        if ($connection->isTransactionActive()) {
            $connection->rollBack();
        }
        parent::tearDown();
        // The Symfony ErrorHandler installed by the kernel is not removed on shutdown;
        // PHPUnit 11 flags that as risky, so restore PHPUnit's own handler.
        restore_exception_handler();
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
        self::assertNull($this->em->find(Animal::class, $id));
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
        self::assertCount(0, $crawler->filter('select[name="adoption_request_update[status]"]'));
    }

    public function testAdopterCannotChangeStatus(): void
    {
        $this->client->loginUser($this->dave);
        $this->client->request('POST', '/adoption-request/' . $this->request->getId(), [
            'adoption_request_update' => ['status' => AdoptionRequest::STATUS_ADOPTED],
        ]);

        self::assertResponseStatusCodeSame(403);
    }

    public function testAnimalManagerSeesTheStatusForm(): void
    {
        $this->client->loginUser($this->alice);
        $crawler = $this->client->request('GET', '/adoption-request/' . $this->request->getId());

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('select[name="adoption_request_update[status]"]'));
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
        $carolsOwnDog = $this->dog('Pupuce', $this->carol);
        $carolsOwnDog->setOrganisation(null);
        $this->em->flush();

        $this->client->loginUser($this->carol);
        $this->client->request('GET', '/adoption-request/list/' . $carolsOwnDog->getId());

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

    // --- Helpers ---------------------------------------------------------

    private function user(string $name, ?Organisation $organisation = null): User
    {
        $user = (new User())
            ->setEmail($name . '-' . uniqid() . '@test.local')
            ->setName($name)
            ->setFirstName(ucfirst($name))
            ->setPassword('not-used')
            ->setIsVerified(true);

        if ($organisation !== null) {
            $organisation->addUser($user);
        }

        $this->em->persist($user);

        return $user;
    }

    private function dog(string $name, User $manager, ?Organisation $organisation = null): Dog
    {
        $dog = new Dog();
        $dog->setName($name)
            ->setSex('male')
            ->setSterilized(true)
            ->setDewormed(true)
            ->setManager($manager)
            ->setOrganisation($organisation);
        $dog->setImages([]);

        $this->em->persist($dog);

        return $dog;
    }
}
