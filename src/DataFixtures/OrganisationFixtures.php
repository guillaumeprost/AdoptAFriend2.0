<?php

namespace App\DataFixtures;

use App\Entity\AssociationKind;
use App\Entity\CaredSpecies;
use App\Entity\Organisation;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\OrderedFixtureInterface;
use Doctrine\Persistence\ObjectManager;

class OrganisationFixtures extends Fixture implements OrderedFixtureInterface
{
    private const CITIES = [
        ['Lyon', '69003', 45.760, 4.850],
        ['Villeurbanne', '69100', 45.771, 4.890],
        ['Paris', '75011', 48.859, 2.380],
        ['Marseille', '13001', 43.297, 5.381],
        ['Bordeaux', '33000', 44.838, -0.579],
        ['Strasbourg', '67000', 48.573, 7.752],
        ['Grenoble', '38000', 45.188, 5.724],
        ['Nantes', '44000', 47.218, -1.554],
        ['Lille', '59000', 50.629, 3.057],
    ];

    public function load(ObjectManager $manager): void
    {
        for ($i = 1; $i < 10; $i++) {
            $organisation = new Organisation();
            $organisation->setName('Association ' . $i);
            // Type and animals cared for (#72), varied for the search filters.
            $organisation->kind = AssociationKind::cases()[$i % count(AssociationKind::cases())];
            $organisation->setCaredSpecies(match ($i % 3) {
                0 => [CaredSpecies::Dog, CaredSpecies::Cat],
                1 => [CaredSpecies::Dog],
                default => [CaredSpecies::Cat, CaredSpecies::SmallPets],
            });
            $organisation->setDescription(
                'Lorem ipsum dolor sit amet, consectetur adipiscing elit. 
            Suspendisse sed tristique justo. Morbi luctus, eros a fringilla fringilla, leo ligula dignissim arcu, at congue ipsum arcu ac ante. 
            Sed suscipit orci quis luctus viverra. 
            Quisque sed porttitor ex, eleifend ultrices orci. Sed ligula enim, facilisis vel elit a, porttitor congue ligula. 
            Nunc in leo at ligula bibendum pulvinar. Sed convallis porttitor tristique. 
            Phasellus nisi erat, finibus at odio ac, euismod vehicula mi.'
            );
            $images = [];
            for ($j = 1; $j < mt_rand(1, 3); $j++) {
                $images[] = str_replace('%d', mt_rand(1, 10), 'organisation%d.jpg');
            }
            $organisation->setImages($images);
            $organisation->setLogo('logo' . mt_rand(1, 9) . '.jpg');

            // A city and its coordinates, for the search by distance (#73).
            [$city, $postalCode, $lat, $lng] = self::CITIES[($i - 1) % count(self::CITIES)];
            $organisation->getAddress()->city = $city;
            $organisation->getAddress()->postalCode = $postalCode;
            $organisation->getLocation()->lat = $lat;
            $organisation->getLocation()->lng = $lng;

            // test@test.com runs the first association, to try the association side.
            if ($i === 1) {
                $organisation->addUser($this->getReference(UserFixtures::USER_REFERENCE . '2', User::class), \App\Entity\OrganisationRole::Admin);
                $organisation->addUser($this->getReference(UserFixtures::VOLUNTEER_REFERENCE, User::class), \App\Entity\OrganisationRole::Volunteer);
            }

            $manager->persist($organisation);
        }
        $manager->flush();
    }

    public function getOrder(): int
    {
        return 2;
    }
}
