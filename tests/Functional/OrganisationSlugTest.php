<?php

namespace App\Tests\Functional;

use App\Entity\Organisation;

/**
 * #71: associations have a readable, unique, editable address; old links redirect.
 */
final class OrganisationSlugTest extends DatabaseWebTestCase
{
    public function testSlugsAreGivenFromTheNameAndKeptUnique(): void
    {
        $first = $this->createOrganisation('Les Amis des Chats !');
        $second = $this->createOrganisation('Les amis des chats');
        $reserved = $this->createOrganisation('Dashboard');
        $digits = $this->createOrganisation('123');
        $this->em->flush();

        self::assertSame('les-amis-des-chats', $first->slug);
        self::assertSame('les-amis-des-chats-2', $second->slug);
        self::assertSame('dashboard-2', $reserved->slug, 'never a path of the site');
        self::assertSame('association-123', $digits->slug, 'never digits only, which mean an id');

        $this->client->request('GET', '/organisation/les-amis-des-chats');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Les Amis des Chats !');

        // The old address by id moves for good to the slug.
        $this->client->request('GET', '/organisation/' . $second->getId());
        self::assertResponseRedirects('/organisation/les-amis-des-chats-2', 301);

        // The site's own pages still win.
        $this->client->request('GET', '/organisation/search');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/organisation/nobody-here');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAnAdminChangesTheAddressAndOldLinksFollow(): void
    {
        $shelter = $this->createOrganisation('Refuge des Collines');
        $admin = $this->createUser('admin', $shelter);
        $other = $this->createOrganisation('Autre refuge');
        $this->em->flush();
        self::assertSame('refuge-des-collines', $shelter->slug);

        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/organisation/update/' . $shelter->getId());
        foreach (['Refuge Majuscules' => 'Lettres minuscules', 'autre-refuge' => 'déjà prise', 'team' => 'réservée', '' => 'Indique l\'adresse'] as $value => $error) {
            $form = $crawler->selectButton('Enregistrer les modifications')->form();
            $form['organisation[slug]'] = $value;
            $crawler = $this->client->submit($form);
            self::assertSelectorTextContains('main', $error);
        }

        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $form['organisation[slug]'] = 'collines';
        $this->client->submit($form);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'enregistrées');

        $this->client->request('GET', '/organisation/collines');
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/organisation/refuge-des-collines');
        self::assertResponseRedirects('/organisation/collines', 301);
        $this->client->request('GET', '/organisation/' . $shelter->getId());
        self::assertResponseRedirects('/organisation/collines', 301);

        // Back to the first address: it is no longer a former one.
        $crawler = $this->client->request('GET', '/organisation/update/' . $shelter->getId());
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $form['organisation[slug]'] = 'refuge-des-collines';
        $this->client->submit($form);
        $this->em->clear();
        self::assertSame(['collines'], $this->em->find(Organisation::class, $shelter->getId())?->formerSlugs);
        unset($other);
    }

    public function testCardsAndLinksUseTheSlug(): void
    {
        $this->createOrganisation('Refuge du Lac');
        $this->em->flush();
        $crawler = $this->client->request('GET', '/organisation/search');
        self::assertCount(1, $crawler->filter('a.aaf-orgcard[href="/organisation/refuge-du-lac"]'));
    }
}
