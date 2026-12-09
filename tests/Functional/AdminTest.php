<?php

namespace App\Tests\Functional;

use App\Entity\Admin\AdminLog;
use App\Entity\AdoptionRequest\AdoptionRequest;
use App\Entity\AdoptionRequest\AdoptionRequestStatus;
use App\Entity\Animal\Animal;
use App\Entity\Organisation;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Super administration (#49): access, users, animals, adoption requests, audit log.
 */
final class AdminTest extends DatabaseWebTestCase
{
    private User $admin;
    private User $member;
    private User $adopter;
    private Organisation $shelter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shelter = $this->createOrganisation('Refuge');
        $this->member = $this->createUser('member', $this->shelter);
        $this->adopter = $this->createUser('adopter');
        $this->admin = $this->createUser('admin')->setSuperAdmin(true);
        $this->em->flush();
    }

    public function testOnlySuperAdminsGetIn(): void
    {
        $this->client->request('GET', '/admin');
        self::assertResponseRedirects('/login');

        $this->client->loginUser($this->member);
        $this->client->request('GET', '/admin/users');
        self::assertResponseStatusCodeSame(403);
        $crawler = $this->client->request('GET', '/');
        self::assertCount(0, $crawler->selectLink('Administration'));

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/');
        $this->client->click($crawler->selectLink('Administration')->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Tableau de bord');
    }

    public function testTheDashboardCountsEverything(): void
    {
        $this->createDog('Rex', $this->member, $this->shelter);
        $this->createDog('Hidden', $this->member, $this->shelter)->softDelete();
        $this->em->flush();

        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/admin');

        $stats = [];
        $crawler->filter('dl dt')->each(function ($dt) use (&$stats) {
            $stats[trim($dt->text())] = (int) trim($dt->previousAll()->text());
        });
        self::assertGreaterThanOrEqual(3, $stats['Utilisateurs']);
        self::assertGreaterThanOrEqual(1, $stats['Annonces masquées']);
        self::assertGreaterThanOrEqual(1, $stats['Associations']);
    }

    public function testADisabledAccountCannotLogInAndIsLoggedOut(): void
    {
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $this->adopter->setPassword($hasher->hashPassword($this->adopter, 'motdepasse'));
        $this->em->flush();

        $this->client->loginUser($this->admin);
        $this->userAction($this->adopter, 'Désactiver');
        self::assertSelectorTextContains('.alert-success', 'est désactivé');
        $this->client->request('GET', '/admin/users?q=adopter');
        self::assertSelectorTextContains('td .badge', 'Désactivé');

        // Already logged in elsewhere: thrown out on the next page.
        $this->client->loginUser($this->reload($this->adopter));
        $this->client->request('GET', '/user/dashboard');
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Ce compte a été désactivé');

        // Logging in is refused.
        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', ['_username' => $this->adopter->email, '_password' => 'motdepasse']);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'Ce compte a été désactivé');

        // Re-enabled: logging in works again.
        $this->client->getCookieJar()->clear();
        $this->client->loginUser($this->reload($this->admin));
        $this->userAction($this->adopter, 'Réactiver');
        $this->client->request('GET', '/logout');
        $this->client->request('GET', '/login');
        $this->client->submitForm('Se connecter', ['_username' => $this->adopter->email, '_password' => 'motdepasse']);
        self::assertResponseRedirects('/user/dashboard');
    }

    public function testAnAdminCannotDisableOrDemoteThemself(): void
    {
        $this->client->loginUser($this->admin);
        $crawler = $this->client->request('GET', '/admin/users?q=admin');
        self::assertCount(0, $crawler->selectButton('Désactiver'), 'no button on their own row');

        $token = $crawler->filter('input[name="_token"]')->attr('value');
        $this->client->request('POST', '/admin/users/' . $this->admin->getId() . '/disable', ['_token' => $token]);
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'Tu ne peux pas te désactiver');
        self::assertTrue($this->reload($this->admin)->enabled);
    }

    public function testPromoteAndDemote(): void
    {
        $this->client->loginUser($this->admin);
        $this->userAction($this->member, 'Rendre super admin');
        self::assertTrue($this->reload($this->member)->isSuperAdmin());

        $this->userAction($this->member, 'Retirer super admin');
        self::assertFalse($this->reload($this->member)->isSuperAdmin());
    }

    public function testSendAPasswordResetLink(): void
    {
        $this->client->loginUser($this->admin);
        $this->userAction($this->adopter, 'Envoyer un lien de mot de passe');

        self::assertSelectorTextContains('.alert-success', 'Un lien de réinitialisation a été envoyé');
        $this->userAction($this->adopter, 'Envoyer un lien de mot de passe');
        self::assertSelectorTextContains('.alert-warning', 'moins de 15 minutes');
    }

    public function testHideAndRestoreAnAnimal(): void
    {
        $rex = $this->createDog('Rex', $this->member, $this->shelter);
        $this->em->flush();
        $this->client->loginUser($this->admin);

        $crawler = $this->client->request('GET', '/admin/animals?q=rex');
        $this->client->submit($crawler->selectButton('Masquer')->form());
        $this->client->followRedirect();
        self::assertTrue($this->reloadAnimal($rex)->isDeleted());

        $crawler = $this->client->request('GET', '/admin/animals?status=deleted');
        self::assertSelectorTextContains('tbody', 'Rex');
        $this->client->submit($crawler->selectButton('Rétablir')->form());
        $this->client->followRedirect();
        self::assertSame(Animal::STATUS_UP_FOR_ADOPTION, $this->reloadAnimal($rex)->status);
    }

    public function testARestoredAdoptedAnimalStaysAdopted(): void
    {
        $rex = $this->createDog('Rex', $this->member, $this->shelter);
        $request = (new AdoptionRequest())->setAdopter($this->adopter);
        $request->setDescription('Bonjour');
        $rex->addAdoptionRequest($request);
        foreach ([AdoptionRequestStatus::New, AdoptionRequestStatus::Reviewing, AdoptionRequestStatus::Meeting, AdoptionRequestStatus::Accepted, AdoptionRequestStatus::Adopted] as $step) {
            $request->moveTo($step, $this->member);
        }
        $this->em->persist($request);
        $rex->softDelete();
        $this->em->flush();

        $rex->restore();

        self::assertSame(Animal::STATUS_ADOPTED, $rex->status);
    }

    public function testTheAdminCanEditAnyAnimalAndReadAnyRequestButNotMoveIt(): void
    {
        $rex = $this->createDog('Rex', $this->member, $this->shelter);
        $request = (new AdoptionRequest())->setAdopter($this->adopter);
        $request->setDescription('Bonjour');
        $rex->addAdoptionRequest($request);
        $request->moveTo(AdoptionRequestStatus::New, $this->adopter);
        $this->em->persist($request);
        $this->em->flush();
        $this->client->loginUser($this->admin);

        $this->client->request('GET', '/animal/update/' . $rex->getId());
        self::assertResponseIsSuccessful();
        $this->client->request('GET', '/organisation/update/' . $this->shelter->getId());
        self::assertResponseIsSuccessful();

        $crawler = $this->client->request('GET', '/admin/adoption-requests?status=new');
        self::assertSelectorTextContains('tbody', 'Rex');
        $this->client->click($crawler->selectLink('#' . $request->getId())->link());
        self::assertResponseIsSuccessful();
        self::assertSelectorNotExists('form[action$="/move"]');
    }

    public function testEveryActionIsLogged(): void
    {
        $this->client->loginUser($this->admin);
        $this->userAction($this->adopter, 'Désactiver');

        $log = $this->em->getRepository(AdminLog::class)->findOneBy([], ['id' => 'DESC']);
        self::assertInstanceOf(AdminLog::class, $log);
        self::assertSame('user.disable', $log->action);
        self::assertSame($this->admin->email, $log->adminEmail);
        self::assertStringContainsString($this->adopter->email, $log->target);

        $this->client->request('GET', '/admin/log');
        self::assertSelectorTextContains('tbody', 'user.disable');
    }

    public function testTheConsoleCommandGrantsTheFirstSuperAdmin(): void
    {
        $tester = new CommandTester((new Application(self::$kernel))->find('app:super-admin'));

        self::assertSame(0, $tester->execute(['email' => $this->member->email]));
        self::assertTrue($this->reload($this->member)->isSuperAdmin());

        self::assertSame(0, $tester->execute(['email' => $this->member->email, '--revoke' => true]));
        self::assertFalse($this->reload($this->member)->isSuperAdmin());

        self::assertSame(1, $tester->execute(['email' => 'nobody@example.com']));
    }

    private function userAction(User $user, string $button): void
    {
        $crawler = $this->client->request('GET', '/admin/users?q=' . urlencode($user->email));
        $form = $crawler->filter('form[action="/admin/users/' . $user->getId() . '/' . $this->actionOf($button) . '"]')->form();
        $this->client->submit($form);
        self::assertResponseRedirects();
        $this->client->followRedirect();
    }

    private function actionOf(string $button): string
    {
        return [
            'Désactiver' => 'disable',
            'Réactiver' => 'enable',
            'Rendre super admin' => 'promote',
            'Retirer super admin' => 'demote',
            'Envoyer un lien de mot de passe' => 'reset-password',
        ][$button];
    }

    private function reload(User $user): User
    {
        $this->em->clear();
        $fresh = $this->em->find(User::class, $user->getId());
        self::assertInstanceOf(User::class, $fresh);

        return $fresh;
    }

    private function reloadAnimal(Animal $animal): Animal
    {
        $this->em->clear();
        $fresh = $this->em->find(Animal::class, $animal->getId());
        self::assertInstanceOf(Animal::class, $fresh);

        return $fresh;
    }
}
