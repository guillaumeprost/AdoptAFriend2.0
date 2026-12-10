import { expect, test } from '@playwright/test';
import { SHELTER, fixtureCardNames } from './support';

test.describe('Visiteur', () => {
  test('parcourt les animaux et ouvre une fiche', async ({ page }) => {
    const errors: string[] = [];
    page.on('pageerror', (error) => errors.push(error.message));

    await page.goto('/');
    await page.getByRole('navigation').getByRole('link', { name: 'Animaux' }).click();

    await expect(page.getByRole('heading', { level: 1, name: 'Tous les animaux' })).toBeVisible();
    // Oscar is adopted: hidden from the search.
    expect(await fixtureCardNames(page)).toEqual(['Bella', 'Filou', 'Mina', 'Rex']);

    await page.getByRole('link', { name: /Rex/ }).first().click();
    await expect(page.getByRole('heading', { level: 1, name: 'Rex' })).toBeVisible();
    await expect(page.getByRole('main')).toContainText('Mâle');
    await expect(page.getByRole('main')).toContainText('Lyon');
    await expect(page.getByRole('link', { name: SHELTER, exact: true })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Envoyer ma demande' })).toBeVisible();

    expect(errors, 'no JavaScript error').toEqual([]);
  });

  test('filtre par type d\'annonce : adoption ou famille d\'accueil', async ({ page }) => {
    await page.goto('/animal/search');
    const tabs = page.getByRole('list', { name: "Type d'annonce" });

    await tabs.getByRole('link', { name: "À l'adoption" }).click();
    expect(await fixtureCardNames(page)).toEqual(['Bella', 'Filou', 'Rex']);

    await tabs.getByRole('link', { name: "Famille d'accueil" }).click();
    expect(await fixtureCardNames(page)).toEqual(['Bella', 'Mina']);

    await tabs.getByRole('link', { name: 'Tous' }).click();
    expect(await fixtureCardNames(page)).toEqual(['Bella', 'Filou', 'Mina', 'Rex']);
  });

  test('un visiteur non connecté est invité à créer un compte pour envoyer une demande', async ({ page }) => {
    await page.goto('/animal/search');
    await page.getByRole('link', { name: /Bella/ }).first().click();
    await page.getByRole('link', { name: 'Envoyer ma demande' }).click();

    await expect(page).toHaveURL(/\/register/);
    await expect(page.getByText('Crée un compte ou connecte-toi')).toBeVisible();
  });
});

test('le visiteur filtre les annonces des associations et des particuliers (#11)', async ({ page }) => {
  await page.goto('/animal/search');
  const providers = page.getByRole('combobox', { name: 'Proposé par' });
  await page.getByText('Plus de critères').click();
  await providers.selectOption({ label: 'Un particulier' });
  await page.getByRole('button', { name: 'Rechercher', exact: true }).click();
  await expect(page).toHaveURL(/provider=individual/);
  await expect(page.locator('[title="Proposé par"]').filter({ hasText: SHELTER })).toHaveCount(0);

  await page.goto('/animal/search?provider=organisation');
  await expect(page.getByRole('combobox', { name: 'Proposé par' })).toHaveValue('organisation');
  await expect(page.locator('[title="Proposé par"]').filter({ hasText: 'Particulier' })).toHaveCount(0);
  await page.getByRole('link', { name: /Rex/ }).first().click();
  await expect(page.getByLabel('Proposé par une association')).toContainText(SHELTER);
});

test('partage une fiche : liens des réseaux et « Copier le lien » (#77)', async ({ page, context, baseURL }) => {
  await context.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: baseURL });
  await page.goto('/animal/search');
  await page.getByRole('link', { name: /Rex/ }).first().click();

  const share = page.getByRole('group', { name: 'Partager cette page' });
  await expect(share.getByRole('link', { name: /Partager sur WhatsApp/ })).toHaveAttribute('href', /^https:\/\/wa\.me\/\?text=Rex/);
  await share.getByRole('button', { name: 'Copier le lien' }).click();
  await expect(share.getByRole('status')).toHaveText('Lien copié !');
  expect(await page.evaluate(() => navigator.clipboard.readText())).toBe(page.url());
});
