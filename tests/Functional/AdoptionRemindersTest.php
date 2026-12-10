<?php

namespace App\Tests\Functional;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus as Step;
use App\Entity\AdoptionRequest\Comment;
use App\Entity\Animal\Dog;
use App\Entity\Notification\Notification;
use App\Entity\Organisation;
use App\Entity\User;
use App\Service\AdoptionWorkflow;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * #134: requests left without an answer are flagged and reminded, and meetings get a date and a reminder.
 */
final class AdoptionRemindersTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $member;
    private User $adopter;
    private Dog $rex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge');
        $this->member = $this->createUser('member', $this->shelter);
        $this->adopter = $this->createUser('adopter');
        $this->rex = $this->createDog('Rex', $this->member, $this->shelter);
        $this->em->flush();
    }

    public function testOnlyTheAssociationsAnswersCountAsAnAnswer(): void
    {
        $request = $this->request();
        self::assertNotNull($request->lastAnswerAt, 'sending the request starts the clock');
        $this->age($request, 10);
        self::assertSame(10, $this->reload($request)->dormantDays());

        // The adopter writing again does not answer the request.
        $request = $this->reload($request);
        $this->em->persist($comment = (new Comment())->setAuthor($this->em->find(User::class, $this->adopter->getId()))->setContent('Des nouvelles ?'));
        $request->addComment($comment);
        $this->em->flush();
        self::assertSame(10, $this->reload($request)->dormantDays());

        // An internal note neither.
        $request = $this->reload($request);
        $note = (new Comment())->setAuthor($this->em->find(User::class, $this->member->getId()))->setContent('À rappeler');
        $note->internal = true;
        $this->em->persist($note);
        $request->addComment($note);
        $this->em->flush();
        self::assertSame(10, $this->reload($request)->dormantDays());

        // A message from the association does.
        $request = $this->reload($request);
        $this->em->persist($comment = (new Comment())->setAuthor($this->em->find(User::class, $this->member->getId()))->setContent('On vous appelle demain.'));
        $request->addComment($comment);
        $this->em->flush();
        self::assertNull($this->reload($request)->dormantDays());
    }

    public function testDormantRequestsAreFlaggedForTheAssociationOnly(): void
    {
        $request = $this->request();
        $this->age($request, 9);

        $this->client->loginUser($this->member);
        $this->client->request('GET', '/adoption-request/received');
        self::assertSelectorTextContains('.aaf-dormant', 'Sans réponse depuis 9 j');
        $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertSelectorTextContains('.aaf-dormant', 'Sans réponse depuis 9 j');

        $this->client->loginUser($this->adopter);
        $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertSelectorNotExists('.aaf-dormant');
    }

    public function testTheCommandRemindsDormantRequestsOnceAWeek(): void
    {
        $dormant = $this->request();
        $this->age($dormant, 8);
        $freshAdopter = $this->createUser('fresh');
        $meetingAdopter = $this->createUser('meeting');
        $this->em->flush();
        $fresh = $this->request($freshAdopter);
        $meeting = $this->request($meetingAdopter, [Step::Reviewing, Step::Meeting]);
        $this->age($meeting, 30);

        self::assertStringContainsString('1 relance(s)', $this->remind());
        self::assertContains('La demande de Adopter adopter pour Rex attend une réponse depuis 8 jours', $this->titlesFor($this->member));
        self::assertSame(1, $this->countFor($this->member));

        // Not again the next day…
        $this->remind();
        self::assertSame(1, $this->countFor($this->member));
        // …but again a week later.
        $this->em->getConnection()->executeStatement('UPDATE adoptionrequest SET remindedAt = remindedAt - INTERVAL \'8 days\'');
        $this->remind();
        self::assertSame(2, $this->countFor($this->member));
        self::assertNull($this->reload($fresh)->remindedAt);
    }

    public function testTheAssociationPlansAMeetingAndBothSidesAreReminded(): void
    {
        $request = $this->request(null, [Step::Reviewing, Step::Meeting]);
        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertSelectorTextContains('#meeting-title', 'Rencontre');
        $tomorrow = new \DateTimeImmutable('+20 hours');
        $this->client->submit($crawler->selectButton('Fixer la date')->form(['at' => $tomorrow->format('Y-m-d\TH:i')]));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'la famille est prévenue');
        self::assertSame($tomorrow->format('Y-m-d H:i'), $this->reload($request)->meetingAt?->format('Y-m-d H:i'));
        self::assertContains('Rencontre avec Rex le ' . $tomorrow->format('d/m/Y à H\hi'), $this->titlesFor($this->adopter));

        $this->client->loginUser($this->adopter);
        $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertSelectorTextContains('section[aria-labelledby="meeting-title"]', 'Un rappel te sera envoyé la veille');
        self::assertSelectorNotExists('#meeting-at');

        self::assertStringContainsString('1 rappel(s)', $this->remind());
        self::assertContains('Rappel : rencontre avec Rex le ' . $tomorrow->format('d/m/Y à H\hi'), $this->titlesFor($this->adopter));
        self::assertContains('Rappel : rencontre avec Adopter adopter pour Rex le ' . $tomorrow->format('d/m/Y à H\hi'), $this->titlesFor($this->member));
        self::assertStringContainsString('0 rappel(s)', $this->remind(), 'once');
    }

    public function testMeetingDatesAreCheckedAndDroppedWhenTheStepChanges(): void
    {
        $request = $this->request(null, [Step::Reviewing, Step::Meeting]);
        $workflow = static::getContainer()->get(AdoptionWorkflow::class);
        $request = $this->reload($request);
        $member = $this->em->find(User::class, $this->member->getId());
        $adopter = $this->em->find(User::class, $this->adopter->getId());

        foreach ([[$request, new \DateTimeImmutable('-1 hour'), $member, 'date à venir'], [$request, new \DateTimeImmutable('+2 days'), $adopter, 'Seule l\'association']] as [$r, $at, $user, $message]) {
            try {
                $workflow->planMeeting($r, $at, $user);
                self::fail('must be refused');
            } catch (\DomainException $e) {
                self::assertStringContainsString($message, $e->getMessage());
            }
        }

        $workflow->planMeeting($request, new \DateTimeImmutable('+2 days'), $member);
        $workflow->move($request, Step::Accepted, $member);
        self::assertNull($this->reload($request)->meetingAt, 'no meeting left once the step is over');

        // The form is only offered at the meeting step.
        $this->client->loginUser($this->member);
        $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertSelectorNotExists('#meeting-title');
    }

    /** @param list<Step> $then */
    private function request(?User $adopter = null, array $then = []): AdoptionRequest
    {
        $adopter = $this->em->find(User::class, ($adopter ?? $this->adopter)->getId());
        $member = $this->em->find(User::class, $this->member->getId());
        $request = (new AdoptionRequest())->setAdopter($adopter);
        $request->setDescription('Bonjour');
        $this->em->find(Dog::class, $this->rex->getId())->addAdoptionRequest($request);
        $request->moveTo(Step::New, $adopter);
        foreach ($then as $step) {
            $request->moveTo($step, $member);
        }
        $this->em->persist($request);
        $this->em->flush();

        return $request;
    }

    private function age(AdoptionRequest $request, int $days): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE adoptionrequest SET lastAnswerAt = lastAnswerAt - (:days || \' days\')::interval WHERE id = :id',
            ['days' => $days, 'id' => $request->getId()],
        );
        $this->em->clear();
    }

    private function reload(AdoptionRequest $request): AdoptionRequest
    {
        $this->em->clear();
        $reloaded = $this->em->find(AdoptionRequest::class, $request->getId());
        self::assertInstanceOf(AdoptionRequest::class, $reloaded);

        return $reloaded;
    }

    private function remind(): string
    {
        $tester = new CommandTester((new Application(self::$kernel ?? static::bootKernel()))->find('app:adoption-requests:remind'));
        $tester->execute([]);
        $tester->assertCommandIsSuccessful();
        $this->em->clear();

        return $tester->getDisplay();
    }

    /** @return list<string> */
    private function titlesFor(User $user): array
    {
        return array_map(fn (Notification $n) => $n->title, $this->em->getRepository(Notification::class)->findBy(['recipient' => $user->getId()]));
    }

    /** @phpstan-impure */
    private function countFor(User $user): int
    {
        return count(array_filter($this->titlesFor($user), fn ($title) => str_contains($title, 'attend une réponse')));
    }
}
