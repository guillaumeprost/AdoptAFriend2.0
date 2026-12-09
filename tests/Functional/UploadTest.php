<?php

namespace App\Tests\Functional;

use App\Entity\Animal\Dog;
use App\Entity\Organisation;
use App\Entity\User;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Logo and photos (#14): editing an organisation or an animal used to crash
 * (logo) or wipe every photo (images), the upload fields being mapped onto
 * the stored file names.
 */
final class UploadTest extends DatabaseWebTestCase
{
    private string $uploadDir;
    private string $png;
    private Organisation $shelter;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uploadDir = (string) static::getContainer()->getParameter('app.upload_dir');
        (new Filesystem())->remove($this->uploadDir);
        $this->png = dirname(__DIR__, 2) . '/e2e/fixtures/photo.png';

        $this->shelter = $this->createOrganisation('Refuge');
        $this->member = $this->createUser('member', $this->shelter);
        $this->shelter->addUser($this->member);
        $this->em->flush();
        $this->client->loginUser($this->member);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->uploadDir);
        parent::tearDown();
    }

    public function testEditingAnOrganisationWithALogoNoLongerCrashes(): void
    {
        $this->shelter->setLogo('old-logo.png');
        $this->store('organisation/logo/old-logo.png');
        $this->em->flush();

        $form = $this->organisationForm();
        $form['organisation[name]'] = 'Refuge renommé';
        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->em->clear();
        $shelter = $this->reload();
        self::assertSame('Refuge renommé', $shelter->getName());
        self::assertSame('old-logo.png', $shelter->getLogo(), 'kept when no new file is sent');
    }

    public function testANewLogoReplacesTheOldFile(): void
    {
        $this->shelter->setLogo('old-logo.png');
        $this->store('organisation/logo/old-logo.png');
        $this->em->flush();

        $form = $this->organisationForm();
        $this->upload($form['organisation[logoFile]']);
        $this->client->submit($form);

        self::assertResponseRedirects();
        $logo = $this->reload()->getLogo();
        self::assertNotNull($logo);
        self::assertStringEndsWith('.png', $logo);
        self::assertFileExists($this->uploadDir . 'organisation/logo/' . $logo);
        self::assertFileDoesNotExist($this->uploadDir . 'organisation/logo/old-logo.png');
    }

    public function testTheLogoCanBeRemoved(): void
    {
        $this->shelter->setLogo('old-logo.png');
        $this->store('organisation/logo/old-logo.png');
        $this->em->flush();

        $form = $this->organisationForm();
        $this->tick($form['organisation[removeLogo]']);
        $this->client->submit($form);

        self::assertNull($this->reload()->getLogo());
        self::assertFileDoesNotExist($this->uploadDir . 'organisation/logo/old-logo.png');
    }

    public function testANonImageIsRefused(): void
    {
        $form = $this->organisationForm();
        $field = $form['organisation[logoFile]'];
        self::assertInstanceOf(FileFormField::class, $field);
        $field->upload(__FILE__);
        $this->client->submit($form);

        self::assertResponseIsSuccessful(); // re-rendered with the error
        self::assertSelectorTextContains('.invalid-feedback, .form-error-message', 'Formats acceptés');
        self::assertNull($this->reload()->getLogo());
    }

    public function testOrganisationPhotosAreAddedToTheExistingOnes(): void
    {
        $this->shelter->setImages(['first.png']);
        $this->store('organisation/images/first.png');
        $this->em->flush();

        $form = $this->organisationForm();
        $this->upload($form['organisation[newImages]'][0]);
        $this->client->submit($form);

        $images = $this->reload()->getImages();
        self::assertCount(2, $images);
        self::assertSame('first.png', $images[0]);
    }

    public function testEditingAnAnimalKeepsItsPhotos(): void
    {
        $dog = $this->dogWithPhotos(['a.png', 'b.png']);

        $crawler = $this->client->request('GET', '/animal/update/' . $dog->getId());
        $form = $crawler->filter('form[name="dog"]')->form();
        $form['dog[name]'] = 'Rex II';
        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->em->clear();
        $dog = $this->em->find(Dog::class, $dog->getId());
        self::assertSame('Rex II', $dog->getName());
        self::assertSame(['a.png', 'b.png'], $dog->getImages());
    }

    public function testAnAnimalPhotoCanBeRemovedAndAnotherAdded(): void
    {
        $dog = $this->dogWithPhotos(['a.png', 'b.png']);

        $crawler = $this->client->request('GET', '/animal/update/' . $dog->getId());
        self::assertCount(2, $crawler->filter('img[alt="Photo 1"], img[alt="Photo 2"]'), 'thumbnails of the current photos');
        $form = $crawler->filter('form[name="dog"]')->form();
        $this->tick($form['dog[removeImages][0]']);
        $this->upload($form['dog[newImages]'][0]);
        $this->client->submit($form);

        $this->em->clear();
        $images = $this->em->find(Dog::class, $dog->getId())->getImages();
        self::assertCount(2, $images);
        self::assertSame('b.png', $images[0]);
        self::assertFileDoesNotExist($this->uploadDir . 'animal/dog/a.png');
        self::assertFileExists($this->uploadDir . 'animal/dog/' . $images[1]);
    }

    private function organisationForm(): \Symfony\Component\DomCrawler\Form
    {
        $crawler = $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());
        self::assertResponseIsSuccessful();

        return $crawler->filter('form[name="organisation"]')->form();
    }

    private function upload(mixed $field): void
    {
        self::assertInstanceOf(FileFormField::class, $field);
        $field->upload($this->png);
    }

    private function tick(mixed $field): void
    {
        self::assertInstanceOf(ChoiceFormField::class, $field);
        $field->tick();
    }

    /** @param list<string> $names */
    private function dogWithPhotos(array $names): Dog
    {
        $dog = $this->createDog('Rex', $this->member, $this->shelter);
        $dog->setImages($names);
        $dog->setDescription('Un bon chien.');
        foreach ($names as $name) {
            $this->store('animal/dog/' . $name);
        }
        $this->em->flush();

        return $dog;
    }

    private function store(string $path): void
    {
        (new Filesystem())->copy($this->png, $this->uploadDir . $path);
    }

    private function reload(): Organisation
    {
        $this->em->clear();
        $organisation = $this->em->find(Organisation::class, $this->shelter->getId());
        self::assertNotNull($organisation);

        return $organisation;
    }
}
