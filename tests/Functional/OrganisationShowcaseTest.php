<?php

namespace App\Tests\Functional;

use App\Entity\Organisation;
use App\Entity\User;

/**
 * #69: the association's public page shows its mission, presentation and public contact.
 */
final class OrganisationShowcaseTest extends DatabaseWebTestCase
{
    private Organisation $shelter;
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge des Tilleuls');
        $this->admin = $this->createUser('admin', $this->shelter);
        $this->em->flush();
    }

    public function testTheAdminFillsTheShowcaseAndVisitorsSeeIt(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());
        self::assertAnySelectorTextContains('.aaf-panel__title', 'Page publique');
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $form['organisation[mission]'] = 'Sauver les chats de la Drôme.';
        $form['organisation[description]'] = "Fondée en 2010.\n\nNos bénévoles soignent les animaux.";
        $form['organisation[publicEmail]'] = 'contact@tilleuls.test';
        $form['organisation[phone]'] = '04 75 00 00 00';
        $form['organisation[website]'] = 'tilleuls.test';
        $form['organisation[facebook]'] = 'https://www.facebook.com/tilleuls';
        $form['organisation[instagram]'] = 'https://www.instagram.com/tilleuls';
        $form['organisation[interventionArea]'] = 'Drôme et Ardèche';
        $form['organisation[openingHours]'] = "Samedi 14 h – 18 h\nSur rendez-vous";
        $this->client->submit($form);
        self::assertResponseRedirects();

        $this->client->request('GET', '/logout');
        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->slug);
        self::assertSelectorTextSame('.aaf-orgbanner__desc', 'Sauver les chats de la Drôme.');
        self::assertCount(2, $crawler->filter('.aaf-org-about p'), 'one paragraph per blank line');
        $contact = $crawler->filter('aside[aria-labelledby="org-contact"]');
        self::assertSame('mailto:contact@tilleuls.test', $contact->filter('a[href^="mailto:"]')->attr('href'));
        self::assertSame('tel:0475000000', $contact->filter('a[href^="tel:"]')->attr('href'));
        self::assertSame('https://tilleuls.test', $contact->selectLink('Site web')->attr('href'), 'https added when missing');
        self::assertSame('https://www.facebook.com/tilleuls', $contact->filter('a[aria-label="Refuge des Tilleuls sur Facebook"]')->attr('href'));
        self::assertSame('https://www.instagram.com/tilleuls', $contact->filter('a[aria-label="Refuge des Tilleuls sur Instagram"]')->attr('href'));
        self::assertStringContainsString('noopener', (string) $contact->selectLink('Site web')->attr('rel'));
        self::assertStringContainsString('Drôme et Ardèche', $contact->text());
        self::assertStringContainsString('Sur rendez-vous', $contact->text());
    }

    public function testNothingEmptyIsShown(): void
    {
        $this->shelter->setDescription(null);
        $this->em->flush();

        $crawler = $this->client->request('GET', '/organisation/' . $this->shelter->slug);
        self::assertSelectorNotExists('.aaf-orgbanner__desc');
        self::assertSelectorNotExists('#org-about');
        self::assertSelectorNotExists('#org-contact');
        // No public address: the only mailto is the "share by email" link (#77).
        self::assertCount(0, $crawler->filter('a[href^="mailto:"]')->reduce(fn ($link) => !str_starts_with((string) $link->attr('href'), 'mailto:?')));
    }

    public function testInvalidLinksAndContactsAreRefused(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $form['organisation[publicEmail]'] = 'pas-un-email';
        $form['organisation[phone]'] = 'appelez-nous';
        $form['organisation[facebook]'] = 'https://www.instagram.com/tilleuls';
        $form['organisation[instagram]'] = 'https://example.com/tilleuls';
        $this->client->submit($form);

        self::assertResponseIsSuccessful(); // the form again, with its errors
        foreach (['Cet e-mail n\'est pas valide.', 'Ce numéro de téléphone n\'est pas valide.', 'Indique l\'adresse de ta page Facebook.', 'Indique l\'adresse de ton compte Instagram.'] as $error) {
            self::assertSelectorTextContains('form', $error);
        }
    }
}
