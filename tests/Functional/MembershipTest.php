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

        // #111: the one-click request from the public page is gone too.
        $this->client->request('POST', '/organisation/' . $this->shelter->getId() . '/join', ['message' => 'Coucou']);
        self::assertResponseStatusCodeSame(404);
        self::assertNull($this->reloadUser($this->candidate)->getOrganisation());
    }

    public function testAskingToJoinDoesNotMakeYouAMember(): void
    {
        $this->client->loginUser($this->candidate);
        $this->askToJoin($this->shelter, 'Bénévole depuis 2 ans, je veux aider aux promenades.');

        self::assertResponseRedirects('/organisation/' . $this->shelter->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Ta demande a été envoyée');
        self::assertSelectorTextContains('body', 'Demande envoyée le');

        self::assertNull($this->reloadUser($this->candidate)->getOrganisation());
        $request = $this->pendingRequest();
        self::assertNull($request->message);
        self::assertSame(['label' => 'Pourquoi veux-tu rejoindre cette association ?', 'value' => 'Bénévole depuis 2 ans, je veux aider aux promenades.'], $request->answers[0] ?? null);
        self::assertCount(6, $request->answers ?? []);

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
        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId() . '/rejoindre');
        $form = $crawler->selectButton('Envoyer ma demande d\'adhésion')->form($this->application('Une motivation assez longue pour passer.'));
        $form['membership_application[_token]'] = 'nope';
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(0, $this->em->getRepository(MembershipRequest::class)->count([]));
    }

    public function testTheApplicationIsRequiredAndCommits(): void
    {
        // #111
        $this->client->loginUser($this->candidate);
        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId());
        self::assertSame('/organisation/' . $this->shelter->getId() . '/rejoindre', $crawler->selectLink('Rejoindre l\'association')->attr('href'));

        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId() . '/rejoindre');
        self::assertSelectorTextContains('#role-title', 'Le rôle d\'un bénévole');
        self::assertSelectorTextContains('main', 'confidentialité');
        $values = $this->application('Trop court');
        unset($values['membership_application[commitment]']);
        $values['membership_application[availability]'] = '';
        $this->client->submit($crawler->selectButton('Envoyer ma demande d\'adhésion')->form($values));
        self::assertResponseStatusCodeSame(422);
        foreach (['30 caractères au moins', 'Indique tes disponibilités.', 'Coche cette case pour confirmer ton engagement.'] as $error) {
            self::assertSelectorTextContains('form', $error);
        }
        self::assertSame(0, $this->em->getRepository(MembershipRequest::class)->count([]));
    }

    public function testAnUnverifiedAccountMustConfirmItsEmailFirst(): void
    {
        $unverified = $this->createUser('unverified')->setIsVerified(false);
        $this->em->flush();
        $this->client->loginUser($unverified);

        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId() . '/rejoindre');
        self::assertSelectorTextContains('main', 'Confirme d\'abord ton adresse e-mail');
        self::assertCount(0, $crawler->selectButton('Envoyer ma demande d\'adhésion'));
        self::assertCount(1, $crawler->filter('.aaf-panel form[action="/verify/email/resend"]'));

        // Posting anyway changes nothing.
        $this->client->request('POST', '/organisation/' . $this->shelter->getId() . '/rejoindre', ['membership_application' => ['motivation' => str_repeat('x', 40)]]);
        self::assertSame(0, $this->em->getRepository(MembershipRequest::class)->count([]));
    }

    public function testVisitorsAreSentToLogin(): void
    {
        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId());
        self::assertCount(1, $crawler->selectLink('Rejoindre l\'association'));
        $this->client->request('GET', '/organisation/' . $this->shelter->getId() . '/rejoindre');
        self::assertResponseRedirects('/login');
    }

    public function testTheTeamReadsTheApplication(): void
    {
        $this->client->loginUser($this->candidate);
        $this->askToJoin($this->shelter, 'Je veux aider le refuge le week-end, avec plaisir.');

        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/organisation/team');
        $application = $crawler->filter('.aaf-application');
        self::assertStringContainsString('Le samedi matin', $application->text());
        self::assertStringContainsString('Villeurbanne', $application->text());
        self::assertSame('tel:0612345678', $application->filter('a[href^="tel:"]')->attr('href'));
    }

    public function testAMemberAcceptsAndTheCandidateJoins(): void
    {
        $this->client->loginUser($this->candidate);
        $this->askToJoin($this->shelter, 'Bonjour ! Je voudrais aider le refuge.');
        $this->askToJoin($this->otherShelter); // dropped once the first one is accepted

        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/organisation/team');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#pending-title', '(1)');
        self::assertStringContainsString('Bonjour ! Je voudrais aider le refuge.', $crawler->filter('main')->text());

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

        // The outsider asks elsewhere: the page of that request carries a valid token.
        $this->client->loginUser($this->outsider);
        $this->askToJoin($this->otherShelter);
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
        self::assertCount(0, $crawler->selectLink('Rejoindre l\'association'));

        $this->client->request('GET', '/organisation/' . $this->otherShelter->getId() . '/rejoindre');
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

    private function askToJoin(Organisation $organisation, string $motivation = 'J\'aimerais aider aux promenades et aux soins.'): void
    {
        $crawler = $this->client->request('GET', '/organisation/' . $organisation->getId() . '/rejoindre');
        $button = $crawler->selectButton('Envoyer ma demande d\'adhésion');
        if ($button->count() === 0) {
            return; // already pending, or already a member: the page sends back to the association
        }
        $this->client->submit($button->form($this->application($motivation)));
    }

    /** @return array<string, string> a complete application form */
    private function application(string $motivation): array
    {
        return [
            'membership_application[motivation]' => $motivation,
            'membership_application[availability]' => 'Le samedi matin, chaque semaine.',
            'membership_application[experience]' => 'Deux chiens à la maison.',
            'membership_application[area]' => 'Villeurbanne',
            'membership_application[canTravel]' => 'Oui',
            'membership_application[phone]' => '06 12 34 56 78',
            'membership_application[commitment]' => '1',
        ];
    }

    private function token(): string
    {
        foreach ([$this->shelter, $this->otherShelter] as $organisation) {
            $crawler = $this->client->request('GET', '/organisation/' . $organisation->getId());
            $input = $crawler->filter('form[action*="/join-request/"] input[name="_token"]');
            if ($input->count() > 0) {
                return (string) $input->attr('value');
            }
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
