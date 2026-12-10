<?php

namespace App\Tests\Functional;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus as Step;
use App\Entity\AdoptionRequest\Questionnaire\FosterDuration;
use App\Entity\AdoptionRequest\RequestKind;
use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\User;

/**
 * #120: the association follows its fosters, the foster family has its own space.
 */
final class FosterTrackingTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $member;
    private User $fosterer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge des Collines');
        $this->member = $this->createUser('member', $this->shelter);
        $this->fosterer = $this->createUser('fosterer');
        $this->em->flush();
    }

    public function testTheAssociationSeesWhoHostsWhatSinceWhen(): void
    {
        $rex = $this->fosterDog('Rex');
        $fostering = $this->request($this->fosterer, $rex, RequestKind::Foster, [Step::Reviewing, Step::Fostering], '06 12 34 56 78');
        $mina = $this->fosterDog('Mina');
        $this->request($this->createUser('candidate'), $mina, RequestKind::Foster, [Step::Reviewing]);
        $this->request($this->createUser('adopter'), $mina, RequestKind::Adoption);
        $ended = $this->fosterDog('Oscar');
        $this->request($this->createUser('past'), $ended, RequestKind::Foster, [Step::Reviewing, Step::Fostering, Step::FosterEnded]);
        $other = $this->createOrganisation('Ailleurs');
        $elsewhere = $this->createDog('Ailleurs', $this->createUser('stranger', $other), $other);
        $elsewhere->setForFoster(true);
        $this->request($this->createUser('foreign'), $elsewhere, RequestKind::Foster, [Step::Reviewing, Step::Fostering]);

        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/adoption-request/fosters');
        self::assertResponseIsSuccessful();

        $current = $crawler->filter('section[aria-labelledby="current-title"] tbody tr');
        self::assertCount(1, $current, 'one foster in progress for this association');
        $row = $current->text();
        self::assertStringContainsString('Rex', $row);
        self::assertStringContainsString('Fosterer fosterer', $row);
        self::assertStringContainsString($this->fosterer->email, $row);
        self::assertStringContainsString('06 12 34 56 78', $row);
        self::assertStringContainsString((new \DateTimeImmutable('today'))->format('d/m/Y'), $row);
        self::assertStringContainsString('1 à 3 mois', $row);
        self::assertSame('/adoption-request/' . $fostering->getId(), $current->filter('a[aria-label="Ouvrir l\'accueil de Rex"]')->attr('href'));

        $upcoming = $crawler->filter('section[aria-labelledby="upcoming-title"] tbody tr');
        self::assertCount(1, $upcoming, 'the foster offer being reviewed, not the adoption nor the ended foster');
        self::assertStringContainsString('Mina', $upcoming->text());
        self::assertStringContainsString('En étude', $upcoming->text());
    }

    public function testTheFosterFamilyHasItsOwnSpace(): void
    {
        $rex = $this->fosterDog('Rex');
        $this->request($this->fosterer, $rex, RequestKind::Foster, [Step::Reviewing, Step::Fostering]);
        $mina = $this->fosterDog('Mina');
        $this->request($this->fosterer, $mina, RequestKind::Foster);
        $this->request($this->fosterer, $this->fosterDog('Bella'), RequestKind::Adoption);

        $this->client->loginUser($this->fosterer);
        $crawler = $this->client->request('GET', '/adoption-request/my-fosters');
        self::assertResponseIsSuccessful();
        $cards = $crawler->filter('article');
        self::assertSame(['Accueil de Rex', 'Accueil de Mina'], $cards->each(fn ($card) => $card->attr('aria-label')), 'in progress first, no adoption');
        self::assertStringContainsString('Refuge des Collines', $cards->first()->text());
        self::assertCount(1, $cards->first()->selectLink('Signaler un problème ou demander le retour'));
        self::assertStringEndsWith('#messages', (string) $cards->first()->selectLink('Signaler un problème ou demander le retour')->attr('href'));
        self::assertCount(0, $cards->eq(1)->selectLink('Signaler un problème ou demander le retour'));

        $crawler = $this->client->request('GET', '/adoption-request/list');
        self::assertCount(1, $crawler->filter('main a[href="/adoption-request/my-fosters"], .aaf-page a[href="/adoption-request/my-fosters"]'));
    }

    private function fosterDog(string $name): Dog
    {
        $dog = $this->createDog($name, $this->member, $this->shelter);
        $dog->setForFoster(true);

        return $dog;
    }

    /** @param list<Step> $then */
    private function request(User $person, Dog $dog, RequestKind $kind, array $then = [], ?string $phone = null): AdoptionRequest
    {
        $request = (new AdoptionRequest())->setKind($kind)->setAdopter($person);
        $request->setDescription('Bonjour');
        $request->questionnaire->fosterDuration = $kind === RequestKind::Foster ? FosterDuration::Months : null;
        $request->questionnaire->phone = $phone;
        $dog->addAdoptionRequest($request);
        $request->moveTo(Step::New, $person);
        foreach ($then as $step) {
            $request->moveTo($step, $this->member);
        }
        $this->em->persist($request);
        $this->em->flush();

        return $request;
    }
}
