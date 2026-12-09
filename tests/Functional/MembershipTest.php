<?php

namespace App\Tests\Functional;

use App\Entity\Membership\MembershipRequest;
use App\Entity\Membership\MembershipRequestStatus;
use App\Entity\Organisation;
use App\Entity\User;

/**
 * Joining an organisation needs a member's approval (#31): nobody gets access to
 * its animals and adopters' data by clicking a button.
 */
final class MembershipTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private Organisation $otherShelter;
    private User $member;
    private User $candidate;
    private User $outsider;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge des Collines');
        $this->otherShelter = $this->createOrganisation('Refuge du Lac');
        $this->member = $this->createUser('member', $this->shelter);
        $this->createUser('lake', $this->otherShelter);
        $this->candidate = $this->createUser('candidate');
        $this->outsider = $this->createUser('outsider');
        $this->em->flush();
    }

    public function testTheOldInstantJoinLinkIsGone(): void
    {
        $this->client->loginUser($this->candidate);
        $this->client->request('GET', '/organisation/join/' . $this->shelter->getId());
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/organisation/' . $this->shelter->getId() . '/join');
        self::assertResponseStatusCodeSame(405);
        self::assertNull($this->reloadUser($this->candidate)->getOrganisation());
    }

    public function testAskingToJoinDoesNotMakeYouAMember(): void
    {
        $this->client->loginUser($this->candidate);
        $this->askToJoin($this->shelter, 'Bénévole depuis 2 ans');

        self::assertResponseRedirects('/organisation/' . $this->shelter->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Ta demande a été envoyée');
        self::assertSelectorTextContains('body', 'Demande envoyée le');

        self::assertNull($this->reloadUser($this->candidate)->getOrganisation());
        $request = $this->pendingRequest();
        self::assertSame('Bénévole depuis 2 ans', $request->message);

        // Still no access to the organisation's pages
        $this->client->request('GET', '/organisation/team');
        self::assertResponseRedirects('/organisation/search');
    }

    public function testAskingTwiceKeepsOneRequest(): void
    {
        $this->client->loginUser($this->candidate);
        $this->askToJoin($this->shelter);
        $this->askToJoin($this->shelter);

        self::assertSame(1, $this->em->getRepository(MembershipRequest::class)->count([]));
    }

    public function testJoiningNeedsAValidCsrfToken(): void
    {
        $this->client->loginUser($this->candidate);
        $this->client->request('POST', '/organisation/' . $this->shelter->getId() . '/join', ['_token' => 'nope']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $this->em->getRepository(MembershipRequest::class)->count([]));
    }

    public function testAMemberAcceptsAndTheCandidateJoins(): void
    {
        $this->client->loginUser($this->candidate);
        $this->askToJoin($this->shelter, 'Bonjour !');
        $this->askToJoin($this->otherShelter); // dropped once the first one is accepted

        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/organisation/team');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#pending-title', '(1)');
        self::assertStringContainsString('Bonjour !', $crawler->filter('main')->text());

        $this->client->submit($crawler->filter('form[action$="/accept"]')->form());
        self::assertResponseRedirects('/organisation/team');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'fait maintenant partie de l\'équipe');

        self::assertSame($this->shelter->getId(), $this->reloadUser($this->candidate)->getOrganisation()?->getId());
        $statuses = array_map(fn (MembershipRequest $r) => [$r->organisation->getName(), $r->status], $this->em->getRepository(MembershipRequest::class)->findBy([], ['id' => 'ASC']));
        self::assertEquals([['Refuge des Collines', MembershipRequestStatus::Accepted], ['Refuge du Lac', MembershipRequestStatus::Cancelled]], $statuses);
        self::assertSame($this->member->getId(), $this->pendingOrAny()->decidedBy?->getId());
    }

    public function testAMemberRefuses(): void
    {
        $this->client->loginUser($this->candidate);
        $this->askToJoin($this->shelter);

        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/organisation/team');
        $this->client->submit($crawler->filter('form[action$="/refuse"]')->form());

        self::assertNull($this->reloadUser($this->candidate)->getOrganisation());
        self::assertSame(MembershipRequestStatus::Refused, $this->pendingOrAny()->status);
    }

    public function testOnlyMembersOfThatOrganisationCanDecide(): void
    {
        $this->client->loginUser($this->candidate);
        $this->askToJoin($this->shelter);
        $request = $this->pendingRequest();

        foreach ([$this->outsider, $this->candidate] as $user) {
            $this->client->loginUser($user);
            $this->client->request('POST', sprintf('/organisation/join-request/%d/accept', $request->getId()), ['_token' => $this->token()]);
            self::assertResponseStatusCodeSame(403);
        }
        // A member of another organisation
        $lake = $this->em->getRepository(User::class)->findOneBy(['name' => 'lake']);
        $this->client->loginUser($lake);
        $this->client->request('POST', sprintf('/organisation/join-request/%d/accept', $request->getId()), ['_token' => $this->token()]);
        self::assertResponseStatusCodeSame(403);

        self::assertNull($this->reloadUser($this->candidate)->getOrganisation());
    }

    public function testTheCandidateCanCancel(): void
    {
        $this->client->loginUser($this->candidate);
        $this->askToJoin($this->shelter);
        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId());
        $this->client->submit($crawler->selectButton('Annuler ma demande')->form());

        self::assertSame(MembershipRequestStatus::Cancelled, $this->pendingOrAny()->status);
    }

    public function testMembersCannotAskToJoinAgain(): void
    {
        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/organisation/' . $this->otherShelter->getId());
        self::assertCount(0, $crawler->selectButton('Envoyer ma demande d\'adhésion'));

        $this->client->request('POST', '/organisation/' . $this->otherShelter->getId() . '/join', ['_token' => $this->token()]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-warning', 'Tu fais déjà partie d\'une association');
        self::assertSame(0, $this->em->getRepository(MembershipRequest::class)->count([]));
    }

    public function testLeavingKeepsTheAnimalsWithTheOrganisation(): void
    {
        $colleague = $this->createUser('colleague', $this->shelter);
        $dog = $this->createDog('Rex', $this->member, $this->shelter);
        $this->em->flush();

        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/organisation/team');
        $this->client->submit($crawler->selectButton('Quitter Refuge des Collines')->form());
        self::assertResponseRedirects('/user/dashboard');

        $this->em->clear();
        self::assertNull($this->reloadUser($this->member)->getOrganisation());
        $dog = $this->em->find($dog::class, $dog->getId());
        self::assertSame($this->shelter->getId(), $dog->getOrganisation()?->getId());

        // The colleague, now alone, cannot leave
        $this->client->loginUser($colleague);
        $crawler = $this->client->request('GET', '/organisation/team');
        $this->client->submit($crawler->selectButton('Quitter Refuge des Collines')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-warning', 'dernier membre');
    }

    public function testDashboardShowsPendingRequests(): void
    {
        $this->client->loginUser($this->candidate);
        $this->askToJoin($this->shelter);

        $this->client->loginUser($this->member);
        $this->client->request('GET', '/organisation/dashboard');
        self::assertSelectorTextContains('a[href="/organisation/team"]', '1 demande');
    }

    public function testAnonymousVisitorsAreSentToLogin(): void
    {
        $this->client->request('GET', '/organisation/team');
        self::assertResponseRedirects('/login');
    }

    private function askToJoin(Organisation $organisation, string $message = ''): void
    {
        $crawler = $this->client->request('GET', '/organisation/' . $organisation->getId());
        $button = $crawler->selectButton('Envoyer ma demande d\'adhésion');
        if ($button->count() === 0) {
            // Already pending: post directly, as a second tab would.
            $this->client->request('POST', '/organisation/' . $organisation->getId() . '/join', ['_token' => $this->token(), 'message' => $message]);

            return;
        }
        $this->client->submit($button->form(), ['message' => $message]);
    }

    private function token(): string
    {
        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId());
        $input = $crawler->filter('input[name="_token"]');
        if ($input->count() > 0) {
            return (string) $input->attr('value');
        }
        // Pages without a membership form: take the token from the team page.
        $crawler = $this->client->request('GET', '/organisation/team');

        return (string) $crawler->filter('input[name="_token"]')->attr('value');
    }

    private function pendingRequest(): MembershipRequest
    {
        $request = $this->em->getRepository(MembershipRequest::class)->findOneBy(['status' => MembershipRequestStatus::Pending]);
        self::assertNotNull($request);

        return $request;
    }

    private function pendingOrAny(): MembershipRequest
    {
        $this->em->clear();
        $request = $this->em->getRepository(MembershipRequest::class)->findOneBy([], ['id' => 'ASC']);
        self::assertNotNull($request);

        return $request;
    }

    private function reloadUser(User $user): User
    {
        $this->em->clear();
        $reloaded = $this->em->find(User::class, $user->getId());
        self::assertNotNull($reloaded);

        return $reloaded;
    }
}
