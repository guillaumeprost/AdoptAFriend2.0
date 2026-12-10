<?php

namespace App\Tests\Functional;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus as Step;
use App\Entity\AdoptionRequest\RequestKind;
use App\Entity\Notification\Notification;
use App\Entity\Animal\Animal;
use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\User;
use App\Service\AdoptionWorkflow;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * #46: the other families wait on a list while one request is accepted.
 */
final class WaitingListTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $member;
    private User $first;
    private User $second;
    private User $third;
    private Dog $rex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge');
        $this->member = $this->createUser('member', $this->shelter);
        $this->first = $this->createUser('first');
        $this->second = $this->createUser('second');
        $this->third = $this->createUser('third');
        $this->rex = $this->createDog('Rex', $this->member, $this->shelter);
        $this->em->flush();
    }

    public function testAcceptingAFamilyPutsTheOthersOnTheWaitingList(): void
    {
        $chosen = $this->request($this->first, [Step::Reviewing]);
        $second = $this->request($this->second, [Step::Meeting]);
        $third = $this->request($this->third);
        $refused = $this->request($this->createUser('refused'), [Step::Refused]);
        $this->em->flush();

        $this->client->loginUser($this->member);
        $this->moveThroughUi($chosen, Step::Accepted);

        foreach ([$second, $third] as $request) {
            $waiting = $this->reload($request);
            self::assertSame(Step::Waitlisted, $waiting->status);
            self::assertSame(AdoptionWorkflow::WAITLISTED_BECAUSE_ACCEPTED, $waiting->getStatusChanges()->last()->note);
        }
        self::assertSame(Step::Refused, $this->reload($refused)->status, 'closed requests are left alone');

        // The association sees the list, in the order the requests arrived.
        $crawler = $this->client->request('GET', '/adoption-request/' . $chosen->getId());
        self::assertSame(['Second second', 'Third third'], $crawler->filter('[aria-labelledby="waiting-list-title"] li a')->each(fn ($a) => $a->text()));

        // The family sees where it stands.
        $this->client->loginUser($this->third);
        $this->client->request('GET', '/adoption-request/' . $third->getId());
        self::assertSelectorTextContains('body', 'Tu es en liste d\'attente pour Rex (position 2 sur 2).');
        self::assertSelectorNotExists('[aria-labelledby="waiting-list-title"]', 'the list is for the association');
    }

    public function testFosterRequestsStayOutOfTheListAndWaitingFamiliesAreNotified(): void
    {
        $this->rex->setForFoster(true);
        $chosen = $this->request($this->first, [Step::Reviewing]);
        $waiting = $this->request($this->second);
        $foster = $this->request($this->third, [Step::Reviewing], RequestKind::Foster);

        $this->client->loginUser($this->member);
        $this->moveThroughUi($chosen, Step::Accepted);

        self::assertSame(Step::Waitlisted, $this->reload($waiting)->status);
        self::assertSame(Step::Reviewing, $this->reload($foster)->status, 'the foster path (#33) has no waiting list');
        $titles = array_map(fn (Notification $n) => $n->title, $this->em->getRepository(Notification::class)->findBy(['recipient' => $this->second]));
        self::assertContains('Ta demande pour Rex est en liste d\'attente', $titles);
    }

    public function testTheNextFamilyIsReactivatedWhenTheAdoptionFallsThrough(): void
    {
        $chosen = $this->request($this->first, [Step::Reviewing]);
        $next = $this->request($this->second);
        $this->client->loginUser($this->member);
        $this->moveThroughUi($chosen, Step::Accepted);

        self::assertSame(Step::Waitlisted, $this->reload($next)->status);

        // The accepted family withdraws: the waiting list is studied again by itself (#131).
        $this->client->loginUser($this->first);
        $this->moveThroughUi($chosen, Step::Cancelled);
        self::assertSame(Step::Cancelled, $this->reload($chosen)->status);
        $reactivated = $this->reload($next);
        self::assertSame(Step::Reviewing, $reactivated->status);
        self::assertSame(AdoptionWorkflow::REACTIVATED_BECAUSE_ACCEPTANCE_FELL, $reactivated->getStatusChanges()->last()->note);
        self::assertNull($reactivated->getStatusChanges()->last()->author, 'done automatically');

        $titles = fn (User $user) => array_map(fn (Notification $n) => $n->title, $this->em->getRepository(Notification::class)->findBy(['recipient' => $user->getId()]));
        self::assertContains('Ta demande pour Rex est de nouveau à l\'étude', $titles($this->second));
        self::assertContains('Rex cherche de nouveau une famille : 1 demande de la liste d\'attente à étudier', $titles($this->member));
    }

    public function testRefusingOrGoingBackFromAnAcceptanceReactivatesTheListToo(): void
    {
        $chosen = $this->request($this->first, [Step::Reviewing]);
        $this->request($this->second);
        $this->request($this->third);
        $this->client->loginUser($this->member);
        $this->moveThroughUi($chosen, Step::Accepted);
        $this->moveThroughUi($chosen, Step::Meeting);

        $statuses = array_map(fn (AdoptionRequest $r) => $r->status, $this->em->getRepository(AdoptionRequest::class)->findBy([], ['id' => 'ASC']));
        self::assertSame([Step::Meeting, Step::Reviewing, Step::Reviewing], $statuses);
    }

    public function testOnlyOneAcceptedFamilyAtATime(): void
    {
        // #132
        $chosen = $this->request($this->first, [Step::Reviewing, Step::Accepted]);
        $other = $this->request($this->second, [Step::Reviewing]);
        $workflow = static::getContainer()->get(AdoptionWorkflow::class);
        self::assertNotContains(Step::Accepted, $workflow->availableSteps($other, $this->member));

        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/adoption-request/' . $other->getId());
        self::assertCount(0, $crawler->filter('input[name="adoption_request_move[to]"][value="accepted"]'));
        self::assertSelectorTextContains('main', 'La demande de First first est déjà acceptée');

        try {
            $workflow->move($this->reload($other), Step::Accepted, $this->em->find(User::class, $this->member->getId()));
            self::fail('a second acceptance must be refused');
        } catch (\DomainException $e) {
            self::assertStringContainsString('est déjà acceptée pour Rex', $e->getMessage());
        }

        // Once the first one is refused, the other can be accepted.
        $this->moveThroughUi($chosen, Step::Refused);
        $this->moveThroughUi($other, Step::Accepted);
        self::assertSame(Step::Accepted, $this->reload($other)->status);
    }

    public function testTheAssociationCanWaitlistByHandAndTheAdoptionClosesTheList(): void
    {
        $chosen = $this->request($this->first, [Step::Reviewing, Step::Accepted]);
        $late = $this->request($this->second);
        $workflow = static::getContainer()->get(AdoptionWorkflow::class);
        self::assertContains(Step::Waitlisted, $workflow->availableSteps($late, $this->member));

        $this->client->loginUser($this->member);
        $this->moveThroughUi($late, Step::Waitlisted);
        $waiting = $this->reload($late);
        self::assertSame(Step::Waitlisted, $waiting->status);
        self::assertSame([Step::Cancelled], $workflow->availableSteps($waiting, $waiting->getAdopter()), 'the family can still withdraw');

        $this->moveThroughUi($chosen, Step::Adopted);
        $closed = $this->reload($late);
        self::assertSame(Step::Refused, $closed->status);
        self::assertSame(AdoptionWorkflow::CLOSED_BECAUSE_ADOPTED, $closed->getStatusChanges()->last()->note);
        self::assertSame(Animal::STATUS_ADOPTED, $this->em->find(Animal::class, $this->rex->getId())?->status);
    }

    /** @param list<Step> $then */
    private function request(User $adopter, array $then = [], RequestKind $kind = RequestKind::Adoption): AdoptionRequest
    {
        $request = (new AdoptionRequest())->setAdopter($adopter)->setKind($kind);
        $request->setDescription('Bonjour');
        $this->rex->addAdoptionRequest($request);
        $request->moveTo(Step::New, $adopter);
        foreach ($then as $step) {
            $request->moveTo($step, $this->member);
        }
        $this->em->persist($request);
        $this->em->flush();

        return $request;
    }

    private function moveThroughUi(AdoptionRequest $request, Step $to): void
    {
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        $form = $crawler->filter('form[action="/adoption-request/' . $request->getId() . '/move"]')->form();
        $field = $form['adoption_request_move[to]'];
        self::assertInstanceOf(ChoiceFormField::class, $field);
        $field->select($to->value);
        $this->client->submit($form);
    }

    private function reload(AdoptionRequest $request): AdoptionRequest
    {
        $this->em->clear();
        $reloaded = $this->em->find(AdoptionRequest::class, $request->getId());
        self::assertInstanceOf(AdoptionRequest::class, $reloaded);

        return $reloaded;
    }
}
