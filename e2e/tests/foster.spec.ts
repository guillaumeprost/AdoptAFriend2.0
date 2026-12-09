import { expect, test, type Page } from '@playwright/test';
import { MEMBER, OTHER_ADOPTER, ADOPTER, publishDog, unique } from './support';

/** #33: a foster request, from the offer to the end of the foster, on a dedicated animal. */
test.describe.serial("Famille d'accueil", () => {
  const dog = `Plume ${unique()}`;
  let member: Page;
  let fosterer: Page;
  let adopter: Page;

  test.beforeAll(async ({ browser }) => {
    member = await (await browser.newContext({ storageState: MEMBER.state })).newPage();
    fosterer = await (await browser.newContext({ storageState: OTHER_ADOPTER.state })).newPage();
    adopter = await (await browser.newContext({ storageState: ADOPTER.state })).newPage();
  });

  test.afterAll(async () => {
    for (const page of [member, fosterer, adopter]) await page.context().close();
  });

  test("l'association publie un animal qui cherche aussi une famille d'accueil", async () => {
    await publishDog(member, dog);
    await member.goto('/animal/search');
    await member.getByRole('link', { name: new RegExp(dog) }).first().click();
    await member.getByRole('link', { name: new RegExp(`Modifier ${dog}`) }).click();
    await member.getByRole('checkbox', { name: "Cherche une famille d'accueil" }).check();
    await member.getByRole('button', { name: 'Update' }).click();
    await expect(member.getByText('Votre animal à été modifié')).toBeVisible();
  });

  test("une famille propose un accueil avec son questionnaire", async () => {
    await fosterer.goto('/animal/search');
    await fosterer.getByRole('link', { name: new RegExp(dog) }).first().click();
    await expect(fosterer.getByRole('link', { name: 'Envoyer ma demande' })).toBeVisible();
    await fosterer.getByRole('link', { name: 'Proposer un accueil' }).click();
    await expect(fosterer.getByRole('heading', { level: 1 })).toHaveText(`Propose d'accueillir ${dog}`);

    await fosterer.getByRole('radio', { name: /^Maison/ }).check();
    await fosterer.getByRole('group', { name: /jardin/ }).getByRole('radio', { name: /^Oui/ }).check();
    await fosterer.getByRole('combobox', { name: /^Enfants au foyer/ }).selectOption({ label: "Pas d'enfant au foyer" });
    await fosterer.getByRole('combobox', { name: /resterait-il seul/ }).selectOption({ label: 'Moins de 2 h' });
    await fosterer.getByRole('radio', { name: '1 à 3 mois' }).check();
    const nextWeek = new Date(Date.now() + 7 * 864e5).toISOString().slice(0, 10);
    await fosterer.getByLabel('Disponible à partir du').fill(nextWeek);
    await fosterer.getByRole('group', { name: /vétérinaire/ }).getByRole('radio', { name: 'Oui' }).check();
    await fosterer.getByRole('textbox', { name: /^Ton message/ }).fill(`Nous pouvons accueillir ${dog} cet été.`);
    await fosterer.getByRole('button', { name: 'Envoyer ma demande' }).click();

    await expect(fosterer.getByText('Ta demande a été envoyée')).toBeVisible();
    await expect(fosterer.getByRole('heading', { level: 1 })).toHaveText("Ta proposition d'accueil");
  });

  test("l'association filtre les accueils et démarre l'accueil", async () => {
    await member.goto('/adoption-request/received?kind=foster');
    await member.getByRole('row', { name: new RegExp(dog) }).getByRole('link').last().click();
    await expect(member.getByText('1 à 3 mois')).toBeVisible();

    for (const action of ['Passer en étude', "Démarrer l'accueil"]) {
      await member.getByRole('radio', { name: action }).check();
      await member.getByRole('button', { name: 'Valider' }).click();
      await expect(member.getByRole('alert').filter({ hasText: "est passée à l'étape" })).toBeVisible();
    }
    await expect(member.getByRole('radio', { name: "Terminer l'accueil" })).toBeVisible();
  });

  test("pendant l'accueil, l'animal reste adoptable", async () => {
    await adopter.goto('/animal/search');
    await adopter.getByRole('link', { name: new RegExp(dog) }).first().click();
    await expect(adopter.getByRole('main')).toContainText("En famille d'accueil");
    await expect(adopter.getByRole('link', { name: 'Envoyer ma demande' })).toBeVisible();
    await expect(adopter.getByRole('link', { name: 'Proposer un accueil' })).toHaveCount(0);
  });

  test("la famille d'accueil adopte, sans nouvelle demande", async () => {
    await member.reload();
    await member.getByRole('radio', { name: "Confirmer l'adoption" }).check();
    await member.getByRole('button', { name: 'Valider' }).click();
    await expect(member.getByText(/Félicitations, .* a trouvé une famille/)).toBeVisible();
  });
});
