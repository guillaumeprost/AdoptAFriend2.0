<?php

namespace App\Tests\Functional;

use App\Entity\Admin\AdminLog;
use App\Entity\User;

/**
 * "Se connecter en tant que" in the back-office: a super administrator uses the
 * site as another user, then comes back; both are in the log.
 */
final class ImpersonationTest extends DatabaseWebTestCase
{
    private User $admin;
    private User $adopter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adopter = $this->createUser('adopter');
        $this->admin = $this->createUser('admin')->setSuperAdmin(true);
        $this->em->flush();
    }

    public function testLogInAsAUserThenComeBack(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/admin/users?q=adopter');
        $this->client->submit($crawler->filter('button[aria-label="Se connecter en tant que Adopter adopter"]')->form());

        self::assertResponseRedirects('/user/dashboard');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Bonjour Adopter');
        self::assertSelectorTextContains('[aria-label="Connexion en tant qu\'un autre utilisateur"]', $this->adopter->email);

        // The back-office is closed while logged in as the user.
        $this->client->request('GET', '/admin/users');
        self::assertResponseStatusCodeSame(403);

        $crawler = $this->client->request('GET', '/user/dashboard');
        $this->client->submit($crawler->selectButton('Revenir au back-office')->form());
        self::assertResponseRedirects('/admin/users');
        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('[aria-label="Connexion en tant qu\'un autre utilisateur"]');

        $logs = $this->em->getRepository(AdminLog::class)->findBy([], ['id' => 'ASC']);
        self::assertSame(['user.login-as', 'user.login-as.exit'], array_map(fn (AdminLog $log) => $log->action, $logs));
        foreach ($logs as $log) {
            self::assertSame($this->admin->email, $log->adminEmail);
            self::assertStringContainsString($this->adopter->email, $log->target);
        }
    }

    public function testNotAsAnotherSuperAdminNorADisabledAccount(): void
    {
        $other = $this->createUser('other')->setSuperAdmin(true);
        $disabled = $this->createUser('disabled')->setEnabled(false);
        $this->em->flush();
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/admin/users');
        foreach ([$other, $disabled, $this->admin] as $user) {
            self::assertCount(0, $crawler->filter(sprintf('button[aria-label="Se connecter en tant que %s %s"]', $user->firstName, $user->name)));
        }
        self::assertCount(1, $crawler->filter('button[aria-label="Se connecter en tant que Adopter adopter"]'));

        // Forging the request doesn't help.
        $form = $crawler->filter('button[aria-label="Se connecter en tant que Adopter adopter"]')->form();
        $this->client->request('POST', '/switch-user', ['_switch_user' => $other->email] + array_diff_key($form->getValues(), ['_switch_user' => 1]));
        self::assertResponseStatusCodeSame(403);
    }

    public function testOnlySuperAdminsCanSwitch(): void
    {
        $this->client->loginUser($this->adopter);
        $this->client->request('GET', '/user/dashboard');
        $this->client->request('POST', '/switch-user', ['_switch_user' => $this->admin->email]);
        self::assertResponseStatusCodeSame(403);
    }

    public function testTheCsrfTokenIsRequired(): void
    {
        $this->client->loginUser($this->admin);
        $this->client->request('POST', '/switch-user', ['_switch_user' => $this->adopter->email, '_csrf_token' => 'forged']);
        self::assertResponseStatusCodeSame(403);
    }
}
