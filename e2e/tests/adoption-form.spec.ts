import { expect, test, type Page } from '@playwright/test';
import { PASSWORD, logIn, publishDog, unique } from './support';

/** Signs up a new account (kept local: support.ts gains a shared one with #41). */
async function signUp(page: Page, firstName: string, name: string, email: string): Promise<void> {
  await page.goto('/register');
  await page.getByRole('textbox', { name: /^Nom/ }).fill(name);
  await page.getByRole('textbox', { name: /^Prénom/ }).fill(firstName);
  await page.getByRole('textbox', { name: /^Email/ }).fill(email);
  await page.getByRole('textbox', { name: /^Mot de passe/ }).fill(PASSWORD);
  await page.getByRole('checkbox', { name: /conditions d'utilisation/ }).check();
  await page.getByRole('button', { name: 'Créer mon compte' }).click();
  await expect(page.getByText(`Bienvenue ${firstName} ${name}`)).toBeVisible();
}

/**
 * #35: an association writes its own request form, an adopter answers it.
 * Uses its own association, so the shared fixture shelter keeps the standard questionnaire.
 */
test("une association compose son formulaire, l'adoptant y répond", async ({ browser }) => {
  const id = unique();
  const shelterName = `Refuge Formulaire ${id}`;
  const dog = `Caramel ${id}`;

  // A new association with one dog.
  const member: Page = await (await browser.newContext()).newPage();
  await signUp(member, 'Rose', 'Benoît', `rose-${id}@e2e.test`);
  await logIn(member, `rose-${id}@e2e.test`);
  await member.goto('/organisation/create');
  await member.getByRole('textbox', { name: /^Nom/ }).fill(shelterName);
  await member.getByRole('textbox', { name: 'Description' }).fill('Une association pour tester les formulaires.');
  await member.getByRole('button', { name: 'Créer mon association' }).click();
  // Guided creation (#126): the next steps can be skipped.
  await expect(member.getByRole('heading', { level: 1, name: 'Localisation' })).toBeVisible();
  await publishDog(member, dog);

  // The form editor, with JavaScript: add, type, reorder.
  await member.goto('/organisation/dashboard');
  await member.getByRole('link', { name: 'Formulaires de demande' }).click();
  await member.getByRole('link', { name: 'Nouveau formulaire' }).click();
  await member.getByRole('textbox', { name: 'Titre' }).fill('Questions du refuge');

  const questions = member.locator('fieldset').filter({ has: member.getByText(/^Question \d+$/) });
  await questions.nth(0).getByRole('textbox', { name: 'Question' }).fill('Votre téléphone');
  await questions.nth(0).getByRole('combobox', { name: 'Type de réponse' }).selectOption({ label: 'Téléphone' });
  await expect(questions.nth(0).getByRole('textbox', { name: /Choix possibles/ })).toBeHidden();

  await member.getByRole('button', { name: '+ Ajouter une question' }).click();
  await expect(questions).toHaveCount(2);
  await questions.nth(1).getByRole('textbox', { name: 'Question' }).fill('Votre logement ?');
  await questions.nth(1).getByRole('combobox', { name: 'Type de réponse' }).selectOption({ label: 'Liste déroulante (un choix)' });
  await questions.nth(1).getByRole('textbox', { name: /Choix possibles/ }).fill('Maison\nAppartement');
  await questions.nth(1).getByRole('checkbox', { name: 'Réponse obligatoire' }).check();
  await questions.nth(1).getByRole('button', { name: '↑ Monter' }).click();
  await expect(questions.nth(0).getByRole('textbox', { name: 'Question' })).toHaveValue('Votre logement ?');

  await member.getByRole('button', { name: 'Enregistrer le formulaire' }).click();
  await expect(member.getByText('Formulaire créé')).toBeVisible();
  await member.getByRole('button', { name: 'Activer Questions du refuge' }).click();
  await expect(member.getByRole('row', { name: /Questions du refuge/ })).toContainText('Actif');

  // An adopter answers it.
  const adopter: Page = await (await browser.newContext()).newPage();
  await signUp(adopter, 'Paul', 'Girard', `paul-${id}@e2e.test`);
  await logIn(adopter, `paul-${id}@e2e.test`);
  await adopter.goto('/animal/search');
  await adopter.getByRole('link', { name: new RegExp(dog) }).first().click();
  await adopter.getByRole('link', { name: 'Envoyer ma demande' }).click();
  await expect(adopter.getByRole('heading', { name: 'Questions du refuge' })).toBeVisible();
  await expect(adopter.getByRole('radio', { name: /^Maison/ })).toHaveCount(0); // not the standard questionnaire

  const fields = adopter.locator('form[name="custom_demand"]');
  await fields.getByRole('combobox', { name: /Votre logement/ }).selectOption('Appartement');
  await fields.getByRole('textbox', { name: 'Votre téléphone' }).fill('07 00 00 00 01');
  await fields.getByRole('textbox', { name: /^Ton message/ }).fill(`${dog} serait si bien chez nous.`);
  await adopter.getByRole('button', { name: 'Envoyer ma demande' }).click();
  await expect(adopter.getByText('Ta demande a été envoyée')).toBeVisible();

  // The association reads the answers.
  await member.goto('/adoption-request/received');
  await member.getByRole('row', { name: new RegExp(dog) }).getByRole('link').last().click();
  const answers = member.getByRole('definition');
  await expect(member.getByRole('term').filter({ hasText: 'Votre logement ?' })).toBeVisible();
  await expect(answers.filter({ hasText: 'Appartement' })).toBeVisible();
  await expect(member.getByRole('link', { name: '07 00 00 00 01' })).toBeVisible();
});
