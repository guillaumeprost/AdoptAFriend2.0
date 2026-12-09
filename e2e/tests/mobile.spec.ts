import { expect, test } from '@playwright/test';
import { ADOPTER } from './support';

// Runs in the "mobile" project (Pixel 7 screen, see playwright.config.ts).
test.use({ storageState: ADOPTER.state });

test('sur téléphone : menu, fiche d\'un animal et envoi d\'une demande', async ({ page }) => {
  await page.goto('/');
  const nav = page.getByRole('navigation');
  await expect(nav.getByRole('link', { name: 'Animaux' })).toBeHidden();

  await nav.getByRole('button', { name: 'Toggle navigation' }).click();
  await nav.getByRole('link', { name: 'Animaux' }).click();

  await page.getByRole('link', { name: /Rex/ }).first().click();
  await expect(page.getByRole('heading', { level: 1, name: 'Rex' })).toBeVisible();
  await page.getByRole('link', { name: 'Envoyer ma demande' }).click();

  await page.getByRole('radio', { name: /^Appartement/ }).check();
  await page.getByRole('group', { name: /jardin/ }).getByRole('radio', { name: /^Non/ }).check();
  await page.getByRole('combobox', { name: /^Enfants au foyer/ }).selectOption({ label: "Pas d'enfant au foyer" });
  await page.getByRole('combobox', { name: /resterait-il seul/ }).selectOption({ label: 'Entre 2 et 4 h' });
  await page.getByRole('textbox', { name: /^Ton message/ }).fill('Envoyé depuis mon téléphone.');
  await page.getByRole('button', { name: 'Envoyer ma demande' }).click();

  await expect(page.getByText('Ta demande a été envoyée')).toBeVisible();
  // Nothing wider than the screen.
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(overflow).toBeLessThanOrEqual(0);
});

// #102: without a viewport tag, phones laid the page out 980px wide: 3 shrunken columns.
test('sur téléphone : les cartes sont sur une colonne', async ({ page }) => {
  for (const path of ['/', '/animal/search', '/organisation/search']) {
    await page.goto(path);
    const lefts = await page.locator('.row-cols-1').first().locator(':scope > *').evaluateAll(
      (cards) => [...new Set(cards.map((card) => Math.round(card.getBoundingClientRect().left)))],
    );
    expect(lefts, `${path}: one column`).toHaveLength(1);
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(overflow, `${path}: nothing wider than the screen`).toBeLessThanOrEqual(0);
  }
});
