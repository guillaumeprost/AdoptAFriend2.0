import { expect, test } from '@playwright/test';
import { ADOPTER, SUPER_ADMIN, logIn, publishDog, MEMBER, unique } from './support';

/** #43: a visitor reports a listing; the moderators hide it. */
test("un signalement arrive en modération, qui masque l'annonce", async ({ browser }) => {
  const dog = `Suspect ${unique()}`;
  const member = await (await browser.newContext({ storageState: MEMBER.state })).newPage();
  await publishDog(member, dog);

  const adopter = await (await browser.newContext({ storageState: ADOPTER.state })).newPage();
  await adopter.goto('/animal/search');
  await adopter.getByRole('link', { name: new RegExp(dog) }).first().click();
  const animalUrl = adopter.url();
  await adopter.getByRole('link', { name: 'Signaler cette annonce' }).click();
  await adopter.getByRole('radio', { name: /^Fraude/ }).check();
  await adopter.getByRole('textbox', { name: 'Ce qui ne va pas' }).fill('On me demande un virement avant toute rencontre.');
  await adopter.getByRole('button', { name: 'Envoyer le signalement' }).click();
  await expect(adopter.getByText('Merci, ton signalement a été transmis')).toBeVisible();

  const admin = await (await browser.newContext()).newPage();
  await logIn(admin, SUPER_ADMIN.email);
  await admin.goto('/admin');
  await admin.getByRole('navigation', { name: 'Administration' }).getByRole('link', { name: 'Signalements' }).click();
  const row = admin.getByRole('row', { name: new RegExp(dog) });
  await expect(row).toContainText('Fraude');
  await expect(row).toContainText(ADOPTER.email);
  admin.once('dialog', (dialog) => dialog.accept());
  await row.getByRole('button', { name: /^Actions pour/ }).click();
  await row.getByRole('button', { name: "Masquer l'annonce" }).click();
  await expect(admin.getByText(`L'annonce de ${dog} est masquée`)).toBeVisible();

  const response = await adopter.goto(animalUrl);
  expect(response?.status()).toBe(404);
  for (const page of [member, adopter, admin]) await page.context().close();
});
