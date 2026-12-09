import { expect, test } from '@playwright/test';
import { MEMBER } from './support';

test.use({ storageState: MEMBER.state });

/** #14: editing an organisation that has a logo used to crash. */
test("l'association change son logo, puis modifie sa fiche sans le perdre", async ({ page }) => {
  await page.goto('/organisation/search');
  await page.getByRole('link', { name: /Refuge des Collines/ }).first().click();
  await page.getByRole('link', { name: 'Modifier', exact: true }).click();

  await page.getByLabel('Logo', { exact: true }).setInputFiles(`${__dirname}/../fixtures/photo.png`);
  await page.getByRole('button', { name: 'Enregistrer les modifications' }).click();
  await expect(page.getByText("Les informations de l'association sont enregistrées.")).toBeVisible();
  const logo = page.getByRole('img', { name: 'Logo actuel de Refuge des Collines' });
  await expect(logo).toBeVisible();
  expect(await logo.evaluate((img: HTMLImageElement) => img.naturalWidth)).toBeGreaterThan(0);
  const stored = await logo.getAttribute('src');

  // A second save without a file: no crash, same logo.
  await page.getByRole('textbox', { name: 'Description' }).fill('Refuge de test, description mise à jour.');
  await page.getByRole('button', { name: 'Enregistrer les modifications' }).click();
  await expect(page.getByText("Les informations de l'association sont enregistrées.")).toBeVisible();
  await expect(page.getByRole('img', { name: 'Logo actuel de Refuge des Collines' })).toHaveAttribute('src', stored!);
});
