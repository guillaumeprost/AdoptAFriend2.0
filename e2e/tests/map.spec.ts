import { expect, test } from '@playwright/test';

/** #38: the map of the search results. */
test('la carte montre les animaux trouvés et ouvre leur fiche', async ({ page }) => {
  // No call to OpenStreetMap from the tests: tiles are not needed to check the markers.
  await page.route('https://*.tile.openstreetmap.org/**', (route) => route.abort());
  const errors: string[] = [];
  page.on('pageerror', (error) => errors.push(error.message));

  await page.goto('/animal/search?name=Rex');
  await page.getByRole('navigation', { name: 'Affichage' }).getByRole('link', { name: 'Carte' }).click();
  await expect(page).toHaveURL(/view=map/);
  await expect(page.getByRole('region', { name: 'Carte des animaux' })).toBeVisible();
  await expect(page.getByRole('status').filter({ hasText: 'sur la carte' })).toHaveText(/^1 animal sur la carte/);

  await page.getByRole('button', { name: 'Rex' }).click();
  await page.locator('.leaflet-popup').getByRole('link', { name: /Rex/ }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Rex' })).toBeVisible();

  // Searching again from the map stays on the map.
  await page.goto('/animal/search?view=map');
  await page.getByRole('button', { name: 'Rechercher', exact: true }).click();
  await expect(page).toHaveURL(/view=map/);
  expect(errors).toEqual([]);
});
