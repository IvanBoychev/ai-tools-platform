import type { Page } from '@playwright/test';

import { allowErrors, expect, GUEST_SESSION_PROBE, test as setup } from '../support/fixtures';

import { ApiClient } from '../support/api';
import { freshTotp, OWNER_TOTP_SECRET } from '../support/totp';
import { authFile, gotoLogin, OWNER, OWNER_LOGOUT_FILE, PASSWORD, USERS } from '../support/users';

// Logs in once per role through the real UI and saves the cookies, so the
// other tests start already logged in (storageState). Login is rate limited
// (5 per minute per email), so it must not be repeated in every test.
// The login page is opened as a guest.
setup.use({ expectedConsoleErrors: allowErrors(GUEST_SESSION_PROBE) });

// The owner always has 2FA: the password step is followed by the code step. This function and the
// owner login below are the ONLY places that submit a valid owner code (see support/totp.ts:
// replay protection).
async function logInAsOwner(page: Page, statePath: string): Promise<void> {
  await gotoLogin(page);
  await page.getByLabel('Имейл').fill(OWNER.email);
  await page.getByLabel('Парола').fill(PASSWORD);
  await page.getByRole('button', { name: 'Вход' }).click();

  await expect(page.getByRole('heading', { name: 'Двуфакторна проверка' })).toBeVisible();
  const code = await freshTotp('owner', OWNER_TOTP_SECRET);
  await page.getByLabel('Код за удостоверяване').fill(code);
  await page.getByRole('button', { name: 'Потвърди' }).click();

  await expect(page).toHaveURL(/\/dashboard$/);
  await expect(page.getByRole('heading', { level: 1 })).toContainText(`Здравей, ${OWNER.name}!`);
  await page.context().storageState({ path: statePath });
}

// A second owner session, used only by the logout test: logging out ends the session on the server,
// which must not kill `owner.json` that every other owner test shares. It is the owner's 2nd login
// of the run (the limit is 5 per minute).
setup('log in as owner for the logout test', async ({ page }) => {
  await logInAsOwner(page, OWNER_LOGOUT_FILE);
});

for (const user of USERS) {
  setup(`log in as ${user.role}`, async ({ page }) => {
    if (user.role === 'owner') {
      await logInAsOwner(page, authFile('owner'));
    } else {
      await gotoLogin(page);
      await page.getByLabel('Имейл').fill(user.email);
      await page.getByLabel('Парола').fill(PASSWORD);
      await page.getByRole('button', { name: 'Вход' }).click();
      await expect(page).toHaveURL(/\/dashboard$/);
      await expect(page.getByRole('heading', { level: 1 })).toContainText(`Здравей, ${user.name}!`);
      await page.context().storageState({ path: authFile(user.role) });
    }

    if (user.role === 'owner') {
      // A killed earlier run (or a manual try) can leave the policy on `all`: then every role that
      // logs in below would be sent to the 2FA setup instead of the dashboard. The owner is the
      // first user, so this runs before any of them.
      const api = await ApiClient.as('owner');
      try {
        if ((await api.twoFactorPolicy()) !== 'owner') {
          await api.setTwoFactorPolicy('owner');
        }
      } finally {
        await api.dispose();
      }
    }
  });
}
