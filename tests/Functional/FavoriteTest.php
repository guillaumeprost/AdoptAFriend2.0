<?php

namespace App\Tests\Functional;

use App\Entity\Animal\Animal;
use App\Entity\Animal\Dog;
use App\Entity\Favorite;
use App\Entity\User;

final class FavoriteTest extends DatabaseWebTestCase
{
    private User $owner;
    private User $fan;
    private Dog $rex;
    private Dog $medor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->createUser('owner');
        $this->fan = $this->createUser('fan');
        $this->rex = $this->createDog('Rex', $this->owner);
        $this->medor = $this->createDog('Medor', $this->owner);
        $this->em->flush();
    }

    // --- Visitors ----------------------------------------------------------

    public function testAnonymousToggleIsSentToLogin(): void
    {
        $this->client->request('POST', '/favorite/' . $this->rex->getId() . '/toggle');

        self::assertResponseRedirects('/login');
    }

    public function testAnonymousCardsHaveAHeartThatLeadsToLogin(): void
    {
        $crawler = $this->client->request('GET', '/animal/search');

        $heart = $crawler->filter('.aaf-petcard__fav')->first();
        self::assertSame('/login', $heart->attr('data-favorite-login-url-value'));
        self::assertNull($heart->attr('data-favorite-url-value'));
    }

    public function testFavoritesPageRequiresLogin(): void
    {
        $this->client->request('GET', '/user/favorites');

        self::assertResponseRedirects('/login');
    }

    // --- Toggling ----------------------------------------------------------

    public function testToggleFromTheAnimalPageAddsThenRemoves(): void
    {
        $this->client->loginUser($this->fan);
        $url = '/animal/display/' . $this->rex->getId();

        $crawler = $this->client->request('GET', $url);
        $this->client->submit($crawler->selectButton('Ajouter à mes favoris')->form(), [], ['HTTP_REFERER' => 'http://localhost' . $url]);
        self::assertResponseRedirects('http://localhost' . $url);
        self::assertTrue($this->isFavorite($this->fan, $this->rex));

        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('body', 'Rex a été ajouté à tes favoris');

        $this->client->submit($crawler->selectButton('Retirer de mes favoris')->form());
        self::assertFalse($this->isFavorite($this->fan, $this->rex));
    }

    public function testCardHeartTogglesWithJson(): void
    {
        $this->client->loginUser($this->fan);
        $heart = $this->heartOf('Rex');
        self::assertSame('false', $heart->attr('aria-pressed'));

        $this->client->request('POST', $heart->attr('data-favorite-url-value'), [
            '_token' => $heart->attr('data-favorite-token-value'),
        ], [], ['HTTP_ACCEPT' => 'application/json']);

        self::assertResponseIsSuccessful();
        self::assertJsonStringEqualsJsonString('{"favorite":true}', $this->client->getResponse()->getContent());
        // The card now renders as active.
        self::assertSame('true', $this->heartOf('Rex')->attr('aria-pressed'));
        self::assertSame('false', $this->heartOf('Medor')->attr('aria-pressed'));
    }

    public function testToggleRequiresAValidCsrfToken(): void
    {
        $this->client->loginUser($this->fan);
        $this->client->request('POST', '/favorite/' . $this->rex->getId() . '/toggle', ['_token' => 'nope']);

        self::assertResponseStatusCodeSame(403);
        self::assertFalse($this->isFavorite($this->fan, $this->rex));
    }

    public function testToggleRefusesGet(): void
    {
        $this->client->loginUser($this->fan);
        $this->client->request('GET', '/favorite/' . $this->rex->getId() . '/toggle');

        self::assertResponseStatusCodeSame(405);
    }

    public function testCannotFavoriteADeletedAnimal(): void
    {
        $this->client->loginUser($this->fan);
        $token = $this->heartOf('Rex')->attr('data-favorite-token-value');
        $this->rex->softDelete();
        $this->em->flush();

        $this->client->request('POST', '/favorite/' . $this->rex->getId() . '/toggle', ['_token' => $token]);

        self::assertResponseStatusCodeSame(404);
    }

    // --- "Mes favoris" -----------------------------------------------------

    public function testFavoritesPageListsMyFavoritesNewestFirst(): void
    {
        $this->favorite($this->fan, $this->rex, '-2 days');
        $this->favorite($this->fan, $this->medor, '-1 day');
        $this->favorite($this->owner, $this->rex, 'now'); // someone else's favorite

        $this->client->loginUser($this->fan);

        self::assertSame(['Medor', 'Rex'], $this->namesOn('/user/favorites'));
    }

    public function testFavoritesPageHidesDeletedAnimalsButKeepsAdoptedOnes(): void
    {
        $this->favorite($this->fan, $this->rex, '-2 days');
        $this->favorite($this->fan, $this->medor, '-1 day');
        $this->rex->setStatus(Animal::STATUS_ADOPTED);
        $this->medor->softDelete();
        $this->em->flush();

        $this->client->loginUser($this->fan);

        self::assertSame(['Rex'], $this->namesOn('/user/favorites'));
        self::assertSelectorTextContains('.aaf-petcard', 'Adopté');
    }

    public function testEmptyFavoritesPage(): void
    {
        $this->client->loginUser($this->fan);
        $this->client->request('GET', '/user/favorites');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Pas encore de favoris');
    }

    // --- Helpers -----------------------------------------------------------

    private function heartOf(string $name): \Symfony\Component\DomCrawler\Crawler
    {
        $card = $this->client->request('GET', '/animal/search')->filter('.aaf-petcard')->reduce(
            fn ($card) => trim($card->filter('.aaf-petcard__name')->text()) === $name
        );
        self::assertCount(1, $card, $name);

        return $card->filter('.aaf-petcard__fav');
    }

    /** @return string[] */
    private function namesOn(string $url): array
    {
        $crawler = $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();

        return $crawler->filter('.aaf-petcard__name')->each(fn ($n) => trim($n->text()));
    }

    private function favorite(User $user, Animal $animal, string $when): void
    {
        $favorite = new Favorite($user, $animal);
        $this->em->persist($favorite);
        $this->em->flush();
        $favorite->setCreatedAt(new \DateTime($when));
        $this->em->flush();
    }

    private function isFavorite(User $user, Animal $animal): bool
    {
        $this->em->clear();

        return $this->em->getRepository(Favorite::class)->count(['user' => $user->getId(), 'animal' => $animal->getId()]) === 1;
    }
}
