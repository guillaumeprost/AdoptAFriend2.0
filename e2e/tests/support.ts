import { expect, type Page } from '@playwright/test';

/** Accounts from tests/E2e/E2eFixtures.php. */
export const PASSWORD = 'e2e-password';
export const MEMBER = { email: 'membre@e2e.test', firstName: 'Camille', name: 'Martin', state: '.auth/member.json' };
export const ADOPTER = { email: 'adoptant@e2e.test', firstName: 'Alex', name: 'Durand', state: '.auth/adopter.json' };
export const OTHER_ADOPTER = { email: 'adoptant2@e2e.test', firstName: 'Sam', name: 'Petit', state: '.auth/other-adopter.json' };
export const SHELTER = 'Refuge des Collines';

export async function logIn(page: Page, email: string, password = PASSWORD): Promise<void> {
  await page.goto('/login');
  await page.getByRole('textbox', { name: /^Email/ }).fill(email);
  await page.getByRole('textbox', { name: /^Mot de passe/ }).fill(password);
  await page.getByRole('button', { name: 'Se connecter' }).click();
  await expect(page).not.toHaveURL(/\/login/);
}

/** Names on the animal cards of the current page, sorted. */
export async function cardNames(page: Page): Promise<string[]> {
  const names = await page.locator('.aaf-petcard__name').allInnerTexts();
  return names.map((n) => n.trim()).sort();
}

/** The animals of tests/E2e/E2eFixtures.php (other tests publish more). */
export const FIXTURE_ANIMALS = ['Bella', 'Filou', 'Mina', 'Oscar', 'Rex'];

/** Fixture animals among the cards of the current page, sorted. */
export async function fixtureCardNames(page: Page): Promise<string[]> {
  return (await cardNames(page)).filter((name) => FIXTURE_ANIMALS.includes(name));
}

/** Unique suffix, so data created by a test never collides with another run's. */
export const unique = () => Date.now().toString(36);

/** Publishes a dog through the "Ajouter un animal" form, as the logged-in user. */
export async function publishDog(page: Page, name: string): Promise<void> {
  await page.goto('/animal/create/dog');
  const form = page.getByRole('tabpanel', { name: 'Chien' });
  await form.getByRole('textbox', { name: /^Nom/ }).fill(name);
  await form.getByRole('combobox', { name: 'Sexe' }).selectOption({ label: 'Mâle' });
  await form.getByRole('textbox', { name: /^Description/ }).fill(`${name} est un chien joyeux qui adore les balades.`);
  await form.locator('input[type="file"]').setInputFiles(`${__dirname}/../fixtures/photo.png`);
  await form.getByRole('textbox', { name: /^Adresse/ }).fill('20 Rue Mercière');
  await form.getByRole('textbox', { name: /^Code postal/ }).fill('69002');
  await form.getByRole('textbox', { name: /^Ville/ }).fill('Lyon');
  await form.getByRole('checkbox', { name: 'Vacciné ?' }).check();
  await form.getByRole('button', { name: "Publier l'annonce" }).click();
  await expect(page.getByText('Votre animal à été ajouté')).toBeVisible();
}

/** Opens the menu of the logged-in user and follows one of its links. */
export async function openAccountMenu(page: Page, firstName: string, link: string): Promise<void> {
  await page.getByRole('navigation').getByRole('button', { name: new RegExp(firstName) }).click();
  await page.getByRole('link', { name: link }).click();
}

/** Messages written by the app itself (src/Service/AdoptionWorkflow.php). */
export const AdoptionWorkflowMessage = {
  closedBecauseAdopted: "L'animal a été adopté par une autre famille. Merci pour ta demande !",
};

/** Creates an account through the sign-up form and logs in with it. */
export async function signUpAndLogIn(page: Page, firstName: string, name: string): Promise<string> {
  const email = `${firstName.toLowerCase()}-${unique()}@e2e.test`;
  await page.goto('/register');
  await page.getByRole('textbox', { name: /^Nom/ }).fill(name);
  await page.getByRole('textbox', { name: /^Prénom/ }).fill(firstName);
  await page.getByRole('textbox', { name: /^Email/ }).fill(email);
  await page.getByRole('textbox', { name: /^Mot de passe/ }).fill(PASSWORD);
  await page.getByRole('checkbox', { name: /conditions d'utilisation/ }).check();
  await page.getByRole('button', { name: 'Créer mon compte' }).click();
  await expect(page.getByText(`Bienvenue ${firstName} ${name}`)).toBeVisible();
  await logIn(page, email);
  return email;
}
