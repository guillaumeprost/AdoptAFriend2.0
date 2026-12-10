<?php

namespace App\Tests\Functional;

use App\Contract\AdoptionContract;
use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus as Step;
use App\Entity\AdoptionRequest\RequestKind;
use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\User;

/**
 * #44: the pre-filled adoption contract, as a PDF.
 */
final class AdoptionContractTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $member;
    private User $adopter;
    private Dog $rex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge des Collines');
        $this->shelter->setSignature('Merci pour Rex ! L\'équipe du refuge.');
        $this->member = $this->createUser('member', $this->shelter);
        $this->adopter = $this->createUser('adopter');
        $this->rex = $this->createDog('Rex', $this->member, $this->shelter);
        $this->rex->setPrice(150.0);
        $this->em->flush();
    }

    public function testTheContractIsPreFilled(): void
    {
        $request = $this->request([Step::Reviewing, Step::Accepted]);
        $request->questionnaire->phone = '06 12 34 56 78';

        $html = static::getContainer()->get(AdoptionContract::class)->html($request, new \DateTimeImmutable('2026-12-09'));

        foreach (['Contrat d\'adoption', 'Refuge des Collines', 'Adopter adopter', $this->adopter->email, '06 12 34 56 78',
            'Rex', 'Chien', 'Mâle', '150,00 €', 'L&#039;équipe du refuge', 'demande n° ' . $request->getId(), '09/12/2026'] as $expected) {
            self::assertStringContainsString($expected, $html);
        }
    }

    public function testTheContractShowsTheIdentification(): void
    {
        // #48
        $this->rex->identificationType = \App\Entity\Animal\IdentificationType::Chip;
        $this->rex->identificationNumber = '250268500012345';
        $request = $this->request([Step::Reviewing, Step::Accepted]);

        $html = static::getContainer()->get(AdoptionContract::class)->html($request);
        self::assertStringContainsString('Puce électronique 250268500012345', $html);
    }

    public function testTheAssociationAndTheAdopterDownloadIt(): void
    {
        $request = $this->request([Step::Reviewing, Step::Accepted]);

        foreach ([$this->member, $this->adopter] as $user) {
            $this->client->loginUser($user);
            $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
            $this->client->click($crawler->selectLink('Contrat d\'adoption (PDF)')->link());
            self::assertResponseIsSuccessful();
            self::assertResponseHeaderSame('Content-Type', 'application/pdf');
            self::assertStringContainsString('attachment; filename=contrat-adoption-rex-' . $request->getId() . '-v1.pdf', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
            self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
        }
    }

    public function testOnlyOnceAcceptedAndOnlyForThoseInvolved(): void
    {
        $open = $this->request([Step::Reviewing]);
        $accepted = $this->request([Step::Reviewing, Step::Accepted]);
        $stranger = $this->createUser('stranger');
        $this->em->flush();
        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/adoption-request/' . $open->getId());
        self::assertCount(0, $crawler->selectLink('Contrat d\'adoption (PDF)'));
        $this->client->request('GET', '/adoption-request/' . $open->getId() . '/contract');
        self::assertResponseStatusCodeSame(404);

        $this->client->loginUser($stranger);
        $this->client->request('GET', '/adoption-request/' . $accepted->getId() . '/contract');
        self::assertResponseStatusCodeSame(403);
    }

    public function testAFosterGetsAFosterAgreementAndAFosterFamilyThatAdoptsAContract(): void
    {
        // #122
        $this->rex->setForFoster(true);
        $milo = $this->createDog('Milo', $this->member, $this->shelter)->setForFoster(true);
        $this->em->flush();
        $offer = $this->request([Step::Reviewing], kind: RequestKind::Foster);
        $foster = $this->request([Step::Reviewing, Step::Fostering], kind: RequestKind::Foster);
        $adoptedByFoster = $this->request([Step::Reviewing, Step::Fostering, Step::Adopted], $milo, RequestKind::Foster);

        $this->client->loginUser($this->member);
        $this->client->request('GET', '/adoption-request/' . $offer->getId() . '/contract');
        self::assertResponseStatusCodeSame(404, 'no agreement before the foster starts');

        foreach ([$this->member, $this->adopter] as $user) {
            $this->client->loginUser($user);
            $crawler = $this->client->request('GET', '/adoption-request/' . $foster->getId());
            self::assertCount(0, $crawler->selectLink('Contrat d\'adoption (PDF)'));
            $this->client->click($crawler->selectLink('Convention d\'accueil (PDF)')->link());
            self::assertResponseHeaderSame('Content-Type', 'application/pdf');
            self::assertStringContainsString('filename=convention-accueil-rex-' . $foster->getId() . '-v1.pdf', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        }

        $html = static::getContainer()->get(AdoptionContract::class)->html($foster, new \DateTimeImmutable('2026-12-09'));
        foreach (['Convention de famille d\'accueil', 'Refuge des Collines', 'Adopter adopter', 'Rex', 'Début', 'le ' . (new \DateTimeImmutable('today'))->format('d/m/Y'),
            'Restituer l\'animal', 'frais vétérinaires', 'La famille d\'accueil'] as $expected) {
            self::assertStringContainsString($expected, $html);
        }
        self::assertStringNotContainsString('Frais d\'adoption', $html);
        self::assertSame('Convention d\'accueil', AdoptionContract::title($foster));

        $this->client->loginUser($this->member);

        $crawler = $this->client->request('GET', '/adoption-request/' . $adoptedByFoster->getId());
        $this->client->click($crawler->selectLink('Contrat d\'adoption (PDF)')->link());
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
    }

    public function testAPrivateOwnerIsTheGiver(): void
    {
        $owner = $this->createUser('owner');
        $dog = $this->createDog('Médor', $owner);
        $this->em->flush();
        $request = $this->request([Step::Reviewing, Step::Accepted], $dog);

        $html = static::getContainer()->get(AdoptionContract::class)->html($request);
        self::assertStringContainsString('Particulier', $html);
        self::assertStringContainsString('Owner owner', $html);
        self::assertSame('contrat-adoption-medor-' . $request->getId() . '.pdf', AdoptionContract::filename($request));
    }

    /** @param list<Step> $steps */
    private function request(array $steps, ?Dog $dog = null, RequestKind $kind = RequestKind::Adoption): AdoptionRequest
    {
        $dog ??= $this->rex;
        $request = (new AdoptionRequest())->setAdopter($this->adopter)->setKind($kind);
        $request->setDescription('Bonjour');
        $dog->addAdoptionRequest($request);
        $request->moveTo(Step::New, $this->adopter);
        foreach ($steps as $step) {
            $request->moveTo($step, $this->member);
        }
        $this->em->persist($request);
        $this->em->flush();

        return $request;
    }
}
