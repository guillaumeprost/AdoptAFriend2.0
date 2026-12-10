<?php

namespace App\Tests\Functional;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus as Step;
use App\Entity\AdoptionRequest\Questionnaire\FosterDuration;
use App\Entity\AdoptionRequest\RequestKind;
use App\Entity\Animal\Animal;
use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\User;
use App\Service\AdoptionWorkflow;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * #33: foster requests have their own questionnaire and steps.
 */
final class FosterRequestTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $member;
    private User $fosterer;
    private User $adopter;
    private Dog $both;   // for adoption and for foster
    private Dog $foster; // for foster only

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge');
        $this->member = $this->createUser('member', $this->shelter);
        $this->fosterer = $this->createUser('fosterer');
        $this->adopter = $this->createUser('adopter');
        $this->both = $this->createDog('Both', $this->member, $this->shelter);
        $this->both->setForFoster(true);
        $this->foster = $this->createDog('Fosty', $this->member, $this->shelter);
        $this->foster->setForAdoption(false);
        $this->foster->setForFoster(true);
        $this->em->flush();
    }

    public function testTheButtonsFollowTheListing(): void
    {
        $this->client->loginUser($this->fosterer);

        $crawler = $this->client->request('GET', '/animal/display/' . $this->both->getId());
        self::assertCount(1, $crawler->selectLink('Envoyer ma demande'));
        self::assertCount(1, $crawler->selectLink('Proposer un accueil'));

        $crawler = $this->client->request('GET', '/animal/display/' . $this->foster->getId());
        self::assertCount(0, $crawler->selectLink('Envoyer ma demande'));
        self::assertCount(1, $crawler->selectLink('Proposer un accueil'));

        // A foster-only listing never gets an adoption request, whatever the URL says.
        $this->client->request('GET', '/adoption-request/create/' . $this->foster->getId());
        self::assertSelectorTextContains('h1', 'Propose d\'accueillir Fosty');
        $this->client->request('GET', '/adoption-request/create/' . $this->both->getId() . '?kind=foster');
        self::assertSelectorExists('[name="adoption_request_demand[questionnaire][fosterDuration]"]');
        self::assertSelectorTextContains('title', 'Demande d\'accueil • Both');
        $this->client->request('GET', '/adoption-request/create/' . $this->both->getId() . '?kind=adoption');
        self::assertSelectorNotExists('[name="adoption_request_demand[questionnaire][fosterDuration]"]');

        // #123: offering both and no kind given: an explicit choice, not an adoption by default.
        $crawler = $this->client->request('GET', '/adoption-request/create/' . $this->both->getId());
        self::assertSelectorTextContains('h1', 'Adopter ou accueillir Both ?');
        self::assertSelectorNotExists('form[name="adoption_request_demand"]');
        self::assertSame('/adoption-request/create/' . $this->both->getId() . '?kind=adoption', $crawler->selectLink('Demander à adopter')->attr('href'));
        self::assertSame('/adoption-request/create/' . $this->both->getId() . '?kind=foster', $crawler->selectLink('Proposer un accueil')->attr('href'));
    }

    public function testAFosterRequestHasItsOwnQuestionnaire(): void
    {
        $this->client->loginUser($this->fosterer);
        $crawler = $this->client->request('GET', '/adoption-request/create/' . $this->both->getId() . '?kind=foster');
        $form = $crawler->selectButton('Envoyer ma demande')->form();
        $household = [
            'adoption_request_demand[questionnaire][housing]' => 'house',
            'adoption_request_demand[questionnaire][garden]' => '1',
            'adoption_request_demand[questionnaire][children]' => 'none',
            'adoption_request_demand[questionnaire][hoursAlone]' => '2-4',
            'adoption_request_demand[description]' => 'Je peux l\'accueillir.',
        ];

        // Foster questions are required.
        $this->client->submit($form, $household);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Indique combien de temps tu peux l\'accueillir');
        self::assertSelectorTextContains('body', 'Indique à partir de quand tu es disponible');

        $crawler = $this->client->request('GET', '/adoption-request/create/' . $this->both->getId() . '?kind=foster');
        $form = $crawler->selectButton('Envoyer ma demande')->form();
        $this->client->submit($form, $household + [
            'adoption_request_demand[questionnaire][fosterDuration]' => 'months',
            'adoption_request_demand[questionnaire][fosterFrom]' => (new \DateTimeImmutable('+1 week'))->format('Y-m-d'),
            'adoption_request_demand[questionnaire][canTravel]' => '1',
            'adoption_request_demand[questionnaire][fosterExperience]' => 'Deux chats pour une autre association.',
        ]);
        self::assertResponseRedirects();
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Ta proposition d\'accueil');

        $request = $this->em->getRepository(AdoptionRequest::class)->findOneBy(['adopter' => $this->fosterer]);
        self::assertInstanceOf(AdoptionRequest::class, $request);
        self::assertSame(RequestKind::Foster, $request->kind);
        self::assertSame(FosterDuration::Months, $request->questionnaire->fosterDuration);
        self::assertTrue($request->questionnaire->canTravel);

        // #118: announced as a foster offer, not as an adoption.
        $notification = $this->em->getRepository(\App\Entity\Notification\Notification::class)->findOneBy(['recipient' => $this->member]);
        self::assertInstanceOf(\App\Entity\Notification\Notification::class, $notification);
        self::assertSame('Nouvelle demande d\'accueil pour Both', $notification->title);
        self::assertSame('Fosterer fosterer propose d\'accueillir Both.', $notification->body);

        // The association reads it, filtered as a foster request.
        $this->client->loginUser($this->member);
        $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertSelectorTextContains('body', '1 à 3 mois');
        self::assertSelectorTextContains('title', 'Demande d\'accueil pour Both');
        self::assertSelectorTextContains('body', 'Deux chats pour une autre association.');
        self::assertSame(['Fosterer'], $this->adoptersOnReceived('?kind=foster'));
        self::assertSame([], $this->adoptersOnReceived('?kind=adoption'));
    }

    public function testTheFosterPathAndTheAnimalStaysAdoptable(): void
    {
        $request = $this->request($this->fosterer, $this->both, RequestKind::Foster);
        $this->client->loginUser($this->member);

        // Foster steps, not adoption ones.
        self::assertSame(['reviewing', 'meeting', 'refused'], $this->availableSteps($request));
        foreach ([Step::Reviewing, Step::Fostering] as $step) {
            $this->move($request, $step);
        }
        self::assertSame(['foster_ended', 'adopted'], $this->availableSteps($request));

        // In foster care: shown as such, still adoptable, no more foster offers.
        $this->client->loginUser($this->adopter);
        $crawler = $this->client->request('GET', '/animal/display/' . $this->both->getId());
        self::assertSelectorTextContains('main', 'En famille d\'accueil');
        self::assertCount(1, $crawler->selectLink('Envoyer ma demande'));
        self::assertCount(0, $crawler->selectLink('Proposer un accueil'));

        // The foster family can't cancel a foster in progress.
        $this->client->loginUser($this->fosterer);
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertCount(0, $crawler->filter('form[action$="/move"]'));

        $this->client->loginUser($this->member);
        $this->move($request, Step::FosterEnded);
        self::assertSame(Step::FosterEnded, $this->reload($request)->status);
        self::assertFalse($this->reload($request)->isOpen());

        // #119: the foster family hears about the start and the end in their own words.
        $titles = array_map(
            fn ($notification) => $notification->title,
            $this->em->getRepository(\App\Entity\Notification\Notification::class)->findBy(['recipient' => $this->fosterer->getId()]),
        );
        self::assertContains('C\'est parti : l\'accueil de Both démarre !', $titles);
        self::assertContains('L\'accueil de Both est terminé : merci pour tout !', $titles);
    }

    /** #123: one foster family at a time. */
    public function testStartingAFosterClosesTheOtherFosterOffers(): void
    {
        $chosen = $this->request($this->fosterer, $this->both, RequestKind::Foster, [Step::Reviewing]);
        $other = $this->request($this->createUser('other'), $this->both, RequestKind::Foster);
        $adoption = $this->request($this->adopter, $this->both, RequestKind::Adoption);

        $this->client->loginUser($this->member);
        $this->move($chosen, Step::Fostering);

        self::assertSame(Step::Refused, $this->reload($other)->status, 'the other foster offer is closed');
        self::assertSame(Step::New, $this->reload($adoption)->status, 'the adoption requests go on');
        $notification = $this->em->getRepository(\App\Entity\Notification\Notification::class)->findOneBy(['recipient' => $this->reload($other)->getAdopter()]);
        self::assertInstanceOf(\App\Entity\Notification\Notification::class, $notification);
        self::assertSame('Both a trouvé une famille d\'accueil', $notification->title);

        // No new foster offer while it lasts, even through the URL; no choice screen either.
        $late = $this->createUser('late');
        $this->em->flush();
        $this->client->loginUser($late);
        $this->client->request('GET', '/adoption-request/create/' . $this->both->getId() . '?kind=foster');
        self::assertResponseRedirects('/animal/display/' . $this->both->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-info', 'Both est déjà en famille d\'accueil');
        $this->client->request('GET', '/adoption-request/create/' . $this->both->getId());
        self::assertSelectorExists('form[name="adoption_request_demand"]');
        self::assertSelectorNotExists('[name="adoption_request_demand[questionnaire][fosterDuration]"]');
    }

    public function testAnAdoptionEndsTheFosterInProgress(): void
    {
        $foster = $this->request($this->fosterer, $this->both, RequestKind::Foster, [Step::Reviewing, Step::Fostering]);
        $adoption = $this->request($this->adopter, $this->both, RequestKind::Adoption, [Step::Reviewing, Step::Accepted]);
        $this->client->loginUser($this->member);

        $this->move($adoption, Step::Adopted);

        $ended = $this->reload($foster);
        self::assertSame(Step::FosterEnded, $ended->status);
        self::assertSame(AdoptionWorkflow::FOSTER_ENDED_BECAUSE_ADOPTED, $ended->getStatusChanges()->last()->note);
    }

    public function testTheFosterFamilyAdoptsWithoutANewRequest(): void
    {
        $foster = $this->request($this->fosterer, $this->both, RequestKind::Foster, [Step::Reviewing, Step::Fostering]);
        $other = $this->request($this->adopter, $this->both, RequestKind::Adoption);
        $this->client->loginUser($this->member);

        $this->move($foster, Step::Adopted);

        self::assertSame(Step::Adopted, $this->reload($foster)->status);
        self::assertSame(Animal::STATUS_ADOPTED, $this->em->find(Animal::class, $this->both->getId())?->status);
        self::assertSame(Step::Refused, $this->reload($other)->status);
        $this->client->request('GET', '/adoption-request/' . $foster->getId());
        self::assertSelectorTextContains('.aaf-steps, ol, body', 'Accueil en cours');
    }

    /** @param list<Step> $then */
    private function request(User $person, Dog $dog, RequestKind $kind, array $then = []): AdoptionRequest
    {
        $request = (new AdoptionRequest())->setKind($kind)->setAdopter($person);
        $request->setDescription('Bonjour');
        $dog->addAdoptionRequest($request);
        $request->moveTo(Step::New, $person);
        foreach ($then as $step) {
            $request->moveTo($step, $this->member);
        }
        $this->em->persist($request);
        $this->em->flush();

        return $request;
    }

    /** @return list<string> */
    private function availableSteps(AdoptionRequest $request): array
    {
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());

        return $crawler->filter('[name="adoption_request_move[to]"] option, input[name="adoption_request_move[to]"]')
            ->each(fn ($node) => (string) $node->attr('value'));
    }

    private function move(AdoptionRequest $request, Step $to): void
    {
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        $form = $crawler->filter('form[action="/adoption-request/' . $request->getId() . '/move"]')->form();
        $field = $form['adoption_request_move[to]'];
        self::assertInstanceOf(ChoiceFormField::class, $field);
        $field->select($to->value);
        $this->client->submit($form);
        self::assertResponseRedirects('/adoption-request/' . $request->getId(), null, $to->value);
    }

    private function reload(AdoptionRequest $request): AdoptionRequest
    {
        $this->em->clear();
        $fresh = $this->em->find(AdoptionRequest::class, $request->getId());
        self::assertInstanceOf(AdoptionRequest::class, $fresh);

        return $fresh;
    }

    /** @return list<string> */
    private function adoptersOnReceived(string $query): array
    {
        $crawler = $this->client->request('GET', '/adoption-request/received' . $query . '&step=all');

        return $crawler->filter('.aaf-table tbody tr td:first-child strong, .aaf-table tbody tr td:first-child a')
            ->each(fn ($node) => explode(' ', trim($node->text()))[0]);
    }
}
