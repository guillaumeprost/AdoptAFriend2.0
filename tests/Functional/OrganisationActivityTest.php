<?php

namespace App\Tests\Functional;

use App\Entity\AssociationKind;
use App\Entity\CaredSpecies;
use App\Entity\Organisation;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;

/**
 * #72: an association says what kind it is and which animals it takes care of.
 */
final class OrganisationActivityTest extends DatabaseWebTestCase
{
    public function testTheAdminSetsTheKindAndSpecies(): void
    {
        $shelter = $this->createOrganisation('Refuge des Collines');
        $admin = $this->createUser('admin', $shelter);
        $this->em->flush();

        $this->client->loginUser($admin);
        $crawler = $this->client->request('GET', '/organisation/update/' . $shelter->getId());
        self::assertSelectorTextContains('#org-activity', 'Activité');
        $form = $crawler->selectButton('Enregistrer les modifications')->form();
        $form['organisation[kind]'] = AssociationKind::FosterNetwork->value;
        foreach ($form['organisation[caredSpecies]'] as $box) {
            self::assertInstanceOf(ChoiceFormField::class, $box);
            if (in_array($box->availableOptionValues()[0], [CaredSpecies::Cat->value, CaredSpecies::SmallPets->value], true)) {
                $box->tick();
            }
        }
        $this->client->submit($form);
        self::assertResponseRedirects();

        $this->em->clear();
        $saved = $this->em->find(Organisation::class, $shelter->getId());
        self::assertSame(AssociationKind::FosterNetwork, $saved?->kind);
        self::assertSame([CaredSpecies::Cat, CaredSpecies::SmallPets], $saved->getCaredSpecies());
    }

    public function testShownOnThePageAndCompactOnCards(): void
    {
        $shelter = $this->createOrganisation('Refuge des Collines');
        $shelter->kind = AssociationKind::Shelter;
        $shelter->setCaredSpecies([CaredSpecies::Dog, CaredSpecies::Cat, CaredSpecies::SmallPets, CaredSpecies::Birds, CaredSpecies::Dog]);
        $plain = $this->createOrganisation('Sans précision');
        $this->em->flush();

        $this->client->request('GET', '/organisation/' . $shelter->slug);
        $activity = $this->client->getCrawler()->filter('.aaf-orgbanner .aaf-org-activity li')->each(fn ($li) => trim($li->text()));
        self::assertSame(['Refuge', 'Chiens', 'Chats', 'Lapins et NAC', 'Oiseaux'], $activity, 'no duplicate');

        $crawler = $this->client->request('GET', '/organisation/search');
        $card = $crawler->filter('a.aaf-orgcard[href="/organisation/' . $shelter->slug . '"] .aaf-org-activity li')->each(fn ($li) => trim($li->text()));
        self::assertSame(['Refuge', 'Chiens', 'Chats', 'Lapins et NAC', '+1'], $card);
        self::assertCount(0, $crawler->filter('a.aaf-orgcard[href="/organisation/' . $plain->slug . '"] .aaf-org-activity'));
    }
}
