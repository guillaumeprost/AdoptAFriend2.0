<?php

namespace App\Tests\E2e;

use App\Entity\Animal\Animal;
use App\Entity\Animal\Cat;
use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\User;
use App\Entity\ValueObject\Address;
use App\Entity\ValueObject\GeoPoint;
use App\Utils\Animal\Affinities;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Bundle\FixturesBundle\FixtureGroupInterface;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Small, fixed data set for the end-to-end tests (e2e/). Loaded with
 * `doctrine:fixtures:load --group=e2e --env=e2e`; the tests rely on these exact values.
 */
final class E2eFixtures extends Fixture implements FixtureGroupInterface
{
    public const PASSWORD = 'e2e-password';

    public function __construct(private readonly UserPasswordHasherInterface $hasher)
    {
    }

    public static function getGroups(): array
    {
        return ['e2e'];
    }

    public function load(ObjectManager $manager): void
    {
        $shelter = new Organisation();
        $shelter->setName('Refuge des Collines');
        $shelter->setDescription('Refuge de test pour les tests end-to-end.');
        $shelter->setImages([]);
        $shelter->setAddress($this->address('1 Place Bellecour', '69002', 'Lyon'));
        $manager->persist($shelter);

        $member = $this->user('membre@e2e.test', 'Martin', 'Camille');
        $shelter->addUser($member, \App\Entity\OrganisationRole::Admin);
        $adopter = $this->user('adoptant@e2e.test', 'Durand', 'Alex');
        $otherAdopter = $this->user('adoptant2@e2e.test', 'Petit', 'Sam');
        $manager->persist($member);
        $manager->persist($adopter);
        $manager->persist($otherAdopter);
        $manager->persist($this->user('admin@e2e.test', 'Admin', 'Dominique')->setSuperAdmin(true));

        $lyon = [45.7578, 4.8320];
        $paris = [48.8566, 2.3522];
        foreach ([
            // name, class, sex, vaccinated, adoption, foster, place, adopted
            ['Rex', Dog::class, 'male', true, true, false, $lyon, false],
            ['Bella', Dog::class, 'female', false, true, true, $lyon, false],
            ['Mina', Cat::class, 'female', true, false, true, $paris, false],
            ['Filou', Cat::class, 'male', false, true, false, $paris, false],
            ['Oscar', Dog::class, 'male', true, true, false, $lyon, true],
        ] as [$name, $class, $sex, $vaccinated, $adoption, $foster, $place, $adopted]) {
            $animal = new $class();
            $animal->setName($name)
                ->setSex($sex)
                ->setVaccination($vaccinated)
                ->setSterilized(true)
                ->setDewormed(true)
                ->setImages([])
                ->setManager($member)
                ->setOrganisation($shelter);
            $animal->setDescription(sprintf('%s attend sa famille.', $name));
            $animal->setForAdoption($adoption);
            $animal->setForFoster($foster);
            $animal->setChildAffinities(Affinities::cases()[0]);
            $animal->setDogsAffinities(Affinities::cases()[0]);
            $animal->setCatsAffinities(Affinities::cases()[0]);
            $animal->setAddress($place === $lyon ? $this->address('1 Place Bellecour', '69002', 'Lyon') : $this->address('14 Rue de Charonne', '75011', 'Paris'));
            $location = new GeoPoint();
            [$location->lat, $location->lng] = $place;
            $animal->setLocation($location);
            if ($adopted) {
                $animal->setStatus(Animal::STATUS_ADOPTED);
            }
            $manager->persist($animal);
        }

        $manager->flush();
    }

    private function user(string $email, string $name, string $firstName): User
    {
        $user = (new User())->setEmail($email)->setName($name)->setFirstName($firstName)->setIsVerified(true);

        return $user->setPassword($this->hasher->hashPassword($user, self::PASSWORD));
    }

    private function address(string $line1, string $postalCode, string $city): Address
    {
        $address = new Address();
        $address->line1 = $line1;
        $address->postalCode = $postalCode;
        $address->city = $city;

        return $address;
    }
}
