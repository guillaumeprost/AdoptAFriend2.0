<?php

namespace App\Tests\Functional;

use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus;
use App\Entity\Animal\Animal;
use App\Home\HomeStats;

/**
 * #101: the home page's figures come from the database, and small ones are not shown.
 */
final class HomeStatsTest extends DatabaseWebTestCase
{
    public function testFiguresAreCountedFromTheDatabase(): void
    {
        $before = $this->stats()->counts();
        $owner = $this->createUser('owner');

        $this->createDog('Disponible', $owner);
        $this->createDog('Pas à l\'adoption', $owner)->setForAdoption(false);
        $this->createDog('Supprimé', $owner)->softDelete();
        $this->createDog('Adopté', $owner)->setStatus(Animal::STATUS_ADOPTED);
        // Adopted through a request, then its listing deleted: still an adoption.
        $gone = $this->createDog('Adopté puis supprimé', $owner);
        $request = (new AdoptionRequest())->setAdopter($this->createUser('adopter'));
        $request->setDescription('Bonjour');
        $gone->addAdoptionRequest($request);
        $request->moveTo(AdoptionRequestStatus::Adopted, $owner);
        $this->em->persist($request);
        $gone->softDelete();
        foreach (range(1, 10) as $i) {
            $this->createOrganisation('Asso ' . $i);
        }
        $this->em->flush();

        $after = $this->stats()->counts();
        self::assertSame($before['upForAdoption'] + 1, $after['upForAdoption'], 'only the listed, not adopted, not deleted one');
        self::assertSame($before['adoptions'] + 2, $after['adoptions'], 'marked adopted, or adopted through a request');
        self::assertSame($before['organisations'] + 10, $after['organisations']);
    }

    public function testSmallFiguresAreLeftOut(): void
    {
        $figures = HomeStats::visible(['adoptions' => 3, 'upForAdoption' => 1247, 'organisations' => 10]);

        self::assertSame(['animaux à adopter' => 1247, 'associations partenaires' => 10], array_column($figures, 'value', 'label'));
        self::assertSame([], HomeStats::visible(['adoptions' => 0, 'upForAdoption' => 9, 'organisations' => 2]));
    }

    public function testTheBandShowsRealFigures(): void
    {
        $this->client->request('GET', '/');
        self::assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('1 247', $content, 'no made-up figure');
        if ($this->figures() === []) {
            self::assertSelectorNotExists('.aaf-statsband');
        }
        foreach ($this->figures() as $label => $value) {
            self::assertSelectorTextContains('.aaf-statsband', $label);
            self::assertStringContainsString(number_format($value, 0, ',', "\u{202f}"), $content);
        }
    }

    private function stats(): HomeStats
    {
        return new HomeStats($this->em);
    }

    /** @return array<string, int> label => value */
    private function figures(): array
    {
        return array_column($this->stats()->figures(), 'value', 'label');
    }
}
