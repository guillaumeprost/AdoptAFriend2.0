<?php

namespace App\Tests\Functional;

use App\Entity\Security\ResetPasswordRequest;
use App\Entity\User;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\DomCrawler\Field\ChoiceFormField;
use Symfony\Component\Mime\Email;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * #41: email address confirmation and "mot de passe oublié".
 */
final class AccountEmailTest extends DatabaseWebTestCase
{
    // --- Email confirmation ---------------------------------------------

    public function testSigningUpSendsAConfirmationLinkThatWorksLoggedOut(): void
    {
        $crawler = $this->client->request('GET', '/register');
        $form = $crawler->filter('form[name="registration_form"]')->form([
            'registration_form[email]' => 'new@example.com',
            'registration_form[firstName]' => 'Nina',
            'registration_form[name]' => 'Simone',
            'registration_form[plainPassword]' => 'motdepasse',
        ]);
        $terms = $form['registration_form[agreeTerms]'];
        self::assertInstanceOf(ChoiceFormField::class, $terms);
        $terms->tick();
        $this->client->submit($form);

        self::assertEmailCount(1);
        $email = $this->lastEmail();
        self::assertSame('new@example.com', $email->getTo()[0]->getAddress());
        self::assertSame('Confirme ton adresse e-mail', $email->getSubject());
        self::assertStringContainsString('Bonjour Nina', (string) $email->getHtmlBody());
        self::assertSame('no-reply@adoptafriend.fr', $email->getFrom()[0]->getAddress());

        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-info', 'Un e-mail de confirmation a été envoyé à new@example.com');

        // Opened from another browser: not logged in.
        $this->client->request('GET', $this->linkIn($email));
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'ton adresse e-mail est confirmée');
        self::assertTrue($this->user('new@example.com')->isVerified);
    }

    public function testATamperedLinkIsRefused(): void
    {
        $user = $this->createUser('tampered')->setIsVerified(false);
        $this->em->flush();
        $this->client->loginUser($user);
        $this->resend();
        $link = $this->linkIn($this->lastEmail());

        $this->client->request('GET', preg_replace('/signature=[^&]+/', 'signature=forged', $link));
        $this->client->followRedirect();

        self::assertSelectorTextContains('.alert-danger', 'invalide ou a expiré');
        self::assertFalse($this->user($user->email)->isVerified);
    }

    public function testUnverifiedUsersSeeABannerAndCanAskForANewLink(): void
    {
        $user = $this->createUser('banner')->setIsVerified(false);
        $this->em->flush();
        $this->client->loginUser($user);

        $this->client->request('GET', '/');
        self::assertSelectorTextContains('[aria-label="Adresse e-mail à confirmer"]', $user->email);

        $this->resend();
        self::assertEmailCount(1);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Nouvel e-mail de confirmation envoyé');

        // Asking again right away: no second email (since Symfony 8.2 the count covers the whole test).
        $this->resend();
        self::assertEmailCount(1);
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-warning[role="alert"]', 'Patiente une minute');

        // Reloaded: the requests above went through the same entity manager.
        $verified = $this->user($user->email)->setIsVerified(true);
        $this->em->flush();
        $this->client->loginUser($verified);
        $this->client->request('GET', '/');
        self::assertSelectorNotExists('[aria-label="Adresse e-mail à confirmer"]');
    }

    public function testResendNeedsAValidToken(): void
    {
        $user = $this->createUser('csrf')->setIsVerified(false);
        $this->em->flush();
        $this->client->loginUser($user);

        $this->client->request('POST', '/verify/email/resend', ['_token' => 'nope']);

        self::assertEmailCount(0);
    }

    // --- Password reset --------------------------------------------------

    public function testForgottenPasswordJourney(): void
    {
        $user = $this->createUser('forgot');
        $this->em->flush();

        $crawler = $this->client->request('GET', '/login');
        $this->client->click($crawler->selectLink('Mot de passe oublié ?')->link());
        $this->client->submitForm('Envoyer le lien', ['reset_password_request_form[email]' => $user->email]);

        self::assertEmailCount(1);
        $email = $this->lastEmail();
        self::assertSame('Réinitialise ton mot de passe', $email->getSubject());
        self::assertResponseRedirects('/reset-password/check-email');
        $this->client->followRedirect();
        self::assertSelectorTextContains('h1', 'Vérifie tes e-mails');

        // The token leaves the URL right away.
        $this->client->request('GET', $this->linkIn($email));
        self::assertResponseRedirects('/reset-password/reset');
        $this->client->followRedirect();

        // Mismatch and too short are refused.
        $this->client->submitForm('Enregistrer le mot de passe', [
            'change_password_form[plainPassword][first]' => 'nouveau-mdp',
            'change_password_form[plainPassword][second]' => 'autre-chose',
        ]);
        self::assertSelectorTextContains('body', 'Les deux mots de passe ne correspondent pas');
        $this->client->submitForm('Enregistrer le mot de passe', [
            'change_password_form[plainPassword][first]' => 'court',
            'change_password_form[plainPassword][second]' => 'court',
        ]);
        self::assertSelectorTextContains('body', 'au moins 8 caractères');

        $this->client->submitForm('Enregistrer le mot de passe', [
            'change_password_form[plainPassword][first]' => 'nouveau-mdp',
            'change_password_form[plainPassword][second]' => 'nouveau-mdp',
        ]);
        self::assertResponseRedirects('/login');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-success', 'Ton mot de passe a été modifié');

        $reloaded = $this->user($user->email);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        self::assertTrue($hasher->isPasswordValid($reloaded, 'nouveau-mdp'));
        self::assertTrue($reloaded->isVerified, 'the link proved the address');

        // Single use.
        $this->client->request('GET', $this->linkIn($email));
        $this->client->followRedirect();
        self::assertResponseRedirects('/reset-password');
        $this->client->followRedirect();
        self::assertSelectorTextContains('.alert-danger', 'invalide, a déjà servi ou a expiré');
    }

    public function testTheAnswerDoesNotRevealWhetherAnAccountExists(): void
    {
        $this->client->request('GET', '/reset-password');
        $this->client->submitForm('Envoyer le lien', ['reset_password_request_form[email]' => 'nobody@example.com']);

        self::assertEmailCount(0);
        self::assertResponseRedirects('/reset-password/check-email');
    }

    public function testRequestsAreThrottled(): void
    {
        $user = $this->createUser('throttled');
        $this->em->flush();

        foreach ([1, 2] as $attempt) {
            $this->client->request('GET', '/reset-password');
            $this->client->submitForm('Envoyer le lien', ['reset_password_request_form[email]' => $user->email]);
            self::assertResponseRedirects('/reset-password/check-email', null, "attempt $attempt");
        }

        self::assertCount(1, $this->em->getRepository(ResetPasswordRequest::class)->findBy(['user' => $user]));
    }

    public function testAnUnknownTokenIsRefused(): void
    {
        $this->client->request('GET', '/reset-password/reset/not-a-real-token');
        $this->client->followRedirect();

        self::assertResponseRedirects('/reset-password');
    }

    // --- helpers ---------------------------------------------------------

    private function resend(): void
    {
        $crawler = $this->client->request('GET', '/');
        $this->client->submit($crawler->selectButton('Renvoyer le lien')->form());
    }

    private function lastEmail(): Email
    {
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);

        return $email;
    }

    /** The main button's link of an email, as a path the test client can request. */
    private function linkIn(Email $email): string
    {
        $href = (new Crawler((string) $email->getHtmlBody()))->filter('a')->first()->attr('href');
        self::assertNotNull($href);

        return $href;
    }

    private function user(string $email): User
    {
        $this->em->clear();
        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $email]);
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
