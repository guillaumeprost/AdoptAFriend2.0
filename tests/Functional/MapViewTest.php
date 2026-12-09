<?php

namespace App\Tests\Functional;

use App\Entity\Animal\Dog;
use App\Entity\User;
use App\Entity\ValueObject\GeoPoint;

/**
 * #38: the map of the search results, fed by a GeoJSON endpoint.
 */
final class MapViewTest extends DatabaseWebTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createUser('owner');
        $this->located('Lyonnais', 45.76, 4.83);
        $this->located('Parisien', 48.86, 2.35);
        $this->createDog('Nulle part', $this->owner); // no coordinates
        $this->em->flush();
    }

    public function testTheGeoJsonFollowsTheFilters(): void
    {
        $data = $this->geoJson('');
        self::assertSame('FeatureCollection', $data['type']);
        self::assertSame(['Lyonnais', 'Parisien'], $this->names($data), 'animals without coordinates are left out');
        $feature = array_values(array_filter($data['features'], fn (array $f) => $f['properties']['name'] === 'Lyonnais'))[0];
        self::assertSame('Point', $feature['geometry']['type']);
        self::assertSame([4.83, 45.76], $feature['geometry']['coordinates'], 'GeoJSON order: lng, lat');
        self::assertSame('Chien', $feature['properties']['species']);
        self::assertStringEndsWith('/animal/display/' . $feature['properties']['id'], $feature['properties']['url']);
        self::assertNull($data['center']);

        self::assertSame(['Parisien'], $this->names($this->geoJson('?name=pari')));
        self::assertSame([], $this->names($this->geoJson('?type=cat')));

        // Around a place (FakeNominatim knows Lyon): centered on it, with the radius.
        $data = $this->geoJson('?place=Lyon&radiusKm=50');
        self::assertSame(['Lyonnais'], $this->names($data));
        self::assertSame(50, $data['center']['radiusKm']);
    }

    public function testTheToggleKeepsTheCriteria(): void
    {
        $crawler = $this->client->request('GET', '/animal/search?type=dog&name=lyon');
        self::assertSelectorTextContains('nav[aria-label="Affichage"] [aria-current="page"]', 'Liste');
        $map = $crawler->filter('nav[aria-label="Affichage"]')->selectLink('Carte')->link()->getUri();
        self::assertStringContainsString('view=map', $map);
        self::assertStringContainsString('type=dog', $map);

        $crawler = $this->client->request('GET', $map);
        self::assertSelectorExists('[data-controller="animal-map"]');
        self::assertSelectorNotExists('.aaf-petcard');
        $url = (string) $crawler->filter('[data-controller="animal-map"]')->attr('data-animal-map-url-value');
        self::assertStringContainsString('/animal/search.geojson?', $url);
        self::assertStringContainsString('name=lyon', $url);
        self::assertStringNotContainsString('view=', $url);
        self::assertSelectorExists('form[role="search"] input[name="view"][value="map"]', 'searching again stays on the map');
    }

    private function located(string $name, float $lat, float $lng): void
    {
        $dog = $this->createDog($name, $this->owner);
        $point = new GeoPoint();
        $point->lat = $lat;
        $point->lng = $lng;
        $dog->setLocation($point);
    }

    /** @return array<string, mixed> */
    private function geoJson(string $query): array
    {
        $this->client->request('GET', '/animal/search.geojson' . $query);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'application/geo+json');

        return json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<string>
     */
    private function names(array $data): array
    {
        $names = array_map(fn (array $f) => $f['properties']['name'], $data['features']);
        sort($names);

        return $names;
    }
}
