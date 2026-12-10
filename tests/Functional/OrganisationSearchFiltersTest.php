<?php

namespace App\Tests\Functional;

use App\Entity\Animal\Animal;
use App\Entity\AssociationKind;
use App\Entity\CaredSpecies;

/**
 * #74: the associations search filters on what they do, combined with the other criteria.
 */
final class OrganisationSearchFiltersTest extends DatabaseWebTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $cats = $this->createOrganisation('Chats du Lac');
        $cats->kind = AssociationKind::FosterNetwork;
        $cats->setCaredSpecies([CaredSpecies::Cat, CaredSpecies::SmallPets]);
        $cats->offersFoster = true;
        $cats->openToMembers = false;

        $dogs = $this->createOrganisation('Refuge canin');
        $dogs->kind = AssociationKind::Shelter;
        $dogs->setCaredSpecies([CaredSpecies::Dog]);
        $dogs->offersFoster = false;
        $member = $this->createUser('member', $dogs);
        $this->createDog('Rex', $member, $dogs);

        $adoptedOnly = $this->createOrganisation('Tout adopté');
        $adoptedOnly->setCaredSpecies([CaredSpecies::Dog, CaredSpecies::Cat]);
        $other = $this->createUser('other', $adoptedOnly);
        $this->createDog('Médor', $other, $adoptedOnly)->setStatus(Animal::STATUS_ADOPTED);
        $this->em->flush();
    }

    public function testEachFilter(): void
    {
        self::assertSame(['Chats du Lac', 'Refuge canin', 'Tout adopté'], $this->names([]));
        self::assertSame(['Chats du Lac', 'Tout adopté'], $this->names(['species' => 'cat']));
        self::assertSame(['Chats du Lac'], $this->names(['species' => 'small_pets']));
        self::assertSame([], $this->names(['species' => 'horses']));
        self::assertSame(['Refuge canin'], $this->names(['kind' => 'shelter']));
        self::assertSame(['Chats du Lac', 'Tout adopté'], $this->names(['offersFoster' => '1']));
        self::assertSame(['Refuge canin'], $this->names(['hasAnimals' => '1']), 'adopted animals do not count');
        self::assertSame(['Refuge canin', 'Tout adopté'], $this->names(['recruiting' => '1']));
    }

    public function testFiltersCombineWithTheNameAndShowAsActive(): void
    {
        self::assertSame(['Tout adopté'], $this->names(['species' => 'dog', 'offersFoster' => '1']));
        self::assertSame([], $this->names(['name' => 'lac', 'kind' => 'shelter']));
        self::assertSelectorTextContains('details.aaf-search-filters[open] summary', 'actifs');

        $this->client->request('GET', '/organisation/search');
        self::assertSelectorExists('details.aaf-search-filters:not([open])');
        // An unknown value is ignored rather than failing.
        $this->client->request('GET', '/organisation/search', ['species' => 'dragons']);
        self::assertResponseIsSuccessful();
    }

    /**
     * @param array<string, string> $query
     *
     * @return list<string>
     */
    private function names(array $query): array
    {
        $crawler = $this->client->request('GET', '/organisation/search', $query);
        self::assertResponseIsSuccessful();
        $names = $crawler->filter('.aaf-orgcard__name')->each(fn ($node) => trim($node->text()));
        sort($names);

        return $names;
    }
}
