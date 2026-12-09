import { expect, test, type Browser, type Page } from '@playwright/test';
import { ADOPTER, AdoptionWorkflowMessage, MEMBER, OTHER_ADOPTER, cardNames, lastEmailTo, openAccountMenu, publishDog, unique } from './support';

/**
 * The whole life of an adoption request, from the association publishing an
 * animal to the adoption, with two candidates. Each step builds on the previous one.
 */
test.describe.serial("Demande d'adoption, de la publication à l'adoption", () => {
  const dog = `Pistache ${unique()}`;
  let member: Page;
  let adopter: Page;
  let otherAdopter: Page;

  const asUser = async (browser: Browser, state: string) => (await browser.newContext({ storageState: state })).newPage();

  test.beforeAll(async ({ browser }) => {
    member = await asUser(browser, MEMBER.state);
    adopter = await asUser(browser, ADOPTER.state);
    otherAdopter = await asUser(browser, OTHER_ADOPTER.state);
  });

  test.afterAll(async () => {
    for (const page of [member, adopter, otherAdopter]) await page.context().close();
  });

  test("l'association publie un animal avec une photo", async () => {
    await publishDog(member, dog);
    await member.goto('/animal/search');
    expect(await cardNames(member)).toContain(dog);
  });

  test('un adoptant remplit le questionnaire et envoie sa demande', async () => {
    await adopter.goto('/animal/search');
    await adopter.getByRole('link', { name: new RegExp(dog) }).first().click();
    await adopter.getByRole('link', { name: 'Envoyer ma demande' }).click();

    await adopter.getByRole('radio', { name: /^Maison/ }).check();
    await adopter.getByRole('group', { name: /jardin/ }).getByRole('radio', { name: /^Oui/ }).check();
    await adopter.getByRole('combobox', { name: /^Enfants au foyer/ }).selectOption({ label: 'Enfants de 6 ans et plus' });
    await adopter.getByRole('combobox', { name: /resterait-il seul/ }).selectOption({ label: 'Entre 2 et 4 h' });
    await adopter.getByRole('textbox', { name: /^Ton message/ }).fill(`${dog} a l'air parfait pour notre famille.`);
    await adopter.getByRole('textbox', { name: 'Téléphone' }).fill('06 11 22 33 44');
    await adopter.getByRole('button', { name: 'Envoyer ma demande' }).click();

    await expect(adopter.getByText('Ta demande a été envoyée')).toBeVisible();
    await expect(adopter.getByRole('list', { name: 'Avancement de la demande' })).toBeVisible();
  });

  test("l'adoptant retrouve sa demande au lieu d'un nouveau bouton d'envoi", async () => {
    await adopter.goto('/animal/search');
    await adopter.getByRole('link', { name: new RegExp(dog) }).first().click();
    await expect(adopter.getByRole('link', { name: 'Envoyer ma demande' })).toHaveCount(0);
    await expect(adopter.getByRole('link', { name: 'Voir ma demande' })).toBeVisible();

    await openAccountMenu(adopter, ADOPTER.firstName, 'Mes demandes');
    const row = adopter.getByRole('row', { name: new RegExp(dog) });
    await expect(row).toContainText('Nouvelle');
  });

  test('un second adoptant envoie aussi une demande', async () => {
    await otherAdopter.goto('/animal/search');
    await otherAdopter.getByRole('link', { name: new RegExp(dog) }).first().click();
    await otherAdopter.getByRole('link', { name: 'Envoyer ma demande' }).click();
    await otherAdopter.getByRole('radio', { name: /^Appartement/ }).check();
    await otherAdopter.getByRole('group', { name: /jardin/ }).getByRole('radio', { name: /^Non/ }).check();
    await otherAdopter.getByRole('combobox', { name: /^Enfants au foyer/ }).selectOption({ label: "Pas d'enfant au foyer" });
    await otherAdopter.getByRole('combobox', { name: /resterait-il seul/ }).selectOption({ label: 'Moins de 2 h' });
    await otherAdopter.getByRole('textbox', { name: /^Ton message/ }).fill('Je télétravaille, il ne serait jamais seul.');
    await otherAdopter.getByRole('button', { name: 'Envoyer ma demande' }).click();
    await expect(otherAdopter.getByText('Ta demande a été envoyée')).toBeVisible();
  });

  test("l'association est prévenue sous la cloche et par e-mail (#15)", async () => {
    await member.goto('/');
    await member.getByRole('link', { name: /^Notifications, \d+ non lues?$/ }).click();
    await member.getByRole('link', { name: new RegExp(`Non lue : Nouvelle demande d'adoption pour ${dog}`) }).first().click();
    await expect(member).toHaveURL(/\/adoption-request\/\d+$/);

    const mail = await lastEmailTo(MEMBER.email, `Nouvelle demande d'adoption pour ${dog}`);
    expect(mail.html).toMatch(/souhaite adopter/);
  });

  test("l'association voit les deux demandes à traiter, avec le profil des adoptants", async () => {
    await openAccountMenu(member, MEMBER.firstName, 'Demandes reçues');
    await expect(member.getByRole('heading', { level: 1, name: 'Demandes reçues' })).toBeVisible();

    await member.getByRole('combobox', { name: 'Animal' }).selectOption({ label: dog });
    await member.getByRole('button', { name: 'Filtrer' }).click();

    const rows = member.getByRole('row').filter({ hasText: dog });
    await expect(rows).toHaveCount(2);
    const alex = rows.filter({ hasText: `${ADOPTER.firstName} ${ADOPTER.name}` });
    await expect(alex).toContainText('Maison + jardin');
    await expect(alex).toContainText('06 11 22 33 44');
  });

  test("l'association ajoute une note interne et fait avancer la demande jusqu'à l'adoption", async () => {
    await member.getByRole('row').filter({ hasText: `${ADOPTER.firstName} ${ADOPTER.name}` }).getByRole('link', { name: 'Ouvrir' }).click();
    await expect(member.getByText('Maison, avec jardin ou extérieur clos')).toBeVisible();

    await member.getByRole('textbox', { name: /^Écrire à/ }).fill('Famille très motivée, vérifier la clôture.');
    await member.getByRole('checkbox', { name: /^Note interne/ }).check();
    await member.getByRole('button', { name: 'Envoyer' }).click();
    await expect(member.getByText('Ta note interne a été ajoutée.')).toBeVisible();

    const steps: [string, string | null][] = [
      ['Passer en étude', 'Merci ! Nous vous appelons cette semaine.'],
      ['Prévoir une rencontre', 'Rendez-vous samedi à 10 h au refuge.'],
      ['Accepter la demande', null],
      ["Confirmer l'adoption", null],
    ];
    for (const [action, note] of steps) {
      if (action === "Confirmer l'adoption") {
        // #46: while one family is accepted, the other one waits on the list.
        await expect(member.getByRole('region', { name: /^Liste d'attente pour/ })).toContainText(`${OTHER_ADOPTER.firstName} ${OTHER_ADOPTER.name}`);
        await otherAdopter.goto('/adoption-request/list');
        await otherAdopter.getByRole('row', { name: new RegExp(dog) }).getByRole('link', { name: 'Voir' }).click();
        await expect(otherAdopter.getByText(`Tu es en liste d'attente pour ${dog} (position 1 sur 1).`)).toBeVisible();
      }
      await member.getByRole('radio', { name: action }).check();
      if (note) await member.getByRole('textbox', { name: /^Message à l'adoptant/ }).fill(note);
      await member.getByRole('button', { name: 'Valider' }).click();
      await expect(member.getByRole('alert').filter({ hasText: action === "Confirmer l'adoption" ? 'Félicitations' : "est passée à l'étape" })).toBeVisible();
    }

    await expect(member.getByText(/Félicitations, .* a trouvé une famille/)).toBeVisible();
    await expect(member.getByRole('heading', { level: 1 })).toContainText(`${ADOPTER.firstName} ${ADOPTER.name}`);

    // #44: the pre-filled adoption contract.
    const [download] = await Promise.all([
      member.waitForEvent('download'),
      member.getByRole('link', { name: "Contrat d'adoption (PDF)" }).click(),
    ]);
    expect(download.suggestedFilename()).toMatch(/^contrat-adoption-.+\.pdf$/);
  });

  test("l'adoptant voit l'adoption et les messages, mais pas la note interne", async () => {
    await adopter.goto('/adoption-request/list');
    await adopter.getByRole('row', { name: new RegExp(dog) }).getByRole('link', { name: 'Voir' }).click();

    await expect(adopter.getByRole('main')).toContainText('Adopté !');
    await expect(adopter.getByText('Rendez-vous samedi à 10 h au refuge.')).toBeVisible();
    await expect(adopter.getByText('Famille très motivée')).toHaveCount(0);
  });

  test("l'autre demande est refusée automatiquement, avec un message", async () => {
    await otherAdopter.goto('/adoption-request/list');
    await expect(otherAdopter.getByRole('row', { name: new RegExp(dog) })).toContainText('Refusée');
    await otherAdopter.getByRole('row', { name: new RegExp(dog) }).getByRole('link', { name: 'Voir' }).click();
    await expect(otherAdopter.getByText(AdoptionWorkflowMessage.closedBecauseAdopted)).toBeVisible();
  });

  test("chaque adoptant reçoit la nouvelle sous la cloche (#15)", async () => {
    await adopter.goto('/notifications');
    await expect(adopter.getByRole('link', { name: new RegExp(`Félicitations, ${dog} fait maintenant partie de ta famille`) })).toBeVisible();
    await otherAdopter.goto('/notifications');
    await expect(otherAdopter.getByRole('link', { name: new RegExp(`${dog} a été adopté`) })).toBeVisible();
    expect((await lastEmailTo(OTHER_ADOPTER.email, `${dog} a été adopté`)).html).toContain(AdoptionWorkflowMessage.closedBecauseAdopted.replace("'", '&#039;'));
  });

  test("l'animal adopté disparaît de la recherche", async () => {
    await member.goto('/animal/search');
    expect(await cardNames(member)).not.toContain(dog);
  });
});
