import { expect, test } from '@playwright/test';
import { SUPER_ADMIN, logIn, signUp, unique } from './support';

/** #49: the platform team's back-office. */
test("le super admin désactive un compte, qui ne peut plus se connecter, puis le réactive", async ({ browser }) => {
  const email = `suspect-${unique()}@e2e.test`;
  const user = await (await browser.newContext()).newPage();
  await signUp(user, 'Max', 'Suspect', email);

  const admin = await (await browser.newContext()).newPage();
  await logIn(admin, SUPER_ADMIN.email);
  await admin.getByRole('navigation').getByRole('button', { name: new RegExp(SUPER_ADMIN.firstName) }).click();
  await admin.locator('.dropdown-menu.show').getByRole('link', { name: 'Administration' }).click();
  await expect(admin.getByRole('heading', { level: 1, name: 'Tableau de bord' })).toBeVisible();

  await admin.getByRole('navigation', { name: 'Administration' }).getByRole('link', { name: 'Utilisateurs' }).click();
  await admin.getByRole('searchbox', { name: 'Rechercher un utilisateur' }).fill(email);
  await admin.getByRole('button', { name: 'Rechercher' }).click();
  admin.once('dialog', (dialog) => dialog.accept());
  const row = admin.getByRole('row', { name: new RegExp(email) });
  await row.getByRole('button', { name: /^Actions pour/ }).click();
  await row.getByRole('button', { name: 'Désactiver' }).click();
  await expect(admin.getByText(`Le compte de ${email} est désactivé.`)).toBeVisible();

  await user.goto('/login');
  await user.getByRole('textbox', { name: /^Email/ }).fill(email);
  await user.getByRole('textbox', { name: /^Mot de passe/ }).fill('e2e-password');
  await user.getByRole('button', { name: 'Se connecter' }).click();
  await expect(user.getByText('Ce compte a été désactivé')).toBeVisible();

  await row.getByRole('button', { name: /^Actions pour/ }).click();
  await row.getByRole('button', { name: 'Réactiver' }).click();
  await expect(admin.getByText(`Le compte de ${email} est réactivé.`)).toBeVisible();
  await logIn(user, email);

  // Both actions are in the audit log.
  await admin.getByRole('navigation', { name: 'Administration' }).getByRole('link', { name: 'Journal des actions' }).click();
  await expect(admin.getByRole('row', { name: new RegExp(`user\\.disable.*${email}`) })).toBeVisible();
  await expect(admin.getByRole('row', { name: new RegExp(`user\\.enable.*${email}`) })).toBeVisible();
});

test("un utilisateur ordinaire n'a pas accès à l'administration", async ({ page }) => {
  await logIn(page, 'adoptant@e2e.test');
  const response = await page.goto('/admin');
  expect(response?.status()).toBe(403);
});
