<?php

namespace App\Tests\Functional;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus as Step;
use App\Entity\AdoptionRequest\Comment;
use App\Entity\AdoptionRequest\Questionnaire\Children;
use App\Entity\AdoptionRequest\Questionnaire\HoursAlone;
use App\Entity\AdoptionRequest\Questionnaire\Housing;
use App\Entity\Animal\Animal;
use App\Entity\Animal\Dog;
use App\Entity\Notification\Notification;
use App\Entity\Organisation;
use App\Entity\User;
use App\Service\AdoptionWorkflow;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * The association side of adoption requests: steps, history, internal notes,
 * automatic closing, the request form and the "Demandes reçues" work view.
 */
final class AdoptionWorkflowTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $member;      // member of the shelter
    private User $colleague;   // another member
    private User $adopter;
    private User $otherAdopter;
    private User $stranger;
    private Dog $rex;          // belongs to the shelter
    private Dog $medor;        // belongs to the shelter

    protected function setUp(): void
    {
        parent::setUp();

        $this->shelter = $this->createOrganisation('Refuge test');
        $this->member = $this->createUser('member', $this->shelter);
        $this->colleague = $this->createUser('colleague', $this->shelter);
        $this->adopter = $this->createUser('adopter');
        $this->otherAdopter = $this->createUser('other');
        $this->stranger = $this->createUser('stranger');
        $this->rex = $this->createDog('Rex', $this->member, $this->shelter);
        $this->medor = $this->createDog('Medor', $this->colleague, $this->shelter);
        $this->em->flush();
    }

    // --- Steps -------------------------------------------------------------

    public function testMemberWalksTheMainPathAndAdoptionClosesOtherRequests(): void
    {
        $chosen = $this->request($this->adopter, $this->rex);
        $other = $this->request($this->otherAdopter, $this->rex);
        $cancelled = $this->request($this->stranger, $this->rex, [Step::Cancelled]);
        $elsewhere = $this->request($this->otherAdopter, $this->medor);

        $this->client->loginUser($this->colleague); // any member of the organisation can act
        foreach ([Step::Reviewing, Step::Meeting, Step::Accepted, Step::Adopted] as $step) {
            $this->moveThroughUi($chosen, $step);
            self::assertResponseRedirects('/adoption-request/' . $chosen->getId());
        }

        self::assertSame(Step::Adopted, $this->reload($chosen)->status);
        $rex = $this->em->find(Animal::class, $this->rex->getId());
        self::assertSame(Animal::STATUS_ADOPTED, $rex->status);
        self::assertFalse($rex->isForAdoption(), 'no longer offered (#135)');
        self::assertFalse($rex->isForFoster());
        self::assertTrue($rex->isLookingForAFamily(), 'an adopted animal stays valid, so it can still be edited');

        // The timeline marks what happened by itself (#135).
        $this->client->loginUser($this->otherAdopter);
        $crawler = $this->client->request('GET', '/adoption-request/' . $other->getId());
        self::assertStringContainsString('Automatique Demande passée à', $crawler->filter('.aaf-feed__event')->last()->text());

        $closed = $this->reload($other);
        self::assertSame(Step::Refused, $closed->status);
        $last = $closed->getStatusChanges()->last();
        self::assertNull($last->author, 'closed automatically');
        self::assertSame(AdoptionWorkflow::CLOSED_BECAUSE_ADOPTED, $last->note);

        self::assertSame(Step::Cancelled, $this->reload($cancelled)->status, 'already closed requests are left alone');
        self::assertSame(Step::New, $this->reload($elsewhere)->status, 'other animals are not affected');
    }

    public function testCannotSkipToAStepThatIsNotNext(): void
    {
        $request = $this->request($this->adopter, $this->rex);
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        $field = $crawler->filter('input[name="adoption_request_move[to]"]')->each(fn ($input) => $input->attr('value'));
        self::assertSame(['reviewing', 'meeting', 'waitlisted', 'refused'], $field);

        $this->client->request('POST', '/adoption-request/' . $request->getId() . '/move', [
            'adoption_request_move' => ['to' => 'adopted', '_token' => $this->moveToken($crawler)],
        ]);
        self::assertSame(Step::New, $this->reload($request)->status);
    }

    public function testRefusalMessageIsShownToTheAdopter(): void
    {
        $request = $this->request($this->adopter, $this->rex);
        $this->client->loginUser($this->member);
        $this->moveThroughUi($request, Step::Refused, 'Nous cherchons une famille avec jardin.');

        $this->client->loginUser($this->adopter);
        $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertSelectorTextContains('.aaf-feed', 'Nous cherchons une famille avec jardin.');
        self::assertSelectorTextContains('body', 'Cette demande n\'a pas été retenue.');
    }

    public function testRefusedRequestCanBeReopenedUnlessTheAnimalWasAdopted(): void
    {
        $refused = $this->request($this->adopter, $this->rex, [Step::Refused]);
        $workflow = static::getContainer()->get(AdoptionWorkflow::class);

        self::assertSame([Step::Reviewing], $workflow->availableSteps($refused, $this->member));

        $this->rex->setStatus(Animal::STATUS_ADOPTED);
        self::assertSame([], $workflow->availableSteps($refused, $this->member));
    }

    public function testAdopterCanCancelAnOpenRequestAndNothingElse(): void
    {
        $request = $this->request($this->adopter, $this->rex, [Step::Reviewing]);
        $this->client->loginUser($this->adopter);

        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        $form = $crawler->selectButton('Annuler ma demande')->form();
        $this->client->submit($form);

        self::assertSame(Step::Cancelled, $this->reload($request)->status);
        $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Ta demande a été annulée.');
        self::assertSelectorNotExists('form[action$="/move"]', 'a cancelled request has no further step');
    }

    public function testHistoryRecordsWhoDidWhat(): void
    {
        $request = $this->request($this->adopter, $this->rex);
        $this->client->loginUser($this->member);
        $this->moveThroughUi($request, Step::Meeting, 'Samedi 10 h au refuge');

        $changes = $this->reload($request)->getStatusChanges();
        self::assertCount(2, $changes);
        self::assertNull($changes[0]->from);
        self::assertSame(Step::New, $changes[0]->to);
        self::assertSame(Step::New, $changes[1]->from);
        self::assertSame(Step::Meeting, $changes[1]->to);
        self::assertSame($this->member->getId(), $changes[1]->author->getId());
        self::assertSame('Samedi 10 h au refuge', $changes[1]->note);

        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertStringContainsString('a passé la demande à', $crawler->filter('.aaf-feed')->text());
        self::assertSelectorExists('.aaf-steps__item--current');
    }

    // --- Messages and internal notes ---------------------------------------

    public function testInternalNotesAreHiddenFromTheAdopter(): void
    {
        $request = $this->request($this->adopter, $this->rex);

        $this->client->loginUser($this->member);
        $this->postMessage($request, 'Pensez à vérifier le jardin', internal: true);
        $this->postMessage($request, 'Bonjour, quand êtes-vous disponible ?');

        // A colleague sees both
        $this->client->loginUser($this->colleague);
        $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertSelectorTextContains('.aaf-feed', 'Pensez à vérifier le jardin');
        self::assertSelectorTextContains('.aaf-feed__message--internal', 'Note interne');

        // The adopter only sees the message
        $this->client->loginUser($this->adopter);
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertStringNotContainsString('Pensez à vérifier le jardin', $crawler->html());
        self::assertSelectorTextContains('.aaf-feed', 'Bonjour, quand êtes-vous disponible ?');
        self::assertSelectorNotExists('input[name="comment[internal]"]');
    }

    public function testAdopterCannotPostAnInternalNote(): void
    {
        $request = $this->request($this->adopter, $this->rex);
        $this->client->loginUser($this->adopter);
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        $token = $crawler->filter('input[name="comment[_token]"]')->attr('value');

        $this->client->request('POST', '/adoption-request/' . $request->getId(), [
            'comment' => ['content' => 'sneaky', 'internal' => '1', '_token' => $token],
        ]);

        $this->em->clear();
        $internal = $this->em->getRepository(Comment::class)->findBy(['internal' => true]);
        self::assertSame([], $internal);
    }

    // --- Sending a request -------------------------------------------------

    public function testSendingARequestWithTheQuestionnaire(): void
    {
        $this->client->loginUser($this->adopter);
        $crawler = $this->client->request('GET', '/adoption-request/create/' . $this->rex->getId());

        $form = $crawler->selectButton('Envoyer ma demande')->form();
        $this->client->submit($form, [
            'adoption_request_demand[questionnaire][housing]' => 'house',
            'adoption_request_demand[questionnaire][garden]' => '1',
            'adoption_request_demand[questionnaire][children]' => 'over6',
            'adoption_request_demand[questionnaire][hoursAlone]' => '2-4',
            'adoption_request_demand[questionnaire][phone]' => '0612345678',
            'adoption_request_demand[description]' => 'Rex nous plaît beaucoup',
        ]);

        $request = $this->em->getRepository(AdoptionRequest::class)->findOneBy(['animal' => $this->rex->getId()]);
        self::assertResponseRedirects('/adoption-request/' . $request->getId());
        self::assertSame(Housing::House, $request->questionnaire->housing);
        self::assertTrue($request->questionnaire->garden);
        self::assertSame(Children::Over6, $request->questionnaire->children);
        self::assertSame(HoursAlone::From2To4, $request->questionnaire->hoursAlone);
        self::assertCount(1, $request->getStatusChanges());

        // The association sees the answers
        $this->client->loginUser($this->member);
        $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertSelectorTextContains('body', 'Maison, avec jardin');
        self::assertSelectorTextContains('body', '0612345678');
    }

    public function testQuestionnaireIsRequired(): void
    {
        $this->client->loginUser($this->adopter);
        $crawler = $this->client->request('GET', '/adoption-request/create/' . $this->rex->getId());
        $this->client->submit($crawler->selectButton('Envoyer ma demande')->form(), [
            'adoption_request_demand[description]' => 'Rex nous plaît beaucoup',
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Indique ton type de logement');
        self::assertSame(0, $this->em->getRepository(AdoptionRequest::class)->count([]));
    }

    public function testASecondOpenRequestForTheSameAnimalLeadsToTheFirstOne(): void
    {
        $existing = $this->request($this->adopter, $this->rex);
        $this->client->loginUser($this->adopter);

        $this->client->request('GET', '/adoption-request/create/' . $this->rex->getId());

        self::assertResponseRedirects('/adoption-request/' . $existing->getId());
    }

    public function testAnimalPageLinksToMyOpenRequestInsteadOfOfferingANewOne(): void
    {
        $this->client->loginUser($this->adopter);
        $this->client->request('GET', '/animal/display/' . $this->rex->getId());
        self::assertSelectorExists('a[href="/adoption-request/create/' . $this->rex->getId() . '?kind=adoption"]');

        $request = $this->request($this->adopter, $this->rex, [Step::Reviewing]);
        $this->client->request('GET', '/animal/display/' . $this->rex->getId());
        self::assertSelectorNotExists('a[href="/adoption-request/create/' . $this->rex->getId() . '?kind=adoption"]');
        self::assertSelectorExists('a[href="/adoption-request/' . $request->getId() . '"]');
        self::assertSelectorTextContains('body', 'En étude');

        // Another visitor still gets the button
        $this->client->loginUser($this->otherAdopter);
        $this->client->request('GET', '/animal/display/' . $this->rex->getId());
        self::assertSelectorExists('a[href="/adoption-request/create/' . $this->rex->getId() . '?kind=adoption"]');
    }

    public function testMembersCannotRequestTheirOwnAnimals(): void
    {
        $this->client->loginUser($this->colleague);
        $this->client->request('GET', '/adoption-request/create/' . $this->rex->getId());

        self::assertResponseRedirects('/animal/display/' . $this->rex->getId());
    }

    public function testNoRequestForAnAdoptedAnimal(): void
    {
        $this->rex->setStatus(Animal::STATUS_ADOPTED);
        $this->em->flush();
        $this->client->loginUser($this->adopter);

        $this->client->request('GET', '/adoption-request/create/' . $this->rex->getId());

        self::assertResponseRedirects('/animal/display/' . $this->rex->getId());
    }

    // --- Work view ---------------------------------------------------------

    public function testReceivedPageShowsTheOrganisationsRequestsWithCounts(): void
    {
        $this->request($this->adopter, $this->rex);
        $this->request($this->otherAdopter, $this->medor, [Step::Reviewing]);
        $this->request($this->stranger, $this->medor, [Step::Refused]);
        $ownDog = $this->createDog('Solo', $this->adopter); // not the shelter's
        $this->request($this->otherAdopter, $ownDog);
        $this->em->flush();

        $this->client->loginUser($this->member);

        // Default tab: requests to handle (open ones), both animals of the shelter
        self::assertSame(['Medor', 'Rex'], $this->animalsOnReceived(''));
        self::assertSelectorTextContains('.aaf-page-head__sub', '2 demandes à traiter');

        self::assertSame(['Medor'], $this->animalsOnReceived('?step=refused'));
        self::assertSame(['Medor', 'Medor', 'Rex'], $this->animalsOnReceived('?step=all'));
        self::assertSame(['Rex'], $this->animalsOnReceived('?animal=' . $this->rex->getId()));
    }

    public function testAnIndividualOnlyReceivesRequestsForTheirOwnAnimals(): void
    {
        $ownDog = $this->createDog('Solo', $this->adopter);
        $this->em->flush();
        $this->request($this->otherAdopter, $ownDog);
        $this->request($this->otherAdopter, $this->rex);

        $this->client->loginUser($this->adopter);
        self::assertSame(['Solo'], $this->animalsOnReceived(''));

        $this->client->loginUser($this->stranger);
        self::assertSame([], $this->animalsOnReceived(''));
    }

    public function testMyRequestsListsOnlyWhatISent(): void
    {
        $this->request($this->adopter, $this->rex);
        $this->request($this->otherAdopter, $this->medor);

        $this->client->loginUser($this->adopter);
        $crawler = $this->client->request('GET', '/adoption-request/list');

        self::assertResponseIsSuccessful();
        $rows = $crawler->filter('.aaf-table tbody tr');
        self::assertCount(1, $rows);
        self::assertStringContainsString('Rex', $rows->text());
    }

    public function testOrganisationDashboardCountsOpenSteps(): void
    {
        $this->request($this->adopter, $this->rex);
        $this->request($this->otherAdopter, $this->medor, [Step::Reviewing]);

        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/organisation/dashboard');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Demandes à traiter (2)');
        $newTile = $crawler->filter('a.aaf-stat[href="/adoption-request/received?step=new"]');
        self::assertSame('1', trim($newTile->filter('.aaf-stat__num')->text()));
    }

    // --- Helpers -----------------------------------------------------------

    /** @param Step[] $then steps after "new", recorded as done by the animal's manager (or the adopter for a cancel) */
    public function testRequestsForAnAnimalNobodyFollowsReachThePlatformTeam(): void
    {
        // #135: the association has no member left to follow Rex.
        $this->member->setOrganisation(null);
        $this->colleague->setOrganisation(null);
        $root = $this->createUser('root')->setRoles(['ROLE_SUPER_ADMIN']);
        $this->em->flush();

        $workflow = static::getContainer()->get(AdoptionWorkflow::class);
        $request = (new AdoptionRequest())->setAdopter($this->otherAdopter);
        $request->setDescription('Bonjour');
        $workflow->submit($request, $this->em->find(User::class, $this->otherAdopter->getId()), $this->em->find(Animal::class, $this->rex->getId()));

        $titles = array_map(fn (Notification $n) => $n->title, $this->em->getRepository(Notification::class)->findBy(['recipient' => $root->getId()]));
        self::assertContains('Nouvelle demande d\'adoption pour Rex', $titles);
    }

    private function request(User $adopter, Animal $animal, array $then = []): AdoptionRequest
    {
        $request = (new AdoptionRequest())->setAdopter($adopter);
        $request->setDescription('Bonjour');
        $animal->addAdoptionRequest($request);
        $request->moveTo(Step::New, $adopter);
        $manager = $animal->getManager();
        self::assertInstanceOf(User::class, $manager);
        foreach ($then as $step) {
            $request->moveTo($step, $step === Step::Cancelled ? $adopter : $manager);
        }
        $this->em->persist($request);
        $this->em->flush();

        return $request;
    }

    private function moveThroughUi(AdoptionRequest $request, Step $to, ?string $note = null): void
    {
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        $form = $crawler->filter('form[action="/adoption-request/' . $request->getId() . '/move"]')->form();
        $field = $form['adoption_request_move[to]'];
        self::assertInstanceOf(ChoiceFormField::class, $field);
        $field->select($to->value);
        if ($note !== null) {
            $form['adoption_request_move[note]'] = $note;
        }
        $this->client->submit($form);
    }

    private function moveToken(\Symfony\Component\DomCrawler\Crawler $crawler): string
    {
        return (string) $crawler->filter('input[name="adoption_request_move[_token]"]')->attr('value');
    }

    private function postMessage(AdoptionRequest $request, string $content, bool $internal = false): void
    {
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        $form = $crawler->selectButton('Envoyer')->form();
        $form['comment[content]'] = $content;
        if ($internal) {
            $checkbox = $form['comment[internal]'];
            self::assertInstanceOf(ChoiceFormField::class, $checkbox);
            $checkbox->tick();
        }
        $this->client->submit($form);
        self::assertResponseRedirects('/adoption-request/' . $request->getId());
    }

    /** @return string[] sorted animal names in the received table */
    private function animalsOnReceived(string $query): array
    {
        $crawler = $this->client->request('GET', '/adoption-request/received' . $query);
        self::assertResponseIsSuccessful();
        $names = $crawler->filter('.aaf-table tbody tr td:nth-child(2)')->each(fn ($td) => trim(explode('(', $td->text())[0]));
        sort($names);

        return $names;
    }

    private function reload(AdoptionRequest $request): AdoptionRequest
    {
        $this->em->clear();

        return $this->em->find(AdoptionRequest::class, $request->getId());
    }
}
