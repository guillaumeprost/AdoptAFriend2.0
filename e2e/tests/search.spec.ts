import { expect, test, type Page } from '@playwright/test';
import { fixtureCardNames } from './support';

/** Search form (#9): submitted in GET, every criterion optional. */
async function search(page: Page, fill: (page: Page) => Promise<unknown>): Promise<string[]> {
  await page.goto('/animal/search');
  await fill(page);
  await page.getByRole('search').getByRole('button', { name: 'Rechercher' }).click();
  await page.waitForLoadState('networkidle');
  return fixtureCardNames(page);
}

const moreCriteria = (p: Page) => p.getByText('Plus de critères').click();

test.describe('Recherche', () => {
  test('sans critère, montre tous les animaux disponibles', async ({ page }) => {
    expect(await search(page, async () => {})).toEqual(['Bella', 'Filou', 'Mina', 'Rex']);
  });

  test('par espèce', async ({ page }) => {
    expect(await search(page, (p) => p.getByRole('combobox', { name: 'Espèce' }).selectOption({ label: 'Chat' }))).toEqual(['Filou', 'Mina']);
  });

  test('par nom, sans tenir compte des majuscules', async ({ page }) => {
    expect(await search(page, (p) => p.getByRole('textbox', { name: 'Nom' }).fill('rex'))).toEqual(['Rex']);
  });

  test('par sexe', async ({ page }) => {
    expect(await search(page, (p) => p.getByRole('combobox', { name: 'Sexe' }).selectOption({ label: 'Femelle' }))).toEqual(['Bella', 'Mina']);
  });

  test('animaux vaccinés', async ({ page }) => {
    expect(await search(page, async (p) => {
      await moreCriteria(p);
      await p.getByRole('combobox', { name: 'Vacciné' }).selectOption({ label: 'Oui' });
    })).toEqual(['Mina', 'Rex']);
  });

  test('autour d’une ville, avec le rayon', async ({ page }) => {
    expect(await search(page, async (p) => {
      await p.getByRole('textbox', { name: 'Ville ou adresse' }).fill('Lyon');
      await p.getByRole('combobox', { name: 'Dans un rayon de' }).selectOption({ label: '25 km' });
    })).toEqual(['Bella', 'Rex']);
    await expect(page.getByRole('status')).toContainText('à moins de 25 km de Lyon');
  });

  test('les critères restent quand on change d’onglet, et se partagent par l’URL', async ({ page }) => {
    await search(page, (p) => p.getByRole('combobox', { name: 'Espèce' }).selectOption({ label: 'Chien' }));
    await page.getByRole('list', { name: "Type d'annonce" }).getByRole('link', { name: "Famille d'accueil" }).click();
    expect(await fixtureCardNames(page)).toEqual(['Bella']);
    await expect(page.getByRole('combobox', { name: 'Espèce' })).toHaveValue('dog');
    expect(page.url()).toContain('type=dog');
  });

  test('« Effacer les critères » remet tout à zéro', async ({ page }) => {
    await search(page, (p) => p.getByRole('textbox', { name: 'Nom' }).fill('rex'));
    await page.getByRole('link', { name: 'Effacer les critères' }).click();
    expect(await fixtureCardNames(page)).toEqual(['Bella', 'Filou', 'Mina', 'Rex']);
  });
});
