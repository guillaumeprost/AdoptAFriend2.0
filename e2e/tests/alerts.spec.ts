import { expect, test } from '@playwright/test';
import { ADOPTER } from './support';

test.use({ storageState: ADOPTER.state });

/** #37: save a search, find it in "Mes recherches sauvegardées", turn it off, delete it. */
test('un adoptant enregistre sa recherche et gère ses alertes', async ({ page }) => {
  const name = `Chats ${Date.now().toString(36)}`;
  await page.goto('/animal/search?type=cat');
  await page.getByText('Enregistrer cette recherche').click();
  await page.getByRole('textbox', { name: "Nom de l'alerte" }).fill(name);
  await page.getByRole('combobox', { name: 'Me prévenir' }).selectOption({ label: "Dès qu'un animal correspond" });
  await page.getByRole('button', { name: "Créer l'alerte" }).click();

  await expect(page.getByRole('heading', { level: 1, name: 'Mes recherches sauvegardées' })).toBeVisible();
  await expect(page.getByText(`Alerte « ${name} » créée`)).toBeVisible();
  const alert = page.getByRole('region', { name: `Alerte ${name}` });
  await alert.getByRole('switch', { name: 'Alerte active' }).uncheck();
  await alert.getByRole('button', { name: `Enregistrer l'alerte ${name}` }).click();
  await expect(page.getByText(`Alerte « ${name} » enregistrée (désactivée).`)).toBeVisible();

  await page.getByRole('region', { name: `Alerte ${name}` }).getByRole('link', { name: 'Voir les résultats' }).click();
  await expect(page).toHaveURL(/type=cat/);

  await page.goto('/alerts');
  page.once('dialog', (dialog) => dialog.accept());
  await page.getByRole('button', { name: `Supprimer l'alerte ${name}` }).click();
  await expect(page.getByText(`Alerte « ${name} » supprimée.`)).toBeVisible();
});
