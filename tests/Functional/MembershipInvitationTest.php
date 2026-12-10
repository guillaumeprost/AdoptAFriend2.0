<?php

namespace App\Tests\Functional;

use App\Entity\Membership\MembershipRequest;
use App\Entity\Membership\MembershipRequestStatus;
use App\Entity\Organisation;
use App\Entity\OrganisationRole;
use App\Entity\User;
use Symfony\Component\DomCrawler\Crawler;

/**
 * #113: an association opens or closes its join requests, and invites people with a link.
 */
final class MembershipInvitationTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $admin;
    private User $volunteer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge des Collines');
        $this->admin = $this->createUser('admin', $this->shelter);
        $this->volunteer = $this->createUser('volunteer');
        $this->shelter->addUser($this->volunteer, OrganisationRole::Volunteer);
        $this->em->flush();
    }

    public function testClosingTheRequestsLeavesOnlyInvitations(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/organisation/team');
        self::assertSelectorTextContains('#invitations-title', 'Recrutement');
        $this->client->submit($crawler->selectButton('Fermer les demandes (sur invitation uniquement)')->form());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'sur invitation uniquement');
        $this->em->clear();
        self::assertFalse($this->em->find(Organisation::class, $this->shelter->getId())?->openToMembers);

        $candidate = $this->createUser('candidate');
        $this->em->flush();
        $this->client->loginUser($candidate);
        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId());
        self::assertCount(0, $crawler->selectLink('Rejoindre l\'association'));
        self::assertSelectorTextContains('.aaf-orgbanner', 'Recrute sur invitation');
        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId() . '/rejoindre');
        self::assertSelectorTextContains('main', 'Cette association recrute sur invitation');
        self::assertCount(0, $crawler->selectButton('Envoyer ma demande d\'adhésion'));
        $this->client->request('POST', '/organisation/' . $this->shelter->getId() . '/rejoindre', ['membership_application' => ['motivation' => str_repeat('x', 40)]]);
        self::assertSame(0, $this->em->getRepository(MembershipRequest::class)->count([]));

        // Reopened: the form is back.
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/organisation/team');
        $this->client->submit($crawler->selectButton('Ouvrir les demandes d\'adhésion')->form());
        $this->client->loginUser($candidate);
        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId() . '/rejoindre');
        self::assertCount(1, $crawler->selectButton('Envoyer ma demande d\'adhésion'));
    }

    public function testAnInvitedPersonJoinsWithTheLinkOnce(): void
    {
        $link = $this->createInvitation('Camille');

        $camille = $this->createUser('camille');
        $this->em->persist(new MembershipRequest($this->createOrganisation('Ailleurs'), $camille));
        $this->em->flush();
        $this->client->loginUser($camille);
        $crawler = $this->client->request('GET', $link);
        self::assertSelectorTextContains('h1', 'Rejoindre Refuge des Collines');
        self::assertSelectorTextContains('main', 'Admin t\'invite');
        $this->client->submit($crawler->selectButton('Rejoindre l\'équipe')->form());
        self::assertResponseRedirects('/organisation/dashboard');

        $this->em->clear();
        $camille = $this->em->find(User::class, $camille->getId());
        self::assertSame($this->shelter->getId(), $camille?->getOrganisation()?->getId());
        self::assertSame(OrganisationRole::Volunteer, $camille->organisationRole);
        self::assertSame(MembershipRequestStatus::Cancelled, $this->em->getRepository(MembershipRequest::class)->findOneBy([])?->status, 'other requests dropped');

        // Used: it does not work a second time.
        $other = $this->createUser('other');
        $this->em->flush();
        $this->client->loginUser($other);
        $crawler = $this->client->request('GET', $link);
        self::assertSelectorTextContains('main', 'il a déjà servi');
        self::assertCount(0, $crawler->selectButton('Rejoindre l\'équipe'));

        // The admin sees who used it.
        $this->client->loginUser($this->admin);
        $this->client->request('GET', '/organisation/team');
        self::assertSelectorTextContains('[aria-label="Invitations récentes"]', 'Utilisée le');
        self::assertSelectorTextContains('[aria-label="Invitations récentes"]', 'Camille camille');
    }

    public function testInvitationsWorkWhenRequestsAreClosedButNotOnceRevokedOrExpired(): void
    {
        $this->shelter->openToMembers = false;
        $this->em->flush();
        $revoked = $this->createInvitation('Révoquée');
        $crawler = $this->client->request('GET', '/organisation/team');
        $this->client->submit($crawler->filter('button[aria-label="Révoquer l\'invitation pour Révoquée"]')->form());
        $expired = $this->createInvitation('Expirée');
        $this->em->getConnection()->executeStatement("UPDATE organisationinvitation SET expiresAt = NOW() - INTERVAL '1 minute' WHERE note = 'Expirée'");
        $valid = $this->createInvitation('Valide');

        $guest = $this->createUser('guest');
        $this->em->flush();
        $this->client->loginUser($guest);
        $this->client->request('GET', $revoked);
        self::assertSelectorTextContains('main', 'l\'association l\'a révoqué');
        $this->client->request('GET', $expired);
        self::assertSelectorTextContains('main', 'il a expiré');
        $crawler = $this->client->request('GET', $valid);
        $this->client->submit($crawler->selectButton('Rejoindre l\'équipe')->form());
        $this->em->clear();
        self::assertSame($this->shelter->getId(), $this->em->find(User::class, $guest->getId())?->getOrganisation()?->getId());
    }

    public function testOnlyAdminsManageInvitationsAndStrangersNeedToLogIn(): void
    {
        $link = $this->createInvitation(null);

        $this->client->loginUser($this->volunteer);
        $crawler = $this->client->request('GET', '/organisation/team');
        self::assertSelectorNotExists('#invitations-title');
        $token = (string) $crawler->filter('input[name="_token"]')->attr('value');
        $this->client->request('POST', '/organisation/team/invitations', ['_token' => $token]);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/organisation/team/membership-policy', ['_token' => $token, 'open' => '0']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/logout');
        $this->client->request('GET', $link);
        self::assertResponseRedirects('/login');
        $this->client->request('GET', '/organisation/invitation/' . str_repeat('0', 64));
        self::assertResponseRedirects('/login');
    }

    public function testAnUnverifiedAccountConfirmsItsEmailFirst(): void
    {
        $link = $this->createInvitation(null);
        $unverified = $this->createUser('unverified')->setIsVerified(false);
        $this->em->flush();
        $this->client->loginUser($unverified);
        $crawler = $this->client->request('GET', $link);
        self::assertSelectorTextContains('main', 'confirme d\'abord ton adresse e-mail');
        self::assertCount(0, $crawler->selectButton('Rejoindre l\'équipe'));
    }

    /** The admin creates a link from the team page; returns its path. */
    private function createInvitation(?string $note): string
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/organisation/team');
        $this->client->submit($crawler->selectButton('Créer un lien d\'invitation')->form(['note' => (string) $note]));
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Lien d\'invitation créé');
        $input = $crawler->filter('input[aria-label^="Lien d\'invitation"]')->first();

        return (string) parse_url((string) $input->attr('value'), PHP_URL_PATH);
    }
}
