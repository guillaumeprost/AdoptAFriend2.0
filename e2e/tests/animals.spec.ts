import { expect, test } from '@playwright/test';
import { MEMBER, cardNames, openAccountMenu, publishDog, unique } from './support';

test.use({ storageState: MEMBER.state });

test("publier, modifier puis supprimer l'annonce d'un animal", async ({ page }) => {
  const name = `Biscotte ${unique()}`;
  const renamed = `${name} (renommée)`;

  await publishDog(page, name);
  await expect(page.getByRole('link', { name: new RegExp(name) }).first()).toBeVisible();

  // The photo was uploaded and is shown on the animal's page.
  await page.getByRole('link', { name: new RegExp(name) }).first().click();
  const photo = page.getByRole('img', { name: `${name} — photo 1` }).first();
  await expect(photo).toBeVisible();
  expect(await photo.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);

  await page.getByRole('link', { name: `Modifier ${name}` }).click();
  await page.getByRole('textbox', { name: /^Nom/ }).fill(renamed);
  await page.getByRole('button', { name: /Update|Enregistrer/ }).click();
  await expect(page.getByText('Votre animal à été modifié')).toBeVisible();

  await openAccountMenu(page, MEMBER.firstName, 'Mes animaux');
  await page.getByRole('link', { name: new RegExp(renamed.replace(/[()]/g, '\\$&')) }).first().click();
  // Editing without sending a file keeps the photo (#14).
  await expect(page.getByRole('img', { name: `${renamed} — photo 1` }).first()).toBeVisible();
  await page.getByRole('link', { name: `Modifier ${renamed}` }).click();
  page.once('dialog', (dialog) => dialog.accept());
  await page.getByRole('button', { name: "Supprimer l'annonce" }).click();
  await expect(page.getByText('Votre animal à été supprimé')).toBeVisible();

  await page.goto('/animal/search');
  expect(await cardNames(page)).not.toContain(renamed);
});

test("l'espèce choisie d'abord : un seul formulaire, ses propres champs (#34)", async ({ browser }) => {
  const page = await (await browser.newContext({ storageState: MEMBER.state })).newPage();
  await page.goto('/animal/create/dog');
  await page.getByRole('navigation', { name: 'Espèce' }).getByRole('link', { name: 'Chat' }).click();
  await expect(page).toHaveURL(/\/animal\/create\/cat$/);
  await expect(page.getByRole('combobox', { name: 'Mode de vie' })).toBeVisible();
  await expect(page.getByRole('combobox', { name: 'Taille' })).toHaveCount(0);
  await expect(page.locator('form[name="dog"]')).toHaveCount(0);
  await page.context().close();
});
