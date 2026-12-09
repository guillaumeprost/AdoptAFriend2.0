<?php

namespace App\Tests\Functional;

use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use App\Entity\Alert\AlertFrequency;
use App\Entity\Alert\SavedSearch;
use App\Entity\Animal\Animal;
use App\Entity\Animal\Cat;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;

/**
 * #37: saved searches, and the emails about new matching animals.
 */
final class SavedSearchTest extends DatabaseWebTestCase
{
    private User $user;
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->createUser('user');
        $this->owner = $this->createUser('owner');
        $this->em->flush();
    }

    public function testSaveTheCurrentSearch(): void
    {
        $this->client->loginUser($this->user);
        $crawler = $this->client->request('GET', '/animal/search?type=cat&sex=female&page=2&pageSize=5');
        $form = $crawler->selectButton('Créer l\'alerte')->form();
        $form['frequency'] = 'immediate';
        $this->client->submit($form);
        self::assertResponseRedirects('/alerts');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Alerte « Chats » créée');

        $search = $this->em->getRepository(SavedSearch::class)->findOneBy(['user' => $this->user]);
        self::assertInstanceOf(SavedSearch::class, $search);
        self::assertEquals(['type' => 'cat', 'sex' => 'female'], $search->criteria, 'criteria only, not the paging');
        self::assertSame(AlertFrequency::Immediate, $search->frequency);
        self::assertTrue($search->enabled);
    }

    public function testVisitorsAreInvitedToLogIn(): void
    {
        $crawler = $this->client->request('GET', '/animal/search');
        self::assertCount(0, $crawler->selectButton('Créer l\'alerte'));
        self::assertCount(1, $crawler->selectLink('Connecte-toi pour créer une alerte'));
        $this->client->request('GET', '/alerts');
        self::assertResponseRedirects('/login');
    }

    public function testManageMyAlerts(): void
    {
        $search = $this->savedSearch(['type' => 'dog'], 'Chiens');
        $this->client->loginUser($this->user);

        $crawler = $this->client->request('GET', '/alerts');
        $form = $crawler->filter('button[aria-label="Enregistrer l\'alerte Chiens"]')->form();
        $form['name'] = 'Mes toutous';
        $form['frequency'] = 'immediate';
        $enabled = $form['enabled'];
        self::assertInstanceOf(ChoiceFormField::class, $enabled);
        $enabled->untick();
        $this->client->submit($form);
        self::assertResponseRedirects('/alerts');

        $this->em->clear();
        $search = $this->em->find(SavedSearch::class, $search->id);
        self::assertSame('Mes toutous', $search?->name);
        self::assertSame(AlertFrequency::Immediate, $search->frequency);
        self::assertFalse($search->enabled);

        $crawler = $this->client->request('GET', '/alerts');
        $this->client->submit($crawler->filter('button[aria-label="Supprimer l\'alerte Mes toutous"]')->form());
        $this->em->clear();
        self::assertNull($this->em->find(SavedSearch::class, $search->id));
    }

    public function testSeeTheCriteriaOfMySearches(): void
    {
        $this->savedSearch(['type' => 'cat', 'sex' => 'female', 'goodWith' => ['children'], 'place' => 'Lyon', 'radiusKm' => '20'], 'Chattes');
        $this->client->loginUser($this->user);

        $this->client->request('GET', '/alerts');
        self::assertSelectorTextContains('h1', 'Mes recherches sauvegardées');
        foreach (['Espèce : Chat', 'Sexe : Femelle', "S'entend avec : Les enfants", 'Lieu : Lyon (20 km)'] as $criterion) {
            self::assertAnySelectorTextContains('[aria-label="Critères"] .badge', $criterion);
        }
    }

    public function testChangeTheCriteriaOfASearch(): void
    {
        $search = $this->savedSearch(['type' => 'dog'], 'Chiens', ago: '-1 day');
        $this->client->loginUser($this->user);

        $crawler = $this->client->request('GET', '/alerts');
        $this->client->click($crawler->selectLink('Modifier les critères')->link());
        self::assertSelectorTextContains('.alert-info', 'Tu modifies la recherche « Chiens »');

        // New filters: the search form keeps the search being edited.
        $crawler = $this->client->request('GET', '/animal/search?type=cat&sex=male&alert=' . $search->id);
        self::assertSame((string) $search->id, $crawler->filter('form[role="search"] input[name="alert"]')->attr('value'));
        $this->client->submit($crawler->selectButton('Mettre à jour « Chiens »')->form());
        self::assertResponseRedirects('/alerts');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Critères de « Chiens » mis à jour');

        $this->em->clear();
        $search = $this->em->find(SavedSearch::class, $search->id);
        self::assertEquals(['type' => 'cat', 'sex' => 'male'], $search?->criteria);
        self::assertSame('Chiens', $search->name, 'the name is kept');
        self::assertGreaterThan(new \DateTimeImmutable('-1 hour'), $search->checkedUntil, 'no backlog of the new criteria');
    }

    public function testCannotEditTheSearchOfSomeoneElse(): void
    {
        $search = $this->savedSearch(['type' => 'dog'], 'Chiens');
        $this->client->loginUser($this->owner);

        $this->client->request('GET', '/animal/search?type=cat&alert=' . $search->id);
        self::assertSelectorNotExists('.alert-info');
        self::assertSelectorTextNotContains('main', 'Mettre à jour');

        $this->client->request('POST', '/alerts/' . $search->id . '/criteria', ['_token' => 'x', 'criteria' => 'type=cat']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testOthersAlertsAreOutOfReach(): void
    {
        $search = $this->savedSearch(['type' => 'dog'], 'Chiens');
        $this->client->loginUser($this->owner);
        $crawler = $this->client->request('GET', '/alerts');
        self::assertSelectorTextNotContains('main', 'Chiens');

        $this->client->request('POST', '/alerts/' . $search->id . '/delete', ['_token' => 'x']);
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheAlertEmailsOnlyNewMatchingAnimals(): void
    {
        $this->createDog('Ancien', $this->owner);
        $this->em->flush();
        $dogs = $this->savedSearch(['type' => 'dog'], 'Chiens', AlertFrequency::Immediate, ago: '-1 hour');
        $this->savedSearch(['type' => 'dog'], 'Chiens chaque jour', AlertFrequency::Daily, ago: '-1 hour');
        $disabled = $this->savedSearch(['type' => 'dog'], 'Coupée', AlertFrequency::Immediate, ago: '-1 hour');
        $disabled->setEnabled(false);
        $this->backdate(Animal::class, 'Ancien', '-2 hours'); // published before the alert
        $this->createDog('Nouveau', $this->owner);
        $cat = new Cat();
        $cat->setName('Minou')->setSex('female')->setSterilized(true)->setDewormed(true)->setManager($this->owner)->setImages([]);
        $cat->setDescription('Un chat.');
        $this->em->persist($cat);
        $this->em->flush();
        $this->backdate(Animal::class, 'Nouveau', '-10 minutes');
        $this->backdate(Animal::class, 'Minou', '-10 minutes');

        $output = $this->runAlerts('immediate');
        self::assertStringContainsString('1 alert email(s) sent', $output);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame($this->user->email, $email->getTo()[0]->getAddress());
        self::assertEmailHeaderSame($email, 'Subject', '1 nouvel animal pour « Chiens »');
        self::assertEmailHtmlBodyContains($email, 'Nouveau');
        self::assertStringNotContainsString('Ancien', (string) $email->getHtmlBody());
        self::assertStringNotContainsString('Minou', (string) $email->getHtmlBody());
        self::assertTrue($email->getHeaders()->has('List-Unsubscribe'));

        // Next run: nothing new, nothing sent.
        self::assertStringContainsString('0 alert email(s) sent', $this->runAlerts('immediate'));

        // The unsubscribe link works logged out; a tampered one doesn't.
        preg_match('/href="([^"]+unsubscribe[^"]+)"/', (string) $email->getHtmlBody(), $match);
        $url = html_entity_decode($match[1]);
        $this->client->request('GET', preg_replace('/_hash=[^&]+/', '_hash=forged', $url));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('GET', $url);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Alerte désactivée');
        $this->em->clear();
        self::assertFalse($this->em->find(SavedSearch::class, $dogs->id)?->enabled);
    }

    /** @param array<string, string|list<string>> $criteria */
    private function savedSearch(array $criteria, string $name, AlertFrequency $frequency = AlertFrequency::Daily, string $ago = 'now'): SavedSearch
    {
        $search = new SavedSearch($this->user, $criteria);
        $search->name = $name;
        $search->frequency = $frequency;
        $this->em->persist($search);
        $this->em->flush();
        if ($ago !== 'now') {
            $this->em->getConnection()->executeStatement(
                'UPDATE SavedSearch SET createdAt = :at, checkedUntil = :at WHERE id = :id',
                ['at' => (new \DateTimeImmutable($ago))->format('Y-m-d H:i:s'), 'id' => $search->id],
            );
            $this->em->refresh($search);
        }

        return $search;
    }

    private function backdate(string $class, string $name, string $ago): void
    {
        $this->em->getConnection()->executeStatement(
            'UPDATE Animal SET createdAt = :at WHERE name = :name',
            ['at' => (new \DateTimeImmutable($ago))->format('Y-m-d H:i:s'), 'name' => $name],
        );
    }

    private function runAlerts(string $frequency): string
    {
        $application = new Application($this->client->getKernel());
        $tester = new CommandTester($application->find('app:alerts:send'));
        $tester->execute(['--frequency' => $frequency]);
        $tester->assertCommandIsSuccessful();
        $this->em->clear();

        return $tester->getDisplay();
    }
}
