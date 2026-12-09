<?php

namespace App\Tests\Functional;

use App\Entity\User;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\DomCrawler\Field\FileFormField;
use Symfony\Component\DomCrawler\Form;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Profile photos: set and removed on "Modifier mon profil", shown in place of
 * the initials wherever the user appears.
 */
final class UserAvatarTest extends DatabaseWebTestCase
{
    private string $uploadDir;
    private string $png;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uploadDir = (string) static::getContainer()->getParameter('app.upload_dir');
        (new Filesystem())->remove($this->uploadDir);
        $this->png = dirname(__DIR__, 2) . '/e2e/fixtures/photo.png';
        $this->user = $this->createUser('jeanne');
        $this->em->flush();
        $this->client->loginUser($this->user);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->uploadDir);
        parent::tearDown();
    }

    public function testWithoutPhotoTheInitialsAreShown(): void
    {
        $this->client->request('GET', '/user/dashboard');
        self::assertSelectorTextContains('.aaf-avatar', 'JJ');
        self::assertSelectorNotExists('.aaf-avatar img');
    }

    public function testAddAProfilePhoto(): void
    {
        $form = $this->profileForm();
        $field = $form['registration_form[avatarFile]'];
        self::assertInstanceOf(FileFormField::class, $field);
        $field->upload($this->png);
        $this->client->submit($form);
        self::assertResponseRedirects('/user/update');

        $avatar = $this->reload()->avatar;
        self::assertNotNull($avatar);
        self::assertFileExists($this->uploadDir . 'user/avatar/' . $avatar);

        $this->client->request('GET', '/user/dashboard');
        self::assertSelectorExists('.aaf-avatar img[src$="/upload/user/avatar/' . $avatar . '"]');
        self::assertSelectorExists('.user-avatar img[src$="/upload/user/avatar/' . $avatar . '"]', 'in the menu too');
    }

    public function testANewPhotoReplacesTheOldFile(): void
    {
        $this->givenAnAvatar('old.png');

        $form = $this->profileForm();
        $field = $form['registration_form[avatarFile]'];
        self::assertInstanceOf(FileFormField::class, $field);
        $field->upload($this->png);
        $this->client->submit($form);

        self::assertNotSame('old.png', $this->reload()->avatar);
        self::assertFileDoesNotExist($this->uploadDir . 'user/avatar/old.png');
    }

    public function testRemoveTheProfilePhoto(): void
    {
        $this->givenAnAvatar('old.png');

        $form = $this->profileForm();
        $remove = $form['registration_form[removeAvatar]'];
        self::assertInstanceOf(ChoiceFormField::class, $remove);
        $remove->tick();
        $this->client->submit($form);

        self::assertNull($this->reload()->avatar);
        self::assertFileDoesNotExist($this->uploadDir . 'user/avatar/old.png');
    }

    public function testOnlyImagesAreAccepted(): void
    {
        $text = $this->uploadDir . 'not-an-image.txt';
        (new Filesystem())->dumpFile($text, 'hello');

        $form = $this->profileForm();
        $field = $form['registration_form[avatarFile]'];
        self::assertInstanceOf(FileFormField::class, $field);
        $field->upload($text);
        $this->client->submit($form);

        self::assertSelectorTextContains('main', 'Formats acceptés : JPG, PNG, WebP ou GIF.');
        self::assertNull($this->reload()->avatar);
    }

    private function givenAnAvatar(string $name): void
    {
        (new Filesystem())->copy($this->png, $this->uploadDir . 'user/avatar/' . $name);
        $this->user->avatar = $name;
        $this->em->flush();
    }

    private function profileForm(): Form
    {
        $crawler = $this->client->request('GET', '/user/update');

        return $crawler->selectButton('Modifier')->form();
    }

    private function reload(): User
    {
        $this->em->clear();
        $user = $this->em->find(User::class, $this->user->getId());
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
