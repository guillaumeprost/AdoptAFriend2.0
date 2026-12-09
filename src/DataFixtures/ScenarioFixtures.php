<?php

namespace App\DataFixtures;

use App\Entity\Alert\AlertFrequency;
use App\Entity\Alert\SavedSearch;
use App\Entity\Animal\Animal;
use App\Entity\Animal\Cat;
use App\Entity\Animal\IdentificationType;
use App\Entity\Membership\MembershipRequest;
use App\Entity\Organisation;
use App\Entity\Report\Report;
use App\Entity\Report\ReportReason;
use App\Entity\User;
use App\Entity\ValueObject\Address;
use App\Entity\ValueObject\GeoPoint;
use App\Utils\Animal\Affinities;
use App\Utils\Animal\Sex;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\OrderedFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Data to try the features added since the first fixtures: cats, an animal offered
 * by a private person, identification, saved searches, a join request waiting for
 * an answer and reports in the moderation queue.
 */
class ScenarioFixtures extends Fixture implements OrderedFixtureInterface
{
    public function load(ObjectManager $manager): void
    {
        $bruce = $this->getReference(UserFixtures::USER_REFERENCE . '1', User::class);
        $guillaume = $this->getReference(UserFixtures::USER_REFERENCE . '3', User::class);
        $member = $this->getReference(UserFixtures::USER_REFERENCE . '2', User::class);
        $association = $member->getOrganisation();
        \assert($association instanceof Organisation);

        $cats = [
            ['Minette', Sex::TYPE_FEMALE, Cat\Lifestyle::Indoor, 'Lyon', '69003', '8 Cours Gambetta', 45.754, 4.843],
            ['Pacha', Sex::TYPE_MALE, Cat\Lifestyle::Both, 'Lyon', '69004', '3 Place de la Croix-Rousse', 45.774, 4.832],
            ['Caramel', Sex::TYPE_MALE, Cat\Lifestyle::Outdoor, 'Paris', '75011', '20 Rue Oberkampf', 48.865, 2.374],
            ['Plume', Sex::TYPE_FEMALE, Cat\Lifestyle::Indoor, 'Bordeaux', '33000', '9 Rue Notre-Dame', 44.850, -0.571],
        ];
        foreach ($cats as $i => [$name, $sex, $lifestyle, $city, $postal, $line1, $lat, $lng]) {
            $cat = $this->cat($name, $sex, $lifestyle, $city, $postal, $line1, $lat, $lng);
            $cat->setManager($member);
            $cat->setOrganisation($association);
            $cat->setForFoster($i === 1);
            $manager->persist($cat);
        }

        // A private person (not an association) rehoming their own cat.
        $private = $this->cat('Grisou', Sex::TYPE_MALE, Cat\Lifestyle::Indoor, 'Lyon', '69006', '15 Boulevard des Belges', 45.771, 4.851);
        $private->setManager($bruce);
        $manager->persist($private);

        // Identification on the association's first dogs, for the adoption contract.
        foreach ($manager->getRepository(Animal::class)->findBy(['organisation' => $association], limit: 3) as $i => $animal) {
            $animal->identificationType = $i === 2 ? IdentificationType::Tattoo : IdentificationType::Chip;
            $animal->identificationNumber = $i === 2 ? '2ABC123' : '25026910000' . str_pad((string) $i, 4, '0', STR_PAD_LEFT);
        }

        // Saved searches with email alerts.
        $dogs = new SavedSearch($bruce, ['type' => 'dog', 'place' => 'Lyon', 'radiusKm' => '20']);
        $dogs->name = 'Chiens autour de Lyon';
        $manager->persist($dogs);
        $cats = new SavedSearch($bruce, ['type' => 'cat']);
        $cats->name = 'Tous les chats';
        $cats->frequency = AlertFrequency::Immediate;
        $manager->persist($cats);

        // guillaume.prost0@gmail.com asked to join Association 1: test@test.com decides.
        $manager->persist(new MembershipRequest($association, $guillaume, 'Bonjour, je suis disponible le week-end pour les promenades et le covoiturage.'));

        // Moderation queue of the super administrator.
        $animal = $manager->getRepository(Animal::class)->findOneBy(['organisation' => $association]);
        \assert($animal instanceof Animal);
        $report = Report::ofAnimal($animal, $guillaume);
        $report->reason = ReportReason::Duplicate;
        $report->message = 'Cette annonce apparaît deux fois avec des photos différentes.';
        $manager->persist($report);
        $organisation = $manager->getRepository(Organisation::class)->findOneBy(['name' => 'Association 5']);
        \assert($organisation instanceof Organisation);
        $report = Report::ofOrganisation($organisation, null);
        $report->reason = ReportReason::Fraud;
        $report->message = 'On m\'a demandé un virement avant même de voir le chien.';
        $report->contactEmail = 'visiteur@example.com';
        $manager->persist($report);

        $manager->flush();
    }

    private function cat(string $name, string $sex, Cat\Lifestyle $lifestyle, string $city, string $postal, string $line1, float $lat, float $lng): Cat
    {
        $cat = new Cat();
        $cat->setName($name);
        $cat->setSex($sex);
        $cat->lifestyle = $lifestyle;
        $cat->fivFelvTested = true;
        $cat->setDescription(sprintf('%s est un chat affectueux qui aime les siestes au soleil et les caresses.', $name));
        $cat->setBirthDate((new \DateTime())->modify('-' . random_int(6, 96) . ' months'));
        $cat->setWeight(random_int(3, 6));
        $cat->setVaccination(true);
        $cat->setSterilized(true);
        $cat->setDewormed(true);
        $cat->setPrice(random_int(80, 180));
        $cat->setChildAffinities(Affinities::cases()[array_rand(Affinities::cases())]);
        $cat->setDogsAffinities(Affinities::cases()[array_rand(Affinities::cases())]);
        $cat->setCatsAffinities(Affinities::cases()[array_rand(Affinities::cases())]);

        $address = new Address();
        $address->line1 = $line1;
        $address->postalCode = $postal;
        $address->city = $city;
        $address->country = 'FR';
        $cat->setAddress($address);
        $location = new GeoPoint();
        $location->lat = $lat;
        $location->lng = $lng;
        $cat->setLocation($location);

        return $cat;
    }

    public function getOrder(): int
    {
        return 5;
    }
}
