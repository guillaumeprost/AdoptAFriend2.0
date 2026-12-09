import { expect, test } from '@playwright/test';
import { MEMBER, SHELTER, openAccountMenu, signUpAndLogIn } from './support';

test("rejoindre une association : la demande est validée par un membre", async ({ browser }) => {
  const candidate = await (await browser.newContext()).newPage();
  const member = await (await browser.newContext({ storageState: MEMBER.state })).newPage();

  // A volunteer asks to join, with a message.
  await signUpAndLogIn(candidate, 'Lou', 'Bénévole');
  await candidate.getByRole('navigation').getByRole('link', { name: 'Associations' }).click();
  await candidate.getByRole('link', { name: new RegExp(SHELTER) }).first().click();
  await candidate.getByRole('link', { name: "Rejoindre l'association" }).click();
  await candidate.getByRole('textbox', { name: /Un mot pour te présenter/ }).fill('Je promène les chiens du refuge le samedi.');
  await candidate.getByRole('button', { name: "Envoyer ma demande d'adhésion" }).click();
  await expect(candidate.getByRole('alert')).toContainText('Ta demande a été envoyée');
  await expect(candidate.getByText(/Demande envoyée le/)).toBeVisible();

  // Not a member yet: no access to the association's requests.
  await candidate.goto('/organisation/team');
  await expect(candidate).not.toHaveURL(/\/organisation\/team/);

  // A member sees it on the dashboard, then accepts it on the team page.
  await member.goto('/organisation/dashboard');
  await member.getByRole('link', { name: /Équipe.*1 demande/ }).click();
  const pending = member.getByRole('region', { name: /Demandes d'adhésion/ });
  await expect(pending).toContainText('Je promène les chiens du refuge le samedi.');
  await pending.getByRole('button', { name: 'Accepter Lou Bénévole' }).click();
  await expect(member.getByRole('alert')).toContainText("Lou Bénévole fait maintenant partie de l'équipe");
  await expect(member.getByRole('region', { name: /Membres/ })).toContainText('Lou Bénévole');

  // Now a member: the association's requests and team are open to them.
  await candidate.goto('/');
  await openAccountMenu(candidate, 'Lou', 'Demandes reçues');
  await expect(candidate.getByRole('heading', { level: 1, name: 'Demandes reçues' })).toBeVisible();
  await candidate.goto('/organisation/team');
  await expect(candidate.getByRole('heading', { level: 1, name: 'Équipe' })).toBeVisible();
  // #32: a new member is a volunteer: no team management, no association editing.
  await expect(candidate.getByRole('listitem', { name: /^Lou / })).toContainText('Bénévole');
  await expect(candidate.getByRole('combobox', { name: /^Rôle de/ })).toHaveCount(0);

  // An administrator promotes them.
  await member.goto('/organisation/team');
  await member.getByRole('combobox', { name: /^Rôle de Lou/ }).selectOption({ label: 'Administrateur' });
  await member.getByRole('button', { name: /^Changer le rôle de Lou/ }).click();
  await expect(member.getByText(/Lou .* est maintenant administrateur\./)).toBeVisible();
  await candidate.reload();
  await expect(candidate.getByRole('combobox', { name: /^Rôle de/ }).first()).toBeVisible();

  await candidate.context().close();
  await member.context().close();
});
