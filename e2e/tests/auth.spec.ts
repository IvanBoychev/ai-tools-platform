import { expect, test } from '@playwright/test';

import { authFile, PASSWORD, USERS } from '../support/users';

test.describe('dashboard per role', () => {
  for (const user of USERS) {
    test.describe(user.role, () => {
      test.use({ storageState: authFile(user.role) });

      test(`dashboard greets ${user.role}`, async ({ page }) => {
        await page.goto('/dashboard');

        const greeting = page.getByRole('heading', { level: 1 });
        await expect(greeting).toContainText(`Здравей, ${user.name}!`);

        // The role label is asserted INSIDE the greeting heading, not anywhere
        // in <main>: other text on the page can contain the same words
        // (e.g. the category „Тестване и QA“ contains „QA“), which would make
        // a page-wide check always pass.
        // TODO(Day 3, Stage 4): the redesign moves the role into a role tag next
        // to the heading. Update this assertion to target the greeting block
        // (h1 + role tag), and keep it scoped to that block.
        await expect(greeting).toContainText(user.label);
      });
    });
  }
});

test.describe('invalid login', () => {
  // No stored session: start as a guest.
  test.use({ storageState: { cookies: [], origins: [] } });

  test('shows the Bulgarian error and stays on /login', async ({ page }) => {
    await page.goto('/login');
    // A unique, non-existent email: it never shares a rate-limit bucket with
    // the real accounts, so repeated runs do not hit 429.
    await page.getByLabel('Имейл').fill(`e2e-${Date.now()}@example.test`);
    await page.getByLabel('Парола').fill('wrong-password');
    await page.getByRole('button', { name: 'Вход' }).click();

    // Next.js adds its own role="alert" route announcer, so match by text.
    await expect(
      page.getByRole('alert').filter({ hasText: 'Невалиден имейл или парола.' }),
    ).toBeVisible();
    await expect(page).toHaveURL(/\/login$/);
  });
});
