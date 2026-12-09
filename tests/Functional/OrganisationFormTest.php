<?php

namespace App\Tests\Functional;

use App\Entity\Organisation;
use App\Entity\User;

/**
 * The create and edit form of an association: sections, help, validation.
 */
final class OrganisationFormTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge des Tilleuls');
        $this->admin = $this->createUser('admin', $this->shelter);
        $this->em->flush();
        $this->client->loginUser($this->admin);
    }

    public function testTheFormIsSplitIntoSections(): void
    {
        $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Modifier Refuge des Tilleuls');
        foreach (['Identité', 'Photos', 'Adresse', 'Contrats d\'adoption'] as $section) {
            self::assertAnySelectorTextContains('.aaf-panel__title', $section);
        }
        self::assertSelectorTextContains('main', 'Ajoutée au bas des contrats d\'adoption en PDF');
        self::assertSelectorExists('a.aaf-btn[href="/organisation/' . $this->shelter->getId() . '"]', 'Annuler goes back to the page');
        self::assertSelectorExists('select[name="organisation[country]"] option[value="FR"][selected]');
    }

    public function testSaveTheAssociation(): void
    {
        $crawler = $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $form['organisation[signature]'] = 'Marie Dupont, présidente';
        $form['organisation[country]'] = 'BE';
        $this->client->submit($form);

        self::assertResponseRedirects('/organisation/update/' . $this->shelter->getId());
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Les informations de l\'association sont enregistrées.');
        $this->em->clear();
        $shelter = $this->em->find(Organisation::class, $this->shelter->getId());
        self::assertSame('Marie Dupont, présidente', $shelter?->getSignature());
        self::assertSame('BE', $shelter->getAddress()->country);
    }

    public function testTheNameIsRequired(): void
    {
        $crawler = $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $form['organisation[name]'] = '';
        $this->client->submit($form);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'Donne un nom à ton association.');
        self::assertSelectorTextContains('h1', 'Modifier Refuge des Tilleuls');
        $this->em->clear();
        self::assertSame('Refuge des Tilleuls', $this->em->find(Organisation::class, $this->shelter->getId())?->getName());
    }

    public function testChooseAColorForThePage(): void
    {
        $this->shelter->setColor(null);
        $this->em->flush();
        $crawler = $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        self::assertFalse($form['organisation[useColor]']->hasValue(), 'no color yet');
        self::assertSame('#4f6f55', $form['organisation[color]']->getValue(), 'the picker shows the site color');

        // Saving without ticking the box keeps no color (the picker always sends one).
        $this->client->submit($form);
        $this->em->clear();
        self::assertNull($this->em->find(Organisation::class, $this->shelter->getId())?->getColor());

        $crawler = $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $useColor = $form['organisation[useColor]'];
        self::assertInstanceOf(\Symfony\Component\DomCrawler\Field\ChoiceFormField::class, $useColor);
        $useColor->tick();
        $form['organisation[color]'] = '#c0392b';
        $this->client->submit($form);
        $this->em->clear();
        self::assertSame('#c0392b', $this->em->find(Organisation::class, $this->shelter->getId())?->getColor());

        $this->client->request('GET', '/organisation/' . $this->shelter->getId());
        self::assertSelectorExists('.aaf-org-page--themed[style*="--org-accent: #c0392b;"]');
        $this->client->request('GET', '/organisation/search');
        self::assertSelectorExists('.aaf-orgcard--themed[style*="--org-accent: #c0392b;"]');

        // Unticked again: back to the site's colors.
        $crawler = $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $useColor = $form['organisation[useColor]'];
        self::assertInstanceOf(\Symfony\Component\DomCrawler\Field\ChoiceFormField::class, $useColor);
        self::assertTrue($useColor->hasValue());
        $useColor->untick();
        $this->client->submit($form);
        $this->client->request('GET', '/organisation/' . $this->shelter->getId());
        self::assertSelectorNotExists('.aaf-org-page--themed');
    }

    /** #108: a member trying to create a second association gets a message, not a 500. */
    public function testASecondAssociationIsRefusedPolitely(): void
    {
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, '/organisation/create');
            self::assertResponseRedirects('/organisation/dashboard');
            $this->client->followRedirect();
            self::assertSelectorTextContains('.alert-warning', 'un compte ne peut appartenir qu\'à une association');
        }
    }
}
