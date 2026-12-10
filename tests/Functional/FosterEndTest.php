<?php

namespace App\Tests\Functional;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus as Step;
use App\Entity\AdoptionRequest\Questionnaire\FosterDuration;
use App\Entity\AdoptionRequest\RequestKind;
use App\Entity\Animal\Dog;
use App\Entity\Notification\Notification;
use App\Entity\Organisation;
use App\Entity\User;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * #121: a foster's dates, and reopening a foster ended by mistake.
 */
final class FosterEndTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $member;
    private User $fosterer;
    private Dog $dog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge');
        $this->member = $this->createUser('member', $this->shelter);
        $this->fosterer = $this->createUser('fosterer');
        $this->dog = $this->createDog('Rex', $this->member, $this->shelter);
        $this->dog->setForFoster(true);
        $this->em->flush();
    }

    public function testThePlannedEndFollowsTheOfferedDuration(): void
    {
        $start = new \DateTimeImmutable('2026-01-10');
        self::assertEquals(new \DateTimeImmutable('2026-02-07'), AdoptionRequest::plannedEnd($start, FosterDuration::Weeks));
        self::assertEquals(new \DateTimeImmutable('2026-04-10'), AdoptionRequest::plannedEnd($start, FosterDuration::Months));
        self::assertNull(AdoptionRequest::plannedEnd($start, FosterDuration::UntilAdoption));
        self::assertNull(AdoptionRequest::plannedEnd($start, null));
    }

    public function testDatesAreRecordedAndTheFosterCanBeReopened(): void
    {
        $request = $this->fosterRequest(FosterDuration::Months);
        $this->client->loginUser($this->member);

        $this->move($request, Step::Reviewing);
        $this->move($request, Step::Fostering);
        $request = $this->reload($request);
        $today = new \DateTimeImmutable('today');
        self::assertEquals($today, $request->fosterStartedAt);
        self::assertEquals($today->modify('+3 months'), $request->fosterPlannedEndAt);
        self::assertNull($request->fosterEndedAt);
        self::assertSame(0, $request->fosterDays());

        // The association moves the planned end.
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertSelectorTextContains('#foster-dates-title', 'Accueil');
        $form = $crawler->filter('form[action$="/foster-end"]')->form(['plannedEnd' => $today->modify('+6 weeks')->format('Y-m-d')]);
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Fin prévue de l\'accueil');
        self::assertEquals($today->modify('+6 weeks'), $this->reload($request)->fosterPlannedEndAt);

        // A date before the start is refused.
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        $this->client->submit($crawler->filter('form[action$="/foster-end"]')->form(['plannedEnd' => $today->modify('-1 day')->format('Y-m-d')]));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'postérieure au début');

        // Ended: the end is recorded; ended by mistake, it is reopened with its start kept.
        $this->move($request, Step::FosterEnded);
        self::assertEquals($today, $this->reload($request)->fosterEndedAt);
        $this->move($request, Step::Fostering);
        $request = $this->reload($request);
        self::assertSame(Step::Fostering, $request->status);
        self::assertNull($request->fosterEndedAt);
        self::assertEquals($today, $request->fosterStartedAt);

        $titles = array_map(fn (Notification $n) => $n->title, $this->em->getRepository(Notification::class)->findBy(['recipient' => $this->fosterer->getId()]));
        self::assertContains('L\'accueil de Rex reprend', $titles);
    }

    public function testOnlyTheAssociationReopensAndNotOverAnotherFoster(): void
    {
        $ended = $this->fosterRequest(FosterDuration::Weeks, [Step::Reviewing, Step::Fostering, Step::FosterEnded]);
        $this->client->loginUser($this->fosterer);
        $crawler = $this->client->request('GET', '/adoption-request/' . $ended->getId());
        self::assertCount(0, $crawler->filter('form[action$="/move"]'), 'the foster family cannot reopen');
        $this->client->request('POST', '/adoption-request/' . $ended->getId() . '/foster-end', ['plannedEnd' => '2030-01-01']);
        self::assertResponseStatusCodeSame(403);

        // Another foster has started since: no reopening.
        $this->em->clear();
        $dog = $this->em->find(Dog::class, $this->dog->getId());
        $member = $this->em->find(User::class, $this->member->getId());
        self::assertInstanceOf(Dog::class, $dog);
        self::assertInstanceOf(User::class, $member);
        $other = $this->createUser('other');
        $current = (new AdoptionRequest())->setKind(RequestKind::Foster)->setAdopter($other);
        $current->setDescription('Bonjour');
        $dog->addAdoptionRequest($current);
        $current->moveTo(Step::New, $other);
        $current->moveTo(Step::Fostering, $member);
        $this->em->persist($current);
        $this->em->flush();

        $this->client->loginUser($member);
        $crawler = $this->client->request('GET', '/adoption-request/' . $ended->getId());
        self::assertCount(0, $crawler->filter('[name="adoption_request_move[to]"] option[value="fostering"]'));
    }

    /** @param list<Step> $then */
    private function fosterRequest(FosterDuration $duration, array $then = []): AdoptionRequest
    {
        $request = (new AdoptionRequest())->setKind(RequestKind::Foster)->setAdopter($this->fosterer);
        $request->setDescription('Bonjour');
        $request->questionnaire->fosterDuration = $duration;
        $this->dog->addAdoptionRequest($request);
        $request->moveTo(Step::New, $this->fosterer);
        foreach ($then as $step) {
            $request->moveTo($step, $this->member);
        }
        $this->em->persist($request);
        $this->em->flush();

        return $request;
    }

    private function move(AdoptionRequest $request, Step $to): void
    {
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        $form = $crawler->filter('form[action="/adoption-request/' . $request->getId() . '/move"]')->form();
        $field = $form['adoption_request_move[to]'];
        self::assertInstanceOf(ChoiceFormField::class, $field);
        $field->select($to->value);
        $this->client->submit($form);
        self::assertResponseRedirects('/adoption-request/' . $request->getId());
    }

    private function reload(AdoptionRequest $request): AdoptionRequest
    {
        $this->em->clear();
        $fresh = $this->em->find(AdoptionRequest::class, $request->getId());
        self::assertInstanceOf(AdoptionRequest::class, $fresh);

        return $fresh;
    }
}
