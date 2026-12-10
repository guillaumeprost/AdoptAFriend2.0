<?php

namespace App\Tests\Functional;

use App\Entity\Organisation;

/**
 * #73: find an association by name and around a place, nearest first.
 * Places come from the fake geocoder (tests/E2e/FakeNominatim.php): Lyon, Paris, Marseille.
 */
final class OrganisationSearchTest extends DatabaseWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Other associations of the database must not get in the way.
        $this->em->createQuery('UPDATE App\Entity\Organisation o SET o.location.lat = NULL, o.location.lng = NULL, o.name = CONCAT(\'zz \', o.name)')->execute();
        $this->located('Refuge de Villeurbanne', 45.771, 4.890, 'Villeurbanne'); // ~4.7 km from the centre of Lyon
        $this->located('Chats de la Croix-Rousse', 45.774, 4.832, 'Lyon');       // ~2 km
        $this->located('SPA de Grenoble', 45.188, 5.724, 'Grenoble');            // ~94 km
        $this->located('Refuge de Paris', 48.859, 2.380, 'Paris');
        $this->em->flush();
    }

    public function testAroundAPlaceNearestFirstWithTheDistance(): void
    {
        $crawler = $this->client->request('GET', '/organisation/search?place=Lyon&radiusKm=25');
        self::assertResponseIsSuccessful();
        self::assertSame(['Chats de la Croix-Rousse', 'Refuge de Villeurbanne'], $this->names($crawler));
        self::assertSame(['Lyon · à 1,8 km', 'Villeurbanne · à 4,7 km'], $crawler->filter('.aaf-orgcard__distance')->each(fn ($n) => trim($n->text())));
        self::assertSelectorTextContains('main', 'dans un rayon de 25 km autour de Lyon');

        $crawler = $this->client->request('GET', '/organisation/search?place=Lyon&radiusKm=100');
        self::assertSame(['Chats de la Croix-Rousse', 'Refuge de Villeurbanne', 'SPA de Grenoble'], $this->names($crawler));
        self::assertSame('à 94 km', substr(trim($crawler->filter('.aaf-orgcard__distance')->last()->text()), strlen('Grenoble · ')));
    }

    public function testWithTheNameAndKeptByThePagination(): void
    {
        $crawler = $this->client->request('GET', '/organisation/search?name=refuge&place=Lyon&radiusKm=200');
        self::assertSame(['Refuge de Villeurbanne'], $this->names($crawler));

        $crawler = $this->client->request('GET', '/organisation/search?name=REFUGE');
        self::assertSame(['Refuge de Paris', 'Refuge de Villeurbanne'], $this->names($crawler), 'by name, case-insensitive, alphabetical');
        self::assertCount(0, $crawler->filter('.aaf-orgcard__distance'));

        // The criteria survive the form round trip (GET) and the pagination links.
        self::assertSame('REFUGE', $crawler->filter('input[name="name"]')->attr('value'));
        for ($i = 1; $i <= 20; ++$i) {
            $this->located(sprintf('Lyon %02d', $i), 45.76, 4.85, 'Lyon');
        }
        $this->em->flush();
        $crawler = $this->client->request('GET', '/organisation/search?place=Lyon&radiusKm=10');
        $next = $crawler->selectLink('Suivant')->attr('href');
        self::assertStringContainsString('place=Lyon', (string) $next);
        self::assertStringContainsString('radiusKm=10', (string) $next);
    }

    public function testAnUnknownPlaceIsSaid(): void
    {
        $crawler = $this->client->request('GET', '/organisation/search?place=Nulle-part');
        self::assertSelectorTextContains('.alert-warning', 'Lieu « Nulle-part » introuvable');
        self::assertGreaterThanOrEqual(4, $crawler->filter('.aaf-orgcard__name')->count());
    }

    public function testSavingTheAssociationPlacesItOnTheMap(): void
    {
        $shelter = $this->createOrganisation('Refuge à placer');
        $admin = $this->createUser('admin', $shelter);
        $this->em->flush();
        $this->client->loginUser($admin);

        $crawler = $this->client->request('GET', '/organisation/update/' . $shelter->getId());
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $form['organisation[city]'] = 'Marseille';
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorNotExists('.alert-warning');

        $this->em->clear();
        $saved = $this->em->find(Organisation::class, $shelter->getId());
        self::assertEqualsWithDelta(43.2965, $saved?->getLocation()->lat, 0.001);

        // An address nobody knows: no position, and the association is told.
        $crawler = $this->client->request('GET', '/organisation/update/' . $shelter->getId());
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $form['organisation[city]'] = 'Nulle-part';
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-warning', 'Adresse introuvable sur la carte');
        $this->em->clear();
        self::assertNull($this->em->find(Organisation::class, $shelter->getId())?->getLocation()->lat);
    }

    private function located(string $name, float $lat, float $lng, string $city): Organisation
    {
        $organisation = $this->createOrganisation($name);
        $organisation->getAddress()->city = $city;
        $organisation->getLocation()->lat = $lat;
        $organisation->getLocation()->lng = $lng;

        return $organisation;
    }

    /** @return list<string> */
    private function names(\Symfony\Component\DomCrawler\Crawler $crawler): array
    {
        return $crawler->filter('.aaf-orgcard__name')->each(fn ($n) => trim($n->text()));
    }
}
