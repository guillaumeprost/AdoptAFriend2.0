<?php

namespace App\Tests\Functional;

use App\Entity\Animal\Dog;
use App\Entity\Membership\MembershipRequest;
use App\Entity\Organisation;
use App\Entity\OrganisationRole;
use App\Entity\User;

/**
 * #32: administrators and volunteers in an association.
 */
final class OrganisationRoleTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $admin;
    private User $volunteer;
    private Dog $rex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge');
        $this->admin = $this->createUser('admin', $this->shelter);
        $this->volunteer = $this->createUser('volunteer', $this->shelter);
        $this->volunteer->setOrganisationRole(OrganisationRole::Volunteer);
        $this->rex = $this->createDog('Rex', $this->admin, $this->shelter);
        $this->em->flush();
    }

    public function testTheCreatorOfAnAssociationAdministersIt(): void
    {
        $founder = $this->createUser('founder');
        $this->em->flush();
        $this->client->loginUser($founder);
        $crawler = $this->client->request('GET', '/organisation/create');
        $form = $crawler->selectButton('Créer mon association')->form();
        $form['organisation[name]'] = 'Nouvelle asso';
        $form['organisation[description]'] = 'Une association.';
        $this->client->submit($form);
        self::assertResponseRedirects();

        $this->em->clear();
        $founder = $this->em->find(User::class, $founder->getId());
        self::assertSame(OrganisationRole::Admin, $founder?->organisationRole);
    }

    public function testAnAcceptedCandidateBecomesAVolunteer(): void
    {
        $candidate = $this->createUser('candidate');
        $this->em->flush();
        $this->client->loginUser($candidate);
        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId() . '/rejoindre');
        $this->client->submit($crawler->selectButton('Envoyer ma demande d\'adhésion')->form([
            'membership_application[motivation]' => 'J\'aimerais aider aux promenades et aux soins.',
            'membership_application[availability]' => 'Le samedi',
            'membership_application[experience]' => 'Aucune',
            'membership_application[area]' => 'Lyon',
            'membership_application[canTravel]' => 'Oui',
            'membership_application[phone]' => '0612345678',
            'membership_application[commitment]' => '1',
        ]));

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/organisation/team');
        $this->client->submit($crawler->filter('button[aria-label="Accepter Candidate candidate"]')->form());

        $this->em->clear();
        self::assertSame(OrganisationRole::Volunteer, $this->em->find(User::class, $candidate->getId())?->organisationRole);
    }

    public function testAVolunteerManagesAnimalsAndRequestsButNotTheAssociation(): void
    {
        $this->client->loginUser($this->volunteer);

        $this->client->request('GET', '/animal/update/' . $this->rex->getId());
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/adoption-request/received');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/organisation/dashboard');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', '/organisation/' . $this->shelter->getId());
        self::assertSelectorNotExists('a[href$="/organisation/update/' . $this->shelter->getId() . '"]');

        // The team page is readable, without the admin buttons.
        $crawler = $this->client->request('GET', '/organisation/team');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('[aria-label="Admin admin"]', 'Administrateur');
        self::assertSelectorTextContains('[aria-label="Volunteer volunteer"]', 'Bénévole');
        self::assertCount(0, $crawler->filter('select[name="role"]'));
        self::assertCount(0, $crawler->filter('button[aria-label^="Retirer"]'));
    }

    public function testAVolunteerCannotDecideJoinRequestsNorManageTheTeam(): void
    {
        $candidate = $this->createUser('candidate');
        $joinRequest = new MembershipRequest($this->shelter, $candidate);
        $this->em->persist($joinRequest);
        $this->em->flush();
        $this->client->loginUser($this->volunteer);
        $crawler = $this->client->request('GET', '/organisation/team');
        self::assertCount(0, $crawler->filter('button[aria-label="Accepter Candidate candidate"]'));
        $token = $this->csrf($crawler);

        foreach ([
            '/organisation/join-request/' . $joinRequest->getId() . '/accept' => [],
            '/organisation/member/' . $this->admin->getId() . '/role' => ['role' => 'volunteer'],
            '/organisation/member/' . $this->admin->getId() . '/remove' => [],
        ] as $url => $data) {
            $this->client->request('POST', $url, ['_token' => $token] + $data);
            self::assertResponseStatusCodeSame(403, $url);
        }
        $this->em->clear();
        self::assertSame(OrganisationRole::Admin, $this->em->find(User::class, $this->admin->getId())?->organisationRole);
        self::assertNull($this->em->find(User::class, $candidate->getId())?->getOrganisation());
    }

    public function testAnAdminChangesRolesAndRemovesMembers(): void
    {
        $this->client->loginUser($this->admin);

        $this->changeRole('Volunteer volunteer', 'admin');
        self::assertSelectorTextContains('.alert-success', 'Volunteer volunteer est maintenant administrateur.');
        self::assertSame(OrganisationRole::Admin, $this->reload($this->volunteer)->organisationRole);

        $this->changeRole('Volunteer volunteer', 'volunteer');
        self::assertSame(OrganisationRole::Volunteer, $this->reload($this->volunteer)->organisationRole);

        $crawler = $this->client->request('GET', '/organisation/team');
        $this->client->submit($crawler->filter('button[aria-label="Retirer Volunteer volunteer de l\'équipe"]')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Volunteer volunteer ne fait plus partie de Refuge.');
        $volunteer = $this->reload($this->volunteer);
        self::assertNull($volunteer->getOrganisation());
        self::assertNull($volunteer->organisationRole);
        self::assertSame($this->shelter->getId(), $this->em->find(Dog::class, $this->rex->getId())?->getOrganisation()?->getId(), 'the animals stay');
    }

    public function testTheAssociationAlwaysKeepsAnAdministrator(): void
    {
        $this->client->loginUser($this->admin);

        // No form to change one's own role (#107), and a forged request is refused.
        $crawler = $this->client->request('GET', '/organisation/team');
        self::assertCount(0, $crawler->filter('button[aria-label="Changer le rôle de Admin admin"]'));
        $this->client->request('POST', '/organisation/member/' . $this->admin->getId() . '/role', ['_token' => $this->csrf($crawler), 'role' => 'volunteer']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-warning', 'Tu ne peux pas changer ton propre rôle');
        self::assertSame(OrganisationRole::Admin, $this->reload($this->admin)->organisationRole);

        $crawler = $this->client->request('GET', '/organisation/team');
        $this->client->submit($crawler->selectButton('Quitter Refuge')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-warning', 'Tu es le dernier administrateur');
        self::assertNotNull($this->reload($this->admin)->getOrganisation());

        // With a second administrator, the first one can be made a volunteer by them.
        $this->changeRole('Volunteer volunteer', 'admin');
        $this->client->loginUser($this->reload($this->volunteer));
        $this->changeRole('Admin admin', 'volunteer');
        self::assertSame(OrganisationRole::Volunteer, $this->reload($this->admin)->organisationRole);
    }

    /** #109: the team's and candidates' emails are for the admins only. */
    public function testOnlyAdminsSeeTheEmails(): void
    {
        $candidate = $this->createUser('candidate');
        $this->em->persist(new \App\Entity\Membership\MembershipRequest($this->shelter, $candidate, null));
        $this->em->flush();
        $emails = [$this->admin->email, $this->volunteer->email, $candidate->email];

        $this->client->loginUser($this->volunteer);
        $this->client->request('GET', '/organisation/team');
        self::assertResponseIsSuccessful();
        $page = (string) $this->client->getResponse()->getContent();
        self::assertStringContainsString('Candidate candidate', $page, 'the volunteer still sees who is there');
        foreach ($emails as $email) {
            self::assertStringNotContainsString($email, $page);
        }

        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/organisation/team');
        $page = (string) $this->client->getResponse()->getContent();
        foreach ($emails as $email) {
            self::assertStringContainsString('mailto:' . $email, $page);
        }
    }

    /** #107: the member routes are behind the firewall like the rest of the team pages. */
    public function testAnonymousVisitorsCannotReachTheMemberRoutes(): void
    {
        foreach (['role', 'remove'] as $action) {
            $this->client->request('POST', '/organisation/member/' . $this->volunteer->getId() . '/' . $action, ['role' => 'admin']);
            self::assertResponseRedirects('/login');
        }
        self::assertSame(OrganisationRole::Volunteer, $this->reload($this->volunteer)->organisationRole);
    }

    public function testDeletingAnAssociationKeepsTheAccounts(): void
    {
        $other = $this->createOrganisation('Éphémère');
        $member = $this->createUser('member', $other);
        $this->em->flush();
        $memberId = $member->getId();

        $this->em->remove($other);
        $this->em->flush();
        $this->em->clear();

        $member = $this->em->find(User::class, $memberId);
        self::assertInstanceOf(User::class, $member);
        self::assertNull($member->getOrganisation());
    }

    private function changeRole(string $member, string $role): void
    {
        $crawler = $this->client->request('GET', '/organisation/team');
        $form = $crawler->filter(sprintf('button[aria-label="Changer le rôle de %s"]', $member))->form();
        $form['role'] = $role;
        $this->client->submit($form);
        self::assertResponseRedirects('/organisation/team');
        $this->client->followRedirect();
    }

    private function reload(User $user): User
    {
        $this->em->clear();
        $fresh = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $fresh);

        return $fresh;
    }

    private function csrf(\Symfony\Component\DomCrawler\Crawler $crawler): string
    {
        return (string) $crawler->filter('input[name="_token"]')->first()->attr('value');
    }
}
