import { allowErrors, expect, GUEST_SESSION_PROBE, test } from '../support/fixtures';
import { authFile, gotoLogin, OWNER_LOGOUT_FILE, PASSWORD, USERS } from '../support/users';

test.describe('dashboard per role', () => {
  for (const user of USERS) {
    test.describe(user.role, () => {
      test.use({ storageState: authFile(user.role) });

      test(`dashboard greets ${user.role}`, async ({ page }) => {
        await page.goto('/dashboard');

        const greeting = page.getByRole('heading', { level: 1 });
        await expect(greeting).toContainText(`Здравей, ${user.name}!`);

        // The role label is asserted INSIDE the greeting block (h1 + role tag),
        // not anywhere in <main>: other text on the page can contain the same
        // words (e.g. the category „Тестване и QA“ contains „QA“, and tool
        // tiles show role tags), which would make a page-wide check always pass.
        const greetingBlock = page.getByRole('region', {
          name: `Здравей, ${user.name}!`,
        });
        await expect(greetingBlock).toContainText(user.label);
      });
    });
  }
});

test.describe('logout leaves nothing of the previous user in the page', () => {
  // The owner's own session (not `owner.json`): „Изход“ ends it on the server.
  test.use({
    storageState: OWNER_LOGOUT_FILE,
    expectedConsoleErrors: allowErrors(GUEST_SESSION_PROBE),
  });

  // Security review of the whole PR, L1: logout was a client-side navigation, so with
  // `cacheComponents` the visited /users and /admin pages stayed mounted (hidden) and the next
  // user on the same tab could see their data (Back button, devtools, a screen reader).
  test('the owner\'s /users and /admin data is gone from the DOM when qa logs in on the same page', async ({
    page,
  }) => {
    const owner = USERS.find((u) => u.role === 'owner')!;
    const qa = USERS.find((u) => u.role === 'qa')!;
    const ownerOnlyEmail = 'nikoleta@designer.local'; // another user's email: only /users shows it
    const nav = page.getByRole('navigation', { name: 'Основно меню' });

    // Client-side navigation only (links, no page.goto), so the visited pages stay mounted.
    await page.goto('/dashboard');
    await nav.getByRole('link', { name: 'Потребители' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Потребители' })).toBeVisible();
    await expect(page.getByText(ownerOnlyEmail).first()).toBeAttached();
    await nav.getByRole('link', { name: /^Администрация/ }).click();
    await page.getByRole('link', { name: 'Одит лог' }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Одит лог' })).toBeVisible();

    await page.getByRole('button', { name: owner.name }).click();
    await page.getByRole('menuitem', { name: 'Изход' }).click();
    await expect(page).toHaveURL(/\/login$/);
    await page.waitForLoadState('networkidle');

    // qa logs in on this very page (no page.goto: that would be a new document and prove nothing).
    await page.getByLabel('Имейл').fill(qa.email);
    await page.getByLabel('Парола').fill(PASSWORD);
    await page.getByRole('button', { name: 'Вход' }).click();
    await expect(page).toHaveURL(/\/dashboard$/);
    await expect(page.getByRole('heading', { level: 1 })).toContainText(`Здравей, ${qa.name}!`);

    // `includeHidden`: a page kept alive by `cacheComponents` is hidden, not removed. The count is
    // read from the DOM (not `page.content()`, which also holds framework payloads and is huge).
    const hidden = (name: string) => page.getByRole('heading', { name, includeHidden: true });
    await expect(hidden('Одит лог')).toHaveCount(0);
    await expect(hidden('Потребители')).toHaveCount(0);
    expect(await page.locator('body').textContent()).not.toContain(ownerOnlyEmail);
  });
});

test.describe('invalid login', () => {
  // No stored session: start as a guest.
  test.use({
    storageState: { cookies: [], origins: [] },
    // The wrong password is answered with 422 by POST /login; Chromium logs it.
    expectedConsoleErrors: allowErrors(/status of 422.*\/login/, GUEST_SESSION_PROBE),
  });

  test('shows the Bulgarian error and stays on /login', async ({ page }) => {
    await gotoLogin(page);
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
