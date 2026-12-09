<?php

namespace App\Tests\Functional;

use App\Entity\Admin\AdminLog;
use App\Entity\Animal\Animal;
use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\Report\Report;
use App\Entity\Report\ReportReason;
use App\Entity\Report\ReportStatus;
use App\Entity\User;

/**
 * #43: reporting a listing or an association, and the moderation queue.
 */
final class ReportTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $member;
    private User $visitor;
    private User $admin;
    private Dog $rex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge');
        $this->member = $this->createUser('member', $this->shelter);
        $this->visitor = $this->createUser('visitor');
        $this->admin = $this->createUser('admin')->setSuperAdmin(true);
        $this->rex = $this->createDog('Rex', $this->member, $this->shelter);
        $this->em->flush();
    }

    public function testALoggedInUserReportsAListing(): void
    {
        $this->client->loginUser($this->visitor);
        $crawler = $this->client->request('GET', '/animal/display/' . $this->rex->getId());
        $crawler = $this->client->click($crawler->selectLink('Signaler cette annonce')->link());
        self::assertSelectorTextContains('h1', 'Signaler « Rex »');
        self::assertSelectorNotExists('[name="report[contactEmail]"]', 'we know who they are');

        $form = $crawler->selectButton('Envoyer le signalement')->form();
        $this->client->submit($form, ['report[reason]' => 'fraud', 'report[message]' => 'On me demande 300 € par virement.']);
        self::assertResponseRedirects('/animal/display/' . $this->rex->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Merci, ton signalement a été transmis');

        $report = $this->em->getRepository(Report::class)->findOneBy([]);
        self::assertInstanceOf(Report::class, $report);
        self::assertSame(ReportReason::Fraud, $report->reason);
        self::assertSame($this->visitor->getId(), $report->reporter?->getId());
        self::assertSame(ReportStatus::New, $report->status);
    }

    public function testAVisitorCanReportAnAssociationAndLeaveAnEmail(): void
    {
        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId());
        $crawler = $this->client->click($crawler->selectLink('Signaler')->link());
        $form = $crawler->selectButton('Envoyer le signalement')->form();

        $this->client->submit($form, ['report[message]' => '']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('body', 'Explique en quelques mots ce qui ne va pas.');

        $this->client->submit($form, ['report[reason]' => 'other', 'report[message]' => 'Fausse association.', 'report[contactEmail]' => 'temoin@example.org']);
        self::assertResponseRedirects('/organisation/' . $this->shelter->getId());

        $report = $this->em->getRepository(Report::class)->findOneBy([]);
        self::assertNull($report?->reporter);
        self::assertSame('temoin@example.org', $report->contactEmail);
        self::assertSame($this->shelter->getId(), $report->organisation?->getId());
    }

    public function testTheMembersDontReportTheirOwnListings(): void
    {
        $volunteer = $this->createUser('volunteer');
        $this->shelter->addUser($volunteer); // a volunteer cannot edit the association (#32), but is a member
        $this->em->flush();

        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/animal/display/' . $this->rex->getId());
        self::assertCount(0, $crawler->selectLink('Signaler cette annonce'));
        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId());
        self::assertCount(0, $crawler->selectLink('Signaler'));

        $this->client->loginUser($volunteer);
        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->getId());
        self::assertCount(0, $crawler->selectLink('Signaler'));
    }

    public function testOnlyAdminsModerate(): void
    {
        $this->report(ReportReason::Duplicate);
        $this->client->loginUser($this->member);
        $this->client->request('GET', '/admin/reports');
        self::assertResponseStatusCodeSame(403);
    }

    public function testModeratorsHideTheListingThroughTheSoftDelete(): void
    {
        $fraud = $this->report(ReportReason::Fraud);
        $duplicate = $this->report(ReportReason::Duplicate);
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/admin');
        self::assertSelectorTextContains('body', 'Signalements à traiter');
        $crawler = $this->client->request('GET', '/admin/reports');
        self::assertCount(2, $crawler->filter('tbody tr'));
        self::assertSelectorTextContains('tbody', 'Fraude');

        $this->client->submit($crawler->filter('tbody tr')->first()->selectButton('Masquer l\'annonce')->form());
        self::assertResponseRedirects('/admin/reports?status=new');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'L\'annonce de Rex est masquée');

        $this->em->clear();
        self::assertSame(Animal::STATUS_DELETED, $this->em->find(Animal::class, $this->rex->getId())?->status);
        $handled = $this->em->find(Report::class, $fraud->id);
        self::assertSame(ReportStatus::Handled, $handled?->status);
        self::assertSame($this->admin->getId(), $handled->handledBy?->getId());
        self::assertSame(ReportStatus::New, $this->em->find(Report::class, $duplicate->id)?->status);
        self::assertNotNull($this->em->getRepository(AdminLog::class)->findOneBy(['action' => 'report.hide']));

        $this->client->request('GET', '/animal/display/' . $this->rex->getId());
        self::assertResponseStatusCodeSame(404);
    }

    public function testRejectAndReopen(): void
    {
        $report = $this->report(ReportReason::Inappropriate);
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/admin/reports');
        $this->client->submit($crawler->selectButton('Rejeter')->form());
        $this->em->clear();
        self::assertSame(ReportStatus::Rejected, $this->em->find(Report::class, $report->id)?->status);

        $crawler = $this->client->request('GET', '/admin/reports');
        self::assertSelectorTextContains('tbody', 'Aucun signalement.');
        $crawler = $this->client->request('GET', '/admin/reports?status=rejected');
        $this->client->submit($crawler->selectButton('Rouvrir')->form());
        $this->em->clear();
        $reopened = $this->em->find(Report::class, $report->id);
        self::assertSame(ReportStatus::New, $reopened?->status);
        self::assertNull($reopened->handledBy);
    }

    private function report(ReportReason $reason): Report
    {
        $report = Report::ofAnimal($this->rex, $this->visitor);
        $report->reason = $reason;
        $report->message = 'Message';
        $this->em->persist($report);
        $this->em->flush();

        return $report;
    }
}
