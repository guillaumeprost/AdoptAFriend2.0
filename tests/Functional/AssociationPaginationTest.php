<?php

namespace App\Tests\Functional;

use App\Controller\AdoptionRequestController;
use App\Controller\OrganisationController;
use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\Organisation;
use App\Entity\User;

/**
 * #106: the association's received requests and dashboard animals come one page at a time.
 */
final class AssociationPaginationTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge');
        $this->admin = $this->createUser('admin', $this->shelter);
        $this->em->flush();
        $this->client->loginUser($this->admin);
    }

    public function testReceivedRequestsArePaginatedAndTheCountsKept(): void
    {
        $total = AdoptionRequestController::RECEIVED_PAGE_SIZE + 3;
        $dog = $this->createDog('Rex', $this->admin, $this->shelter);
        foreach (range(1, $total) as $i) {
            $request = (new AdoptionRequest())->setAdopter($this->createUser('adopter' . $i));
            $request->setDescription('Bonjour');
            $dog->addAdoptionRequest($request);
            $this->em->persist($request);
        }
        $this->em->flush();

        $crawler = $this->client->request('GET', '/adoption-request/received');
        self::assertResponseIsSuccessful();
        self::assertCount(AdoptionRequestController::RECEIVED_PAGE_SIZE, $crawler->filter('.aaf-table tbody tr'));
        self::assertSelectorTextContains('[role="status"]', $total . ' résultats');
        self::assertSelectorTextContains('.aaf-tabs', (string) $total, 'the tab counts cover every page');

        $next = $crawler->filter('nav[aria-label="Pagination des demandes"] a')->filter('a:contains("Suivant")');
        $this->client->click($next->link());
        self::assertCount(3, $this->client->getCrawler()->filter('.aaf-table tbody tr'));

        // The other filters survive the pagination.
        $crawler = $this->client->request('GET', '/adoption-request/received?sort=oldest');
        self::assertStringContainsString('sort=oldest', (string) $crawler->filter('nav[aria-label="Pagination des demandes"] a')->attr('href'));
    }

    public function testTheDashboardAnimalsArePaginated(): void
    {
        $total = OrganisationController::DASHBOARD_ANIMALS_PAGE_SIZE + 2;
        foreach (range(1, $total) as $i) {
            $this->createDog('Chien ' . $i, $this->admin, $this->shelter);
        }
        $deleted = $this->createDog('Supprimé', $this->admin, $this->shelter);
        $deleted->softDelete();
        $this->em->flush();

        $crawler = $this->client->request('GET', '/organisation/dashboard');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('#animaux', '(' . $total . ')');
        self::assertCount(OrganisationController::DASHBOARD_ANIMALS_PAGE_SIZE, $crawler->filter('#animaux ~ .row .aaf-petcard'));

        $crawler = $this->client->request('GET', '/organisation/dashboard?page=2');
        self::assertCount(2, $crawler->filter('#animaux ~ .row .aaf-petcard'));
        self::assertStringNotContainsString('Supprimé', $crawler->filter('#animaux ~ .row')->text());
    }
}
