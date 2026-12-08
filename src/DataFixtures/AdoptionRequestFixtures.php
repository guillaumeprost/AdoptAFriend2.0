<?php

namespace App\DataFixtures;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus as Step;
use App\Entity\AdoptionRequest\Comment;
use App\Entity\AdoptionRequest\Questionnaire\Children;
use App\Entity\AdoptionRequest\Questionnaire\HoursAlone;
use App\Entity\AdoptionRequest\Questionnaire\Housing;
use App\Entity\Animal\Animal;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\OrderedFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Requests at every step for the animals of test@test.com's association,
 * sent by bruce@wayne.com and guillaume.prost0@gmail.com.
 */
class AdoptionRequestFixtures extends Fixture implements OrderedFixtureInterface
{
    public function load(ObjectManager $manager): void
    {
        $member = $this->getReference(UserFixtures::USER_REFERENCE . '2', User::class);
        $adopters = [
            $this->getReference(UserFixtures::USER_REFERENCE . '1', User::class),
            $this->getReference(UserFixtures::USER_REFERENCE . '3', User::class),
        ];
        $animals = $manager->getRepository(Animal::class)->findBy(['organisation' => $member->getOrganisation()], limit: 7);

        // Each scenario: the steps the request went through after "new".
        $scenarios = [
            [],
            [Step::Reviewing],
            [Step::Reviewing, Step::Meeting],
            [Step::Reviewing, Step::Meeting, Step::Accepted],
            [Step::Reviewing, Step::Refused],
            [Step::Cancelled],
            [Step::Reviewing, Step::Meeting],
        ];

        foreach ($animals as $i => $animal) {
            $adopter = $adopters[$i % 2];
            $request = new AdoptionRequest();
            $request->setAdopter($adopter);
            $request->setDescription(sprintf('Bonjour, %s nous a fait craquer ! Nous avons beaucoup de temps à lui consacrer.', $animal->getName()));
            $q = $request->questionnaire;
            $q->housing = $i % 3 === 0 ? Housing::Apartment : Housing::House;
            $q->garden = $q->housing === Housing::House;
            $q->children = [Children::None, Children::Under6, Children::Over6][$i % 3];
            $q->hoursAlone = [HoursAlone::UpTo2, HoursAlone::From2To4, HoursAlone::From4To6][$i % 3];
            $q->otherPets = $i % 2 ? 'Un chat de 4 ans, habitué aux chiens.' : null;
            $q->availability = 'Le soir après 18 h et le samedi.';
            $q->phone = '06 12 34 56 7' . $i;
            $animal->addAdoptionRequest($request);
            $request->moveTo(Step::New, $adopter);

            foreach ($scenarios[$i] ?? [] as $step) {
                $request->moveTo($step, $step === Step::Cancelled ? $adopter : $member, match ($step) {
                    Step::Meeting => 'Rendez-vous proposé samedi à 10 h au refuge.',
                    Step::Refused => 'Nous cherchons une famille avec jardin pour ce chien.',
                    default => null,
                });
            }

            if (($scenarios[$i] ?? []) !== []) {
                $note = (new Comment())->setAuthor($member)->setContent('Appelé le 12/11, très motivés. Vérifier le jardin à la visite.');
                $note->internal = true;
                $request->addComment($note);
                $manager->persist($note);
            }

            $manager->persist($request);
        }

        $manager->flush();
    }

    public function getOrder(): int
    {
        return 4;
    }
}
