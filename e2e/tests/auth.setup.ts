import { expect, test as setup } from '@playwright/test';

import { authFile, PASSWORD, USERS } from '../support/users';

// Logs in once per role through the real UI and saves the cookies, so the
// other tests start already logged in (storageState). Login is rate limited
// (5 per minute per email), so it must not be repeated in every test.
for (const user of USERS) {
  setup(`log in as ${user.role}`, async ({ page }) => {
    await page.goto('/login');
    await page.getByLabel('Имейл').fill(user.email);
    await page.getByLabel('Парола').fill(PASSWORD);
    await page.getByRole('button', { name: 'Вход' }).click();

    await expect(page).toHaveURL(/\/dashboard$/);
    await expect(page.getByRole('heading', { level: 1 })).toContainText(`Здравей, ${user.name}!`);

    await page.context().storageState({ path: authFile(user.role) });
  });
}
