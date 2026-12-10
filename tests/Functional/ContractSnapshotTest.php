<?php

namespace App\Tests\Functional;

use App\Contract\AdoptionContract;
use App\Contract\ContractArchive;
use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus as Step;
use App\Entity\AdoptionRequest\ContractSnapshot;
use App\Entity\AdoptionRequest\IdentityDocument;
use App\Entity\Animal\Animal;
use App\Entity\Animal\Dog;
use App\Entity\Notification\Notification;
use App\Entity\Organisation;
use App\Entity\User;
use App\Entity\ValueObject\Address;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * #133: the contract is frozen and versioned, the adopter agrees online, and the missing details are filled.
 */
final class ContractSnapshotTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $member;
    private User $adopter;
    private Dog $rex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge des Collines');
        $address = new Address();
        $address->city = 'Lyon';
        $this->shelter->setAddress($address);
        $this->member = $this->createUser('member', $this->shelter);
        $this->adopter = $this->createUser('adopter');
        $this->rex = $this->createDog('Rex', $this->member, $this->shelter);
        $this->em->flush();
    }

    public function testAcceptingFreezesTheContractAndItIsServedUnchanged(): void
    {
        $request = $this->accepted();
        $contracts = $this->contracts($request);
        self::assertCount(1, $contracts);
        self::assertSame([1, 'Contrat d\'adoption', Step::Accepted], [$contracts[0]->version, $contracts[0]->title, $contracts[0]->step]);

        $first = $this->download($request);
        // The animal changes afterwards: the frozen document does not.
        $this->em->find(Animal::class, $this->rex->getId())?->setName('Rex le Grand');
        $this->em->flush();
        self::assertSame($first, $this->download($request));
        self::assertSame($contracts[0]->sha256, hash('sha256', $first));

        // A stored file that was altered is refused.
        $archive = static::getContainer()->get(ContractArchive::class);
        $path = static::getContainer()->getParameter('app.contract_dir') . $contracts[0]->path();
        file_put_contents($path, $first . 'x');
        $this->expectException(\RuntimeException::class);
        $archive->content($this->contracts($request)[0]);
    }

    public function testTheAdopterGivesTheirAddressThenAgreesToTheLatestVersion(): void
    {
        $request = $this->accepted();
        $this->client->loginUser($this->adopter);
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertSelectorTextContains('section[aria-labelledby="contract-title"]', 'En attente de ton accord');
        self::assertCount(0, $crawler->selectButton('Je m\'engage'), 'the address comes first');

        $this->client->submit($crawler->selectButton('Enregistrer mon adresse')->form([
            'line1' => '12 rue des Lilas', 'postalCode' => '69003', 'city' => 'Lyon',
        ]));
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'la version 2 du contrat la contient');
        $html = static::getContainer()->get(AdoptionContract::class)->html($this->reload($request));
        self::assertStringContainsString('12 rue des Lilas, 69003 Lyon', $html);
        self::assertStringContainsString('Fait en deux exemplaires, le ' . date('d/m/Y') . ' à Lyon.', $html);

        // Agreeing to an older version than the latest is refused.
        $token = (string) $crawler->filter('form[action$="/contract/agree"] input[name="_token"]')->attr('value');
        $this->client->request('POST', '/adoption-request/' . $request->getId() . '/contract/agree', ['_token' => $token, 'version' => 1, 'commitment' => 1]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Le contrat a changé');

        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        $form = $crawler->selectButton('Je m\'engage')->form();
        $field = $form['commitment'];
        self::assertInstanceOf(ChoiceFormField::class, $field);
        $field->tick();
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Ton accord sur la version 2 est enregistré');
        self::assertSelectorTextContains('section[aria-labelledby="contract-title"]', 'Acceptée en ligne');

        $contracts = $this->contracts($request);
        self::assertNull($contracts[0]->agreedAt);
        self::assertNotNull($contracts[1]->agreedAt);
        self::assertSame('127.0.0.1', $contracts[1]->agreedFromIp);
        $titles = array_map(fn (Notification $n) => $n->title, $this->em->getRepository(Notification::class)->findBy(['recipient' => $this->member->getId()]));
        self::assertContains('Adopter adopter a accepté contrat d\'adoption de Rex', $titles);
    }

    public function testTheAssociationNotesTheIdentityDocumentAndRegenerates(): void
    {
        $request = $this->accepted();
        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertSelectorTextContains('section[aria-labelledby="contract-title"]', 'L\'adoptant n\'a pas encore indiqué son adresse');
        self::assertCount(0, $crawler->selectButton('Enregistrer mon adresse'));
        $this->client->submit($crawler->filter('form[action$="/contract/identity"]')->form(['document' => IdentityDocument::Passport->value]));
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Pièce d\'identité notée (Passeport) : version 2');
        $html = static::getContainer()->get(AdoptionContract::class)->html($this->reload($request));
        self::assertStringContainsString('Passeport, présentée à l\'association le ' . date('d/m/Y'), $html);
        self::assertStringNotContainsString('n°</td>', $html);

        $this->client->submit($crawler->selectButton('Générer une nouvelle version')->form());
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Version 3 du contrat générée');
        self::assertSelectorTextContains('section[aria-labelledby="contract-title"] details', 'Versions précédentes (2)');

        $this->client->click($crawler->selectLink('Contrat d\'adoption, version 1')->link());
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');
        self::assertStringContainsString('-v1.pdf', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
    }

    public function testEachSideOnlyDoesItsOwnPart(): void
    {
        $request = $this->accepted();
        $id = $request->getId();

        $this->client->loginUser($this->adopter);
        $crawler = $this->client->request('GET', '/adoption-request/' . $id);
        $token = (string) $crawler->filter('form[action$="/contract/address"] input[name="_token"]')->attr('value');
        $this->client->request('POST', '/adoption-request/' . $id . '/contract/identity', ['_token' => $token, 'document' => 'passport']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/adoption-request/' . $id . '/contract/refresh', ['_token' => $token]);
        self::assertResponseStatusCodeSame(403);

        $this->client->loginUser($this->member);
        $this->client->request('POST', '/adoption-request/' . $id . '/contract/agree', ['_token' => $token, 'version' => 1, 'commitment' => 1]);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Seul l\'adoptant peut faire cela');

        $stranger = $this->createUser('stranger');
        $this->em->flush();
        $this->client->loginUser($stranger);
        $this->client->request('GET', '/adoption-request/' . $id . '/contract/v1');
        self::assertResponseStatusCodeSame(403);
    }

    public function testNoContractBeforeTheRequestIsAccepted(): void
    {
        $request = $this->request([Step::Reviewing]);
        self::assertCount(0, $this->contracts($request));
        $this->client->loginUser($this->member);
        $this->client->request('GET', '/adoption-request/' . $request->getId());
        self::assertSelectorNotExists('#contract-title');
        $this->client->request('GET', '/adoption-request/' . $request->getId() . '/contract');
        self::assertResponseStatusCodeSame(404);
    }

    private function accepted(): AdoptionRequest
    {
        $request = $this->request([Step::Reviewing]);
        $this->client->loginUser($this->member);
        $crawler = $this->client->request('GET', '/adoption-request/' . $request->getId());
        $form = $crawler->filter('form[action="/adoption-request/' . $request->getId() . '/move"]')->form();
        $field = $form['adoption_request_move[to]'];
        self::assertInstanceOf(ChoiceFormField::class, $field);
        $field->select(Step::Accepted->value);
        $this->client->submit($form);
        self::assertResponseRedirects('/adoption-request/' . $request->getId());

        return $this->reload($request);
    }

    /** @param list<Step> $then */
    private function request(array $then = []): AdoptionRequest
    {
        $request = (new AdoptionRequest())->setAdopter($this->adopter);
        $request->setDescription('Bonjour');
        $this->rex->addAdoptionRequest($request);
        $request->moveTo(Step::New, $this->adopter);
        foreach ($then as $step) {
            $request->moveTo($step, $this->member);
        }
        $this->em->persist($request);
        $this->em->flush();

        return $request;
    }

    private function download(AdoptionRequest $request): string
    {
        $this->client->loginUser($this->adopter);
        $this->client->request('GET', '/adoption-request/' . $request->getId() . '/contract');
        self::assertResponseHeaderSame('Content-Type', 'application/pdf');

        return (string) $this->client->getResponse()->getContent();
    }

    /** @return list<ContractSnapshot> */
    private function contracts(AdoptionRequest $request): array
    {
        $this->em->clear();

        return $this->em->getRepository(ContractSnapshot::class)->findBy(['adoptionRequest' => $request->getId()], ['version' => 'ASC']);
    }

    private function reload(AdoptionRequest $request): AdoptionRequest
    {
        $this->em->clear();
        $reloaded = $this->em->find(AdoptionRequest::class, $request->getId());
        self::assertInstanceOf(AdoptionRequest::class, $reloaded);

        return $reloaded;
    }
}
