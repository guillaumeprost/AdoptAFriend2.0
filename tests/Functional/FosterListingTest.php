<?php

namespace App\Tests\Functional;

use App\Entity\Animal\Animal;
use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\User;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * Animals can look for an adoptive family, a foster family, or both.
 */
final class FosterListingTest extends DatabaseWebTestCase
{
    private User $manager;
    private Organisation $shelter;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shelter = $this->createOrganisation('Refuge test');
        $this->manager = $this->createUser('manager', $this->shelter);

        $this->listed('Adopto', adoption: true, foster: false);
        $this->listed('Fostero', adoption: false, foster: true);
        $this->listed('Bothy', adoption: true, foster: true);
        $this->listed('Gone', adoption: true, foster: true)->setStatus(Animal::STATUS_ADOPTED);
        $this->listed('Removed', adoption: true, foster: true)->softDelete();

        $this->em->flush();
    }

    public function testAllTabListsEveryAvailableAnimal(): void
    {
        self::assertSame(['Adopto', 'Bothy', 'Fostero'], $this->namesOn('/animal/search'));
    }

    public function testAdoptionTab(): void
    {
        self::assertSame(['Adopto', 'Bothy'], $this->namesOn('/animal/search?listing=adoption'));
    }

    public function testFosterTab(): void
    {
        self::assertSame(['Bothy', 'Fostero'], $this->namesOn('/animal/search?listing=foster'));
    }

    public function testUnknownListingIsIgnored(): void
    {
        self::assertSame(['Adopto', 'Bothy', 'Fostero'], $this->namesOn('/animal/search?listing=nope'));
    }

    public function testFilterHappensInTheQuerySoPaginationIsRight(): void
    {
        // 2 foster animals, 1 per page => 2 pages, and page 2 holds the second one.
        $crawler = $this->client->request('GET', '/animal/search/2?listing=foster&pageSize=1');

        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('.aaf-petcard__name'));
        // Pagination links keep the tab and the other criteria (page 1 is the route default, so it has no /1).
        $pageLinks = $crawler->filter('a.page-link')->each(fn ($a) => $a->attr('href'));
        self::assertContains('/animal/search?listing=foster&pageSize=1', $pageLinks);
        self::assertNotContains('/animal/search', $pageLinks);
    }

    public function testCardShowsBothBadges(): void
    {
        $crawler = $this->client->request('GET', '/animal/search?listing=foster');

        $bothyCard = $crawler->filter('.aaf-petcard')->reduce(
            fn ($card) => trim($card->filter('.aaf-petcard__name')->text()) === 'Bothy'
        );
        $badges = $bothyCard->filter('.aaf-badge')->each(fn ($badge) => trim($badge->text()));

        self::assertSame(['Disponible', "Famille d'accueil"], $badges);
    }

    public function testAnimalPageShowsOtherAvailableAnimalsOfTheOrganisation(): void
    {
        $adopto = $this->em->getRepository(Dog::class)->findOneBy(['name' => 'Adopto']);
        $crawler = $this->client->request('GET', '/animal/display/' . $adopto->getId());

        self::assertResponseIsSuccessful();
        $others = $crawler->filter('section[aria-labelledby="other-animals-title"] .aaf-petcard__name')
            ->each(fn ($n) => trim($n->text()));
        sort($others);
        // Not itself, not the adopted one, not the deleted one.
        self::assertSame(['Bothy', 'Fostero'], $others);
    }

    public function testAnAnimalMustLookForAtLeastOneKindOfFamily(): void
    {
        $this->client->loginUser($this->manager);
        $crawler = $this->client->request('GET', '/animal/create/dog');
        $form = $crawler->filter('form[name="dog"]')->form();
        $form['dog[name]'] = 'Nobody';
        foreach (['dog[forAdoption]', 'dog[forFoster]'] as $checkbox) {
            $field = $form[$checkbox];
            self::assertInstanceOf(ChoiceFormField::class, $field);
            $field->untick();
        }

        $this->client->submit($form);

        self::assertResponseStatusCodeSame(422); // re-rendered with errors, not redirected
        self::assertSelectorTextContains('body', "Indiquez si l'animal cherche une famille adoptive");
        self::assertNull($this->em->getRepository(Dog::class)->findOneBy(['name' => 'Nobody']));
    }

    /** @return string[] sorted pet names shown on the page */
    private function namesOn(string $url): array
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        $names = $crawler->filter('.aaf-petcard__name')->each(fn ($n) => trim($n->text()));
        sort($names);

        return $names;
    }

    private function listed(string $name, bool $adoption, bool $foster): Dog
    {
        $dog = $this->createDog($name, $this->manager, $this->shelter);
        $dog->setForAdoption($adoption)->setForFoster($foster);

        return $dog;
    }
}
