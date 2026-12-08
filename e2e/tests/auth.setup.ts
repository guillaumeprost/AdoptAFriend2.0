import { test as setup } from '@playwright/test';
import { ADOPTER, MEMBER, OTHER_ADOPTER, logIn } from './support';

// Log in once per account and keep the session for the other tests.
for (const account of [MEMBER, ADOPTER, OTHER_ADOPTER]) {
  setup(`connexion ${account.email}`, async ({ page }) => {
    await logIn(page, account.email);
    await page.context().storageState({ path: account.state });
  });
}
