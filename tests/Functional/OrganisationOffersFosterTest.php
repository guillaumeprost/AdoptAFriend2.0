<?php

namespace App\Tests\Functional;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus as Step;
use App\Entity\AdoptionRequest\RequestKind;
use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\User;

/**
 * #125: an association that does not place animals in foster families turns fostering off.
 */
final class OrganisationOffersFosterTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $admin;
    private Dog $dog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge des Tilleuls');
        $this->admin = $this->createUser('admin', $this->shelter);
        $this->dog = $this->createDog('Rex', $this->admin, $this->shelter);
        $this->dog->setForFoster(true);
        $this->em->flush();
    }

    public function testFosteringIsOnByDefault(): void
    {
        self::assertTrue((new Organisation())->offersFoster);
        self::assertTrue($this->dog->isForFoster());

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());
        self::assertAnySelectorTextContains('.aaf-panel__title', 'Familles d\'accueil');
        self::assertNotNull($crawler->filter('input[name="organisation[offersFoster]"]')->attr('checked'));
    }

    public function testTurningItOffHidesFosteringForItsAnimals(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $form['organisation[offersFoster]']->untick();
        $this->client->submit($form);
        self::assertResponseRedirects();

        $this->em->clear();
        $shelter = $this->em->find(Organisation::class, $this->shelter->getId());
        self::assertFalse($shelter?->offersFoster);

        // No foster box on the listing forms.
        $this->client->request('GET', '/animal/update/' . $this->dog->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('input[name="dog[forFoster]"]');
        self::assertSelectorExists('input[name="dog[forAdoption]"]');
        $this->client->request('GET', '/animal/create/dog');
        self::assertSelectorNotExists('input[name="dog[forFoster]"]');

        // No foster call to action, badge, search result or request.
        $this->client->request('GET', '/animal/display/' . $this->dog->getId());
        self::assertSelectorTextNotContains('main', 'Proposer un accueil');
        self::assertSelectorNotExists('a[href*="kind=foster"]');
        $crawler = $this->client->request('GET', '/animal/search?listing=foster');
        self::assertNotContains('Rex', $crawler->filter('.aaf-petcard__name')->each(fn ($n) => trim($n->text())));
        $crawler = $this->client->request('GET', '/animal/search');
        self::assertStringNotContainsString('Famille d\'accueil', $crawler->filter('.aaf-petcard')->text(''));

        $visitor = $this->createUser('visitor');
        $this->em->flush();
        $this->client->loginUser($visitor);
        // A foster offer falls back to the adoption form (the dog is also up for adoption).
        $this->client->request('GET', '/adoption-request/create/' . $this->dog->getId() . '?kind=foster');
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[name*="fosterDuration"]');
    }

    public function testAFosterInProgressGoesOn(): void
    {
        $family = $this->createUser('family');
        $request = (new AdoptionRequest())->setKind(RequestKind::Foster)->setAdopter($family);
        $request->setDescription('Bonjour');
        $this->dog->addAdoptionRequest($request);
        $request->moveTo(Step::New, $family);
        $request->moveTo(Step::Fostering, $this->admin);
        $this->em->persist($request);
        $this->shelter->offersFoster = false;
        $this->em->flush();

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertResponseIsSuccessful();
        self::assertCount(1, $crawler->filter('input[name="adoption_request_move[to]"][value="foster_ended"]'), 'the foster can still be ended');
    }
}
