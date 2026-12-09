<?php

namespace App\DataFixtures;

use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\OrderedFixtureInterface;
use Doctrine\Persistence\ObjectManager;
use JetBrains\PhpStorm\NoReturn;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserFixtures extends Fixture implements OrderedFixtureInterface
{
    public const USER_REFERENCE = 'user';
    public const SUPER_ADMIN_REFERENCE = 'super-admin';
    public const VOLUNTEER_REFERENCE = 'volunteer';

    public function __construct(private UserPasswordHasherInterface $passwordHasher)
    {
    }

    #[NoReturn]
    public function load(ObjectManager $manager): void
    {

        //User Batman
        $user1 = new User();
        $user1
            ->setEmail('bruce@wayne.com')
            ->setName('Wayne')
            ->setFirstName('Bruce')
            ->setPassword(
                $this->passwordHasher->hashPassword(
                    $user1,
                    'batmanroxx'
                )
            )
        ;

        $this->addReference(self::USER_REFERENCE .'1', $user1);

        try {
            $manager->persist($user1);
        } catch (\Exception $exception) {
            dd($exception);
        }


        //User Test
        $user2 = new User();
        $user2
            ->setEmail('test@test.com')
            ->setName('Doe')
            ->setFirstName('John')
            ->setPassword(
                $this->passwordHasher->hashPassword(
                    $user2,
                    'testtest'
                )
            );
        $this->addReference(self::USER_REFERENCE .'2', $user2);

        $manager->persist($user2);
        $manager->flush();


        //User Test
        $user3 = new User();
        $user3
            ->setEmail('guillaume.prost0@gmail.com')
            ->setName('Guillaume')
            ->setFirstName('Prost')
            ->setPassword(
                $this->passwordHasher->hashPassword(
                    $user3,
                    'adoptme'
                )
            );

        $this->addReference(self::USER_REFERENCE .'3', $user3);

        $manager->persist($user3);

        // Super administrator: the platform team's back-office (/admin).
        $admin = (new User())
            ->setEmail('admin@adoptafriend.fr')
            ->setName('Admin')
            ->setFirstName('Super')
            ->setSuperAdmin(true);
        $admin->setPassword($this->passwordHasher->hashPassword($admin, 'superadmin'));
        $this->addReference(self::SUPER_ADMIN_REFERENCE, $admin);
        $manager->persist($admin);

        // Volunteer of Association 1, next to test@test.com who runs it.
        $volunteer = (new User())
            ->setEmail('benevole@test.com')
            ->setName('Martin')
            ->setFirstName('Léa');
        $volunteer->setPassword($this->passwordHasher->hashPassword($volunteer, 'benevole'));
        $this->addReference(self::VOLUNTEER_REFERENCE, $volunteer);
        $manager->persist($volunteer);

        // The fixture accounts have confirmed their address.
        foreach ([$user1, $user2, $user3, $admin, $volunteer] as $user) {
            $user->setIsVerified(true);
        }

        $manager->flush();
    }

    public function getOrder(): int
    {
        return 1;
    }
}
