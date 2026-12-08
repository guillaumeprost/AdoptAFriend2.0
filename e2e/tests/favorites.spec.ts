import { expect, test } from '@playwright/test';
import { ADOPTER, cardNames } from './support';

test.use({ storageState: ADOPTER.state });

test('ajouter un animal aux favoris depuis la recherche, le retrouver, le retirer', async ({ page }) => {
  await page.goto('/animal/search');
  const card = page.getByRole('link', { name: /Filou/ });
  await card.getByRole('button', { name: 'Ajouter aux favoris' }).click();
  // Handled in JavaScript: the button flips without reloading the page.
  await expect(card.getByRole('button', { name: 'Retirer des favoris' })).toBeVisible();

  await page.getByRole('navigation').getByRole('button', { name: new RegExp(ADOPTER.firstName) }).click();
  await page.getByRole('link', { name: 'Mes favoris' }).click();
  expect(await cardNames(page)).toEqual(['Filou']);

  await page.getByRole('link', { name: /Filou/ }).first().click();
  await page.getByRole('button', { name: 'Retirer de mes favoris' }).click();
  await expect(page.getByRole('button', { name: 'Ajouter à mes favoris' })).toBeVisible();

  await page.goto('/user/favorites');
  expect(await cardNames(page)).toEqual([]);
});
