<?php

namespace App\Tests\Functional;

/**
 * #78: QR codes of an association's page and an animal's page, in PNG and SVG.
 */
final class QrCodeTest extends DatabaseWebTestCase
{
    public function testAssociationAndAnimalQrCodes(): void
    {
        $shelter = $this->createOrganisation('Refuge des Collines');
        $member = $this->createUser('member', $shelter);
        $rex = $this->createDog('Rex', $member, $shelter);
        $this->em->flush();

        $this->client->request('GET', '/organisation/' . $shelter->slug . '/qr-code.png');
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Content-Type', 'image/png');
        $png = (string) $this->client->getResponse()->getContent();
        self::assertStringStartsWith("\x89PNG", $png);
        [$width, $height] = (array) getimagesizefromstring($png);
        self::assertSame($width, $height, 'square');
        self::assertGreaterThanOrEqual(600, $width, 'big enough to print');
        self::assertStringContainsString('qr-code-refuge-des-collines.png', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringContainsString('public', (string) $this->client->getResponse()->headers->get('Cache-Control'));

        $this->client->request('GET', '/organisation/' . $shelter->slug . '/qr-code.svg');
        self::assertResponseHeaderSame('Content-Type', 'image/svg+xml');
        self::assertStringContainsString('<svg', (string) $this->client->getResponse()->getContent());

        $this->client->request('GET', '/animal/display/' . $rex->getId() . '/qr-code.png');
        self::assertResponseHeaderSame('Content-Type', 'image/png');

        $this->client->request('GET', '/organisation/' . $shelter->slug . '/qr-code.gif');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/organisation/nobody/qr-code.png');
        self::assertResponseStatusCodeSame(404);
    }

    public function testThePagesOfferThemForPrinting(): void
    {
        $shelter = $this->createOrganisation('Refuge des Collines');
        $this->em->flush();
        $crawler = $this->client->request('GET', '/organisation/' . $shelter->slug);
        self::assertSame('/organisation/refuge-des-collines/qr-code.png', $crawler->filter('details.aaf-qr img')->attr('src'));
        self::assertCount(1, $crawler->filter('details.aaf-qr a[href="/organisation/refuge-des-collines/qr-code.svg"][download]'));
    }
}
