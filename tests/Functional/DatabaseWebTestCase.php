<?php

namespace App\Tests\Functional;

use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Functional test base: every test runs inside a database transaction
 * that is rolled back afterwards, so tests never see each other's data.
 */
abstract class DatabaseWebTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        // Keep the same kernel (and DB connection, hence the transaction) across requests.
        $this->client->disableReboot();

        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->em->getConnection()->beginTransaction();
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

    protected function createOrganisation(string $name): Organisation
    {
        $organisation = (new Organisation())
            ->setName($name)
            ->setColor('#5a8a6a')
            ->setSignature($name)
            ->setDescription('Organisation de test');
        $this->em->persist($organisation);

        return $organisation;
    }

    protected function createUser(string $name, ?Organisation $organisation = null): User
    {
        $user = (new User())
            ->setEmail($name . '-' . uniqid() . '@test.local')
            ->setName($name)
            ->setFirstName(ucfirst($name))
            ->setPassword('not-used')
            ->setIsVerified(true);

        $organisation?->addUser($user, \App\Entity\OrganisationRole::Admin);
        $this->em->persist($user);

        return $user;
    }

    protected function createDog(string $name, User $manager, ?Organisation $organisation = null): Dog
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
