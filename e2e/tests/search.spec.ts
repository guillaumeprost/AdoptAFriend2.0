import { expect, test, type Page } from '@playwright/test';
import { fixtureCardNames } from './support';

/**
 * Search form. Submitting it currently returns no animal at all, whatever the
 * criteria (empty selects and unchecked boxes become filters): see issue #9.
 * These tests describe the expected behaviour and are marked as failing until
 * it is fixed; once they pass, Playwright reports it and the marks must go.
 */
const KNOWN_BUG = 'Filtres de recherche cassés : https://github.com/guillaumeprost/AdoptAFriend2.0/issues/9';

async function search(page: Page, fill: (page: Page) => Promise<void>): Promise<string[]> {
  await page.goto('/animal/search');
  await fill(page);
  await page.getByRole('button', { name: 'Rechercher' }).click();
  await page.waitForLoadState('networkidle');
  return fixtureCardNames(page);
}

test.describe('Recherche', () => {
  test('sans critère, montre tous les animaux disponibles', async ({ page }) => {
    test.fail(true, KNOWN_BUG);
    expect(await search(page, async () => {})).toEqual(['Bella', 'Filou', 'Mina', 'Rex']);
  });

  test('par espèce', async ({ page }) => {
    test.fail(true, KNOWN_BUG);
    expect(await search(page, (p) => p.getByRole('combobox', { name: /^Type/ }).selectOption({ label: 'Chat' }).then())).toEqual(['Filou', 'Mina']);
  });

  test('par nom, sans tenir compte des majuscules', async ({ page }) => {
    test.fail(true, KNOWN_BUG);
    expect(await search(page, (p) => p.getByRole('textbox', { name: 'Nom' }).fill('rex'))).toEqual(['Rex']);
  });

  test('par sexe', async ({ page }) => {
    test.fail(true, KNOWN_BUG);
    expect(await search(page, (p) => p.getByRole('combobox', { name: 'Sexe' }).selectOption({ label: 'Femelle' }).then())).toEqual(['Bella', 'Mina']);
  });

  test('animaux vaccinés', async ({ page }) => {
    test.fail(true, KNOWN_BUG);
    expect(await search(page, (p) => p.getByRole('checkbox', { name: 'Vacciné ?' }).check())).toEqual(['Mina', 'Rex']);
  });
});
