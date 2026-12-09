<?php

namespace App\Tests\Functional;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus as Step;
use App\Entity\Animal\Dog;
use App\Entity\Notification\Notification;
use App\Entity\Organisation;
use App\Entity\User;
use App\Service\AdoptionWorkflow;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\Mime\Email;

/**
 * #15: notifications under the bell and by email, for the adoption requests.
 */
final class NotificationTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $member;
    private User $colleague;
    private User $adopter;
    private Dog $rex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge');
        $this->member = $this->createUser('member', $this->shelter);
        $this->colleague = $this->createUser('colleague', $this->shelter);
        $this->adopter = $this->createUser('adopter');
        $this->rex = $this->createDog('Rex', $this->member, $this->shelter);
        $this->em->flush();
    }

    public function testANewRequestNotifiesEveryMemberButNotTheAdopter(): void
    {
        $this->submit($this->adopter);

        self::assertSame(['Nouvelle demande d\'adoption pour Rex'], $this->titlesFor($this->member));
        self::assertSame(['Nouvelle demande d\'adoption pour Rex'], $this->titlesFor($this->colleague));
        self::assertSame([], $this->titlesFor($this->adopter));

        self::assertEmailCount(2);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('Nouvelle demande d\'adoption pour Rex', $email->getSubject());
        self::assertStringContainsString('Adopter adopter souhaite adopter Rex.', (string) $email->getHtmlBody());
        self::assertMatchesRegularExpression('#href="http://localhost/adoption-request/\d+"#', (string) $email->getHtmlBody());
    }

    public function testAMemberWhoLeftIsNoLongerNotified(): void
    {
        $this->shelter->removeUser($this->member); // published Rex, then left the association (#11)
        $this->em->flush();

        $this->submit($this->adopter);

        self::assertSame([], $this->titlesFor($this->member));
        self::assertSame(['Nouvelle demande d\'adoption pour Rex'], $this->titlesFor($this->colleague));
        self::assertEmailCount(1);
    }

    public function testEachStepIsToldToTheAdopterButNotToTheMemberWhoMadeIt(): void
    {
        $request = $this->submit($this->adopter);
        $this->clearNotifications();

        $this->client->loginUser($this->member);
        $this->move($request, Step::Reviewing);
        $this->move($request, Step::Accepted, 'On vous appelle demain.');

        self::assertSame([
            'Bonne nouvelle : ta demande pour Rex est acceptée !',
            'Ta demande pour Rex est en cours d\'étude',
        ], $this->titlesFor($this->adopter));
        self::assertSame('On vous appelle demain.', $this->latestFor($this->adopter)->body);
        self::assertSame([], $this->titlesFor($this->member));
        self::assertSame([], $this->titlesFor($this->colleague), 'members are not told about their colleagues\' moves');
    }

    public function testCancellingNotifiesTheMembers(): void
    {
        $request = $this->submit($this->adopter);
        $this->clearNotifications();

        $this->client->loginUser($this->adopter);
        $this->move($request, Step::Cancelled);

        self::assertSame(['Adopter adopter a annulé sa demande pour Rex'], $this->titlesFor($this->member));
        self::assertSame([], $this->titlesFor($this->adopter));
    }

    public function testOtherAdoptersAreToldWhenTheAnimalIsAdopted(): void
    {
        $chosen = $this->submit($this->adopter);
        $other = $this->createUser('other');
        $this->em->flush();
        $this->submit($other);
        $this->clearNotifications();

        $workflow = static::getContainer()->get(AdoptionWorkflow::class);
        foreach ([Step::Reviewing, Step::Meeting, Step::Accepted, Step::Adopted] as $step) {
            $workflow->move($chosen, $step, $this->member);
        }

        // Waitlisted when the family was accepted (#46), then told of the adoption (newest first).
        self::assertSame(['Rex a été adopté', 'Ta demande pour Rex est en liste d\'attente'], $this->titlesFor($other));
        self::assertSame(AdoptionWorkflow::CLOSED_BECAUSE_ADOPTED, $this->latestFor($other)->body);
        self::assertContains('Félicitations, Rex fait maintenant partie de ta famille !', $this->titlesFor($this->adopter));
    }

    public function testMessagesReachTheOtherSideButInternalNotesDoNot(): void
    {
        $request = $this->submit($this->adopter);
        $this->clearNotifications();

        $this->client->loginUser($this->adopter);
        $this->postMessage($request, 'Est-il propre ?');
        self::assertSame(['Nouveau message de Adopter adopter à propos de Rex'], $this->titlesFor($this->member));
        self::assertSame('Est-il propre ?', $this->latestFor($this->member)->body);

        $this->client->loginUser($this->member);
        $this->postMessage($request, 'Note : rappeler le vétérinaire', internal: true);
        $this->postMessage($request, 'Oui, tout à fait.');

        self::assertSame(['Nouveau message de l\'association à propos de Rex'], $this->titlesFor($this->adopter));
        self::assertCount(1, $this->titlesFor($this->colleague), 'the internal note notified nobody');
    }

    public function testNoEmailWhenTheUserTurnedThemOff(): void
    {
        $this->member->emailNotifications = false;
        $this->em->flush();

        $this->submit($this->adopter);

        self::assertEmailCount(1); // the colleague only
        self::assertCount(1, $this->titlesFor($this->member), 'still under the bell');
    }

    public function testTheBellShowsTheUnreadCountAndOpeningMarksRead(): void
    {
        $request = $this->submit($this->adopter);
        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', '/');
        self::assertSame('Notifications, 1 non lue', $crawler->filter('a[href="/notifications"]')->attr('aria-label'));

        $this->client->request('GET', '/notifications');
        $this->client->clickLink('Non lue : Nouvelle demande d\'adoption pour Rex');
        self::assertResponseRedirects('/adoption-request/' . $request->getId());
        $this->client->followRedirect();
        self::assertSame('Notifications', $this->client->getCrawler()->filter('a[href="/notifications"]')->attr('aria-label'));
    }

    public function testMarkAllRead(): void
    {
        $this->submit($this->adopter);
        $this->submit($this->createUser('second'));
        $this->client->loginUser($this->member);

        $this->client->request('GET', '/notifications');
        self::assertSelectorTextContains('h1 + p', '2 non lues');
        $this->client->submitForm('Tout marquer comme lu');
        $this->client->followRedirect();

        self::assertSelectorTextContains('h1 + p', 'Tout est lu.');
    }

    public function testSomeoneElsesNotificationIsNotFound(): void
    {
        $this->submit($this->adopter);
        $notification = $this->latestFor($this->member);

        $this->client->loginUser($this->colleague);
        $this->client->request('GET', '/notifications/' . $notification->id);

        self::assertResponseStatusCodeSame(404);
        self::assertFalse($this->latestFor($this->member)->isRead());
    }

    public function testTheEmailPreferenceIsInTheProfile(): void
    {
        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/user/update');
        $form = $crawler->selectButton('Modifier')->form();
        $box = $form['registration_form[emailNotifications]'];
        self::assertInstanceOf(ChoiceFormField::class, $box);
        self::assertTrue($box->hasValue(), 'on by default');
        $box->untick();
        $this->client->submit($form);

        $this->em->clear();
        self::assertFalse($this->em->find(User::class, $this->member->getId())->emailNotifications);
    }

    public function testAnonymousVisitorsAreSentToLogin(): void
    {
        $this->client->request('GET', '/notifications');

        self::assertResponseRedirects('/login');
    }

    // --- helpers ---------------------------------------------------------

    private function submit(User $adopter): AdoptionRequest
    {
        $request = new AdoptionRequest();
        $request->setDescription('Bonjour');
        $this->em->flush();
        static::getContainer()->get(AdoptionWorkflow::class)->submit($request, $adopter, $this->rex);

        return $request;
    }

    private function move(AdoptionRequest $request, Step $to, ?string $note = null): void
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
        self::assertResponseRedirects();
    }

    private function postMessage(AdoptionRequest $request, string $content, bool $internal = false): void
    {
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        $form = $crawler->selectButton('Envoyer')->form();
        $form['comment[content]'] = $content;
        if ($internal) {
            $box = $form['comment[internal]'];
            self::assertInstanceOf(ChoiceFormField::class, $box);
            $box->tick();
        }
        $this->client->submit($form);
        self::assertResponseRedirects();
    }

    /** @return string[] newest first */
    private function titlesFor(User $user): array
    {
        return array_map(
            fn (Notification $n) => $n->title,
            $this->em->getRepository(Notification::class)->findBy(['recipient' => $user], ['id' => 'DESC']),
        );
    }

    private function latestFor(User $user): Notification
    {
        $this->em->clear();
        $notification = $this->em->getRepository(Notification::class)->findOneBy(['recipient' => $user->getId()], ['id' => 'DESC']);
        self::assertInstanceOf(Notification::class, $notification);

        return $notification;
    }

    private function clearNotifications(): void
    {
        $this->em->createQuery('DELETE FROM ' . Notification::class . ' n')->execute();
    }
}
