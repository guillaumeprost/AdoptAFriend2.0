<?php

namespace App\Tests\Functional;

use App\Entity\Animal\Animal;
use App\Entity\Animal\Cat;
use App\Entity\Animal\Dog;
use App\Entity\ValueObject\GeoPoint;
use App\Utils\Animal\Affinities;

/**
 * The animal search (#9): every criterion, from the real form (GET) and from URLs.
 * Geocoding is answered by tests/E2e/FakeNominatim.php (Lyon, Paris, Marseille).
 */
final class SearchTest extends DatabaseWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $owner = $this->createUser('owner');

        $rex = $this->createDog('Rex', $owner);
        self::assertInstanceOf(Dog::class, $rex);
        $rex->setVaccination(true);
        $rex->setCatsAffinities(Affinities::Good);
        $rex->setChildAffinities(Affinities::Good);
        $this->place($rex, 45.76, 4.84); // Lyon
        $this->setSize($rex, 'big');

        $bella = $this->createDog('Bella', $owner)->setSex('female');
        self::assertInstanceOf(Dog::class, $bella);
        $bella->setVaccination(false);
        $bella->setCatsAffinities(Affinities::Bad);
        $bella->setChildAffinities(Affinities::Good);
        $this->place($bella, 45.70, 4.88); // Lyon area, ~8 km
        $this->setSize($bella, 'small');

        $mina = (new Cat())->setName('Mina')->setSex('female')->setSterilized(true)->setDewormed(false)->setManager($owner);
        $mina->setImages([]);
        $mina->setVaccination(true);
        $mina->setCatsAffinities(Affinities::Good);
        $this->place($mina, 48.86, 2.35); // Paris
        $this->em->persist($mina);

        $this->createDog('Oscar', $owner)->setStatus(Animal::STATUS_ADOPTED);
        $this->em->flush();
    }

    public function testTheEmptyFormShowsEveryAvailableAnimal(): void
    {
        $crawler = $this->client->request('GET', '/animal/search');
        $this->client->submit($crawler->selectButton('Rechercher')->form());

        self::assertResponseIsSuccessful();
        self::assertSame(['Bella', 'Mina', 'Rex'], $this->names());
        self::assertSelectorTextContains('[role="status"]', '3 trouvés');
    }

    public function testEachCriterion(): void
    {
        $cases = [
            'type=cat' => ['Mina'],
            'type=dog' => ['Bella', 'Rex'],
            'name=rex' => ['Rex'],
            'name=EL' => ['Bella'],
            'name=%25' => [],
            'sex=female' => ['Bella', 'Mina'],
            'sex=male' => ['Rex'],
            'vaccination=yes' => ['Mina', 'Rex'],
            'vaccination=no' => ['Bella'],
            'dewormed=no' => ['Mina'],
            'size=small' => ['Bella'],
            'goodWith[]=cats' => ['Mina', 'Rex'],
            'goodWith[]=cats&goodWith[]=children' => ['Rex'],
            'type=dog&vaccination=yes' => ['Rex'],
            'place=Lyon&radiusKm=25' => ['Bella', 'Rex'],
            'place=Paris&radiusKm=10' => ['Mina'],
            'place=Marseille&radiusKm=50' => [],
            'listing=foster' => [],
        ];
        foreach ($cases as $query => $expected) {
            $this->client->request('GET', '/animal/search?' . $query);
            self::assertResponseIsSuccessful($query);
            self::assertSame($expected, $this->names(), $query);
        }
    }

    public function testTheFormSubmitsInGetWithReadableParameters(): void
    {
        $crawler = $this->client->request('GET', '/animal/search');
        $form = $crawler->selectButton('Rechercher')->form();
        $form['type'] = 'dog';
        $form['vaccination'] = 'yes';
        $this->client->submit($form);

        self::assertSame(['Rex'], $this->names());
        $query = (string) parse_url($this->client->getRequest()->getUri(), PHP_URL_QUERY);
        self::assertStringContainsString('type=dog', $query);
        self::assertStringContainsString('vaccination=yes', $query);
    }

    public function testResultsNearAPlaceAreSortedByDistance(): void
    {
        $this->client->request('GET', '/animal/search?place=Lyon&radiusKm=100');

        // Rex is in the centre of Lyon, Bella ~8 km away
        self::assertSame(['Rex', 'Bella'], $this->names(sorted: false));
        self::assertSelectorTextContains('[role="status"]', 'à moins de 100 km de Lyon');
    }

    public function testAnUnknownPlaceIsSaidAndIgnored(): void
    {
        $this->client->request('GET', '/animal/search?place=Nulle-part');

        self::assertSame(['Bella', 'Mina', 'Rex'], $this->names());
        self::assertSelectorTextContains('.alert-warning', 'Lieu « Nulle-part » introuvable');
    }

    public function testInvalidValuesAreIgnoredInsteadOfBreakingThePage(): void
    {
        $this->client->request('GET', '/animal/search?type=animal&sex=x&radiusKm=7&listing=foster');

        self::assertResponseIsSuccessful();
        // The bad criteria are dropped, the listing tab is kept.
        self::assertSame([], $this->names());
        $this->client->request('GET', '/animal/search?type=animal&sex=x');
        self::assertSame(['Bella', 'Mina', 'Rex'], $this->names());
    }

    public function testTabsAndPaginationKeepTheCriteria(): void
    {
        $crawler = $this->client->request('GET', '/animal/search?type=dog&pageSize=1');

        self::assertSame(['Bella'], $this->names(), 'newest first (same date: highest id)');
        $next = $crawler->filter('a.page-link[aria-label="Suivant"]')->attr('href');
        self::assertSame('/animal/search/2?type=dog&pageSize=1', $next);
        $this->client->request('GET', (string) $next);
        self::assertSame(['Rex'], $this->names());

        $tab = $crawler->filter('ul[aria-label="Type d\'annonce"] a')->reduce(fn ($a) => trim($a->text()) === "À l'adoption");
        self::assertSame('/animal/search?type=dog&pageSize=1&listing=adoption', $tab->attr('href'));
    }

    /** @return string[] */
    private function names(bool $sorted = true): array
    {
        $names = $this->client->getCrawler()->filter('.aaf-petcard__name')->each(fn ($n) => trim($n->text()));
        if ($sorted) {
            sort($names);
        }

        return $names;
    }

    private function place(Animal $animal, float $lat, float $lng): void
    {
        $point = new GeoPoint();
        $point->lat = $lat;
        $point->lng = $lng;
        $animal->setLocation($point);
    }

    private function setSize(Dog $dog, string $size): void
    {
        (fn () => $this->size = $size)->call($dog);
    }
}
