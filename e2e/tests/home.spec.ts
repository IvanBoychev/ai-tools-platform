import { allowErrors, expect, GUEST_SESSION_PROBE, test } from '../support/fixtures';
import { authFile, USERS } from '../support/users';

// Day 5, D1: `/` has no content of its own. The old landing copy must be gone from the HTML the
// server sends (so it cannot flash before the client redirect), for guests and users alike.
const LANDING_COPY = 'Вътрешна платформа, в която екипите споделят и откриват AI инструменти.';

test.describe('home for a guest', () => {
  // No stored session, and no login at all (the owner login is throttled).
  test.use({
    storageState: { cookies: [], origins: [] },
    expectedConsoleErrors: allowErrors(GUEST_SESSION_PROBE),
  });

  test('/ redirects to /login', async ({ page }) => {
    await page.goto('/');

    await expect(page).toHaveURL(/\/login$/);
    await expect(page.getByRole('heading', { level: 1, name: 'Вход' })).toBeVisible();
    await expect(page.getByText(LANDING_COPY)).toHaveCount(0);
  });

  test('the HTML of / holds no landing page', async ({ request }) => {
    const response = await request.get('/');

    expect(response.ok()).toBe(true);
    expect(await response.text()).not.toContain(LANDING_COPY);
  });
});

test.describe('home for a logged-in user', () => {
  // The qa session that already exists (`auth.setup.ts`): no new login.
  test.use({ storageState: authFile('qa') });

  test('/ redirects to /dashboard', async ({ page }) => {
    const qa = USERS.find((user) => user.role === 'qa')!;
    await page.goto('/');

    await expect(page).toHaveURL(/\/dashboard$/);
    await expect(page.getByRole('heading', { level: 1 })).toContainText(`Здравей, ${qa.name}!`);
    await expect(page.getByText(LANDING_COPY)).toHaveCount(0);
  });
});
