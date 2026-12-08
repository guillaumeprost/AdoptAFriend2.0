<?php

namespace App\Tests\Functional;

use App\Entity\User;

final class AccountTest extends DatabaseWebTestCase
{
    public function testRegistering(): void
    {
        $crawler = $this->client->request('GET', '/register');
        $this->client->submit($crawler->selectButton('Créer mon compte')->form(), [
            'registration_form[name]' => 'Lefèvre',
            'registration_form[firstName]' => 'Jeanne',
            'registration_form[email]' => 'jeanne@example.test',
            'registration_form[plainPassword]' => 'un-mot-de-passe',
            'registration_form[agreeTerms]' => '1',
        ]);

        self::assertResponseRedirects('/');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Bienvenue Jeanne Lefèvre');
        self::assertNotNull($this->em->getRepository(User::class)->findOneBy(['email' => 'jeanne@example.test']));
    }

    public function testLoginPageSendsALoggedInUserToTheirDashboard(): void
    {
        $user = $this->createUser('camille');
        $this->em->flush();
        $this->client->loginUser($user);
        $this->client->request('GET', '/login');

        self::assertResponseRedirects('/user/dashboard');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Content de te revoir');
    }
}
