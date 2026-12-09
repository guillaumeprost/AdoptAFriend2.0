import { expect, test } from '@playwright/test';
import { logIn, lastEmailTo, signUp, unique } from './support';

/** #41: confirmation of the email address and "mot de passe oublié", with the real emails. */

test("l'adresse e-mail se confirme avec le lien reçu à l'inscription", async ({ page }) => {
  const email = `confirme-${unique()}@e2e.test`;
  await signUp(page, 'Inès', 'Moreau', email);
  await expect(page.getByText(`Un e-mail de confirmation a été envoyé à ${email}`)).toBeVisible();

  await logIn(page, email);
  const banner = page.getByRole('status', { name: 'Adresse e-mail à confirmer' });
  await expect(banner).toContainText(email);

  const mail = await lastEmailTo(email, 'Confirme ton adresse e-mail');
  expect(mail.html).toContain('Bonjour Inès');
  await page.goto(mail.link);

  await expect(page.getByText('Merci, ton adresse e-mail est confirmée !')).toBeVisible();
  await expect(banner).toHaveCount(0);
});

test('le lien de confirmation peut être renvoyé', async ({ page }) => {
  const email = `renvoi-${unique()}@e2e.test`;
  await signUp(page, 'Hugo', 'Roux', email);
  await logIn(page, email);

  await page.getByRole('button', { name: 'Renvoyer le lien' }).click();
  await expect(page.getByText(`Nouvel e-mail de confirmation envoyé à ${email}`)).toBeVisible();
  await page.getByRole('button', { name: 'Renvoyer le lien' }).click();
  await expect(page.getByText('Patiente une minute')).toBeVisible();
});

test('mot de passe oublié : un nouveau mot de passe avec le lien reçu', async ({ page }) => {
  const email = `oubli-${unique()}@e2e.test`;
  await signUp(page, 'Léa', 'Fabre', email, 'ancien-mot-de-passe');

  await page.goto('/login');
  await page.getByRole('link', { name: 'Mot de passe oublié ?' }).click();
  await page.getByRole('textbox', { name: 'Adresse e-mail' }).fill(email);
  await page.getByRole('button', { name: 'Envoyer le lien' }).click();
  await expect(page.getByRole('heading', { name: 'Vérifie tes e-mails' })).toBeVisible();

  const mail = await lastEmailTo(email, 'Réinitialise ton mot de passe');
  await page.goto(mail.link);
  await expect(page).toHaveURL(/\/reset-password\/reset$/); // token no longer in the URL
  await page.getByRole('textbox', { name: 'Nouveau mot de passe' }).fill('nouveau-mot-de-passe');
  await page.getByRole('textbox', { name: 'Confirme le mot de passe' }).fill('nouveau-mot-de-passe');
  await page.getByRole('button', { name: 'Enregistrer le mot de passe' }).click();
  await expect(page.getByText('Ton mot de passe a été modifié')).toBeVisible();

  await logIn(page, email, 'nouveau-mot-de-passe');
  await expect(page.getByRole('navigation').getByRole('button', { name: /Léa/ })).toBeVisible();

  // The link works only once.
  await page.goto(mail.link);
  await expect(page.getByText('a déjà servi ou a expiré')).toBeVisible();
});
