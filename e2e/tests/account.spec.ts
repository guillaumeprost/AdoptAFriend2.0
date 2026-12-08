import { expect, test } from '@playwright/test';
import { logIn, unique } from './support';

test('créer un compte, se connecter puis se déconnecter', async ({ page }) => {
  const email = `nouveau-${unique()}@e2e.test`;

  await page.goto('/');
  await page.getByRole('link', { name: "S'inscrire" }).click();
  await page.getByRole('textbox', { name: /^Nom/ }).fill('Lefèvre');
  await page.getByRole('textbox', { name: /^Prénom/ }).fill('Jeanne');
  await page.getByRole('textbox', { name: /^Email/ }).fill(email);
  await page.getByRole('textbox', { name: /^Mot de passe/ }).fill('un-mot-de-passe');
  await page.getByRole('checkbox', { name: /conditions d'utilisation/ }).check();
  await page.getByRole('button', { name: 'Créer mon compte' }).click();

  await expect(page.getByText('Bienvenue Jeanne Lefèvre')).toBeVisible();

  await logIn(page, email, 'un-mot-de-passe');
  const account = page.getByRole('navigation').getByRole('button', { name: /Jeanne/ });
  await expect(account).toBeVisible();

  await account.click();
  await page.getByRole('link', { name: 'Se déconnecter' }).click();
  await expect(page.getByRole('navigation').getByRole('link', { name: 'Se connecter' })).toBeVisible();
});

test('un mauvais mot de passe est refusé', async ({ page }) => {
  await page.goto('/login');
  await page.getByRole('textbox', { name: /^Email/ }).fill('membre@e2e.test');
  await page.getByRole('textbox', { name: /^Mot de passe/ }).fill('mauvais');
  await page.getByRole('button', { name: 'Se connecter' }).click();

  await expect(page).toHaveURL(/\/login/);
  await expect(page.getByRole('navigation').getByRole('link', { name: 'Se connecter' })).toBeVisible();
});
