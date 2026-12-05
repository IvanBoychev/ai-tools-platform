import { ApiClient } from '../support/api';
import { allowErrors, expect, GUEST_SESSION_PROBE, test } from '../support/fixtures';
import { enableTwoFactorThroughUi, PASSWORD_REQUIRED } from '../support/two-factor-ui';
import { authFile, submitCredentials, TWOFA_USER } from '../support/users';

// Runs in the `policy` project, LAST (it depends on `chromium`): while the policy is `all`, every
// account without 2FA is locked out of the API, so no other test may run at the same time.
// Every test sets what it needs; afterAll restores the policy and the 2FA test account.

const GUEST = { cookies: [], origins: [] };
const SETUP_URL = /\/profile\/security\?setup=1$/;

async function asOwner<T>(action: (api: ApiClient) => Promise<T>): Promise<T> {
  const api = await ApiClient.as('owner');
  try {
    return await action(api);
  } finally {
    await api.dispose();
  }
}

test.afterAll(async () => {
  try {
    await asOwner((api) => api.setTwoFactorPolicy('owner'));
  } finally {
    await asOwner((api) => api.resetTwoFactor(TWOFA_USER.email));
  }
});

test.describe('policy "all": a user without 2FA', () => {
  test.describe('already on a page when the policy changes', () => {
    test.use({
      storageState: authFile('qa'),
      // The first API call after the change is refused (403 `two_factor_required`) on purpose.
      expectedConsoleErrors: allowErrors(/status of 403.*\/api\/.*:\d/),
    });

    test('the next request sends them to the setup (403 handler)', async ({ page }) => {
      await asOwner((api) => api.setTwoFactorPolicy('owner'));
      await page.goto('/dashboard');
      await expect(page.getByRole('heading', { level: 1 })).toContainText('Здравей, Георги Николов!');

      // The page already knows its user as "no 2FA needed": it still asks the API for data.
      await asOwner((api) => api.setTwoFactorPolicy('all'));
      await page
        .getByRole('navigation', { name: 'Основно меню' })
        .getByRole('link', { name: 'Инструменти' })
        .click();

      await expect(page).toHaveURL(SETUP_URL);
      await expect(page.getByRole('heading', { level: 1, name: 'Сигурност' })).toBeVisible();
      await expect(page.getByText(/Двуфакторната защита е задължителна за твоя профил/)).toBeVisible();
    });
  });

  test.describe('opening a page', () => {
    // Strict: no declared errors. The route guard must redirect BEFORE any request the API
    // would refuse, so a locked-out user produces no 403 at all.
    test.use({ storageState: authFile('qa') });

    test('is redirected to the setup without a single refused request', async ({ page }) => {
      await asOwner((api) => api.setTwoFactorPolicy('all'));

      await page.goto('/dashboard');
      await expect(page).toHaveURL(SETUP_URL);
      await expect(page.getByRole('heading', { level: 1, name: 'Сигурност' })).toBeVisible();
      // Settled: nothing else happens.
      await page.waitForLoadState('networkidle');
    });
  });

  test.describe('logging in', () => {
    test.use({
      storageState: GUEST,
      expectedConsoleErrors: allowErrors(GUEST_SESSION_PROBE, PASSWORD_REQUIRED),
    });

    test('lands on the setup, and after „Готово“ goes on to the dashboard', async ({ page }) => {
      test.setTimeout(120_000);
      await asOwner(async (api) => {
        await api.resetTwoFactor(TWOFA_USER.email);
        await api.setTwoFactorPolicy('all');
      });

      await submitCredentials(page, TWOFA_USER.email);
      await expect(page).toHaveURL(SETUP_URL);
      await expect(page.getByText(/Двуфакторната защита е задължителна за твоя профил/)).toBeVisible();
      // Required: no way to turn it off, and no dashboard until it is on.
      await expect(page.getByText('Изключена', { exact: true })).toBeVisible();

      await enableTwoFactorThroughUi(page);

      // The user came here because 2FA is required: they are taken on, not left on this page.
      await expect(page).toHaveURL(/\/dashboard$/);
      await expect(page.getByRole('heading', { level: 1 })).toContainText(`Здравей, ${TWOFA_USER.name}!`);
    });
  });
});
