<?php

namespace App\Tests\Functional;

use App\Entity\Organisation;
use App\Entity\OrganisationRole;
use App\Entity\User;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * #126: the guided creation of an association, step by step.
 */
final class OrganisationOnboardingTest extends DatabaseWebTestCase
{
    public function testAFounderIsGuidedThroughTheSteps(): void
    {
        $founder = $this->createUser('founder');
        $this->em->flush();
        $this->client->loginUser($founder);

        // 1. Identity: the association is created right away.
        $crawler = $this->client->request('GET', '/organisation/create');
        self::assertSelectorTextContains('h1', 'Identité');
        self::assertSelectorTextContains('.aaf-eyebrow', 'étape 1 sur 8');
        self::assertCount(0, $crawler->filter('input[name="organisation[addressLine1]"]'), 'one step at a time');
        $form = $crawler->selectButton('Créer mon association')->form();
        $form['organisation[name]'] = 'Les Pattes Unies';
        $form['organisation[description]'] = 'Une association.';
        $this->client->submit($form);
        self::assertResponseRedirects('/organisation/bienvenue/adresse');
        $organisation = $this->em->getRepository(Organisation::class)->findOneBy(['name' => 'Les Pattes Unies']);
        self::assertNotNull($organisation);

        // 2. Address, saved.
        $crawler = $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Localisation');
        self::assertSelectorExists('[aria-current="step"]');
        $form = $crawler->selectButton('Enregistrer et continuer')->form();
        $form['organisation[postalCode]'] = '69002';
        $form['organisation[city]'] = 'Lyon';
        $this->client->submit($form);
        self::assertResponseRedirects('/organisation/bienvenue/apparence');

        // 3. Skipped.
        $crawler = $this->client->followRedirect();
        $this->client->click($crawler->selectLink('Passer cette étape')->link());
        self::assertSelectorTextContains('h1', 'Adoption et accueil');

        // 5. Membership closed.
        $crawler = $this->client->request('GET', '/organisation/bienvenue/adhesion');
        $form = $crawler->selectButton('Enregistrer et continuer')->form();
        self::assertTrue($form->has('organisation[openToMembers]'));
        $open = $form['organisation[openToMembers]'];
        self::assertInstanceOf(ChoiceFormField::class, $open);
        $open->untick();
        $this->client->submit($form);
        self::assertResponseRedirects('/organisation/bienvenue/contact');

        // 7. Forms, then the summary.
        $crawler = $this->client->request('GET', '/organisation/bienvenue/formulaires');
        $this->client->click($crawler->selectLink('Garder le questionnaire standard')->link());
        self::assertSelectorTextContains('h1', 'C\'est prêt');
        self::assertSelectorTextContains('.aaf-onboarding__checklist li.is-done', 'Adresse');
        self::assertSelectorExists('.aaf-onboarding__checklist a[href="/organisation/bienvenue/apparence"]');

        $this->em->clear();
        $organisation = $this->em->find(Organisation::class, $organisation->getId());
        self::assertSame('Lyon', $organisation?->getAddress()->city);
        self::assertFalse($organisation->openToMembers);
        self::assertTrue($organisation->offersFoster, 'default kept when the step is skipped');
    }

    public function testStepsNeedAnAssociationToEdit(): void
    {
        $nobody = $this->createUser('nobody');
        $shelter = $this->createOrganisation('Refuge');
        $volunteer = $this->createUser('volunteer');
        $shelter->addUser($volunteer, OrganisationRole::Volunteer);
        $this->em->flush();

        $this->client->loginUser($nobody);
        $this->client->request('GET', '/organisation/bienvenue/adresse');
        self::assertResponseRedirects('/organisation/create');

        $this->client->loginUser($volunteer);
        $this->client->request('GET', '/organisation/bienvenue/adresse');
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/organisation/bienvenue/nimporte');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheFirstStepIsValidated(): void
    {
        $founder = $this->createUser('founder');
        $this->em->flush();
        $this->client->loginUser($founder);
        $crawler = $this->client->request('GET', '/organisation/create');
        $this->client->submit($crawler->selectButton('Créer mon association')->form());
        self::assertResponseStatusCodeSame(422);
        $this->em->clear();
        self::assertNull($this->em->find(User::class, $founder->getId())?->getOrganisation());
    }
}
