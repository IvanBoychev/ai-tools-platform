import { ApiClient } from '../support/api';
import { allowErrors, expect, GUEST_SESSION_PROBE, test } from '../support/fixtures';
import { invalidTotp, OWNER_TOTP_SECRET } from '../support/totp';
import {
  confirmPasswordInDialog,
  enableTwoFactorThroughUi,
  PASSWORD_REQUIRED,
  WRONG_PASSWORD,
  WRONG_SETUP_CODE,
} from '../support/two-factor-ui';
import { emulateScheme, expectTheme } from '../support/theme';
import { authFile, OWNER, PASSWORD, submitCredentials, TWOFA_USER } from '../support/users';

const GUEST = { cookies: [], origins: [] };

const CHALLENGE_HEADING = 'Двуфакторна проверка';

/** Puts the 2FA test account back to "no 2FA" (the owner resets it; 422 = nothing to reset). */
async function resetTwoFaUser(): Promise<void> {
  const api = await ApiClient.as('owner');
  try {
    await api.resetTwoFactor(TWOFA_USER.email);
  } finally {
    await api.dispose();
  }
}

// ---------------------------------------------------------------------------------------------
// The whole life of a 2FA on twofa@qa.local. One test with steps: the recovery codes and the
// session carry from step to step. This account never submits a TOTP code at login (it uses a
// recovery code), so it cannot interfere with Fortify's replay protection for the owner.
// ---------------------------------------------------------------------------------------------
test.describe('2FA lifecycle (twofa@qa.local)', () => {
  test.use({
    storageState: GUEST,
    expectedConsoleErrors: allowErrors(
      GUEST_SESSION_PROBE,
      PASSWORD_REQUIRED,
      WRONG_PASSWORD,
      WRONG_SETUP_CODE,
    ),
  });

  test.beforeAll(resetTwoFaUser);
  test.afterAll(resetTwoFaUser);

  test('enable, log in with a recovery code, disable', async ({ page }) => {
    test.setTimeout(120_000);

    await test.step('log in (no 2FA yet) and open „Сигурност“ from the user menu', async () => {
      await submitCredentials(page, TWOFA_USER.email);
      await expect(page).toHaveURL(/\/dashboard$/);

      await page.getByRole('button', { name: TWOFA_USER.name }).click();
      await page.getByRole('menuitem', { name: 'Сигурност' }).click();
      await expect(page).toHaveURL(/\/profile\/security$/);
      await expect(page.getByRole('heading', { level: 1, name: 'Сигурност' })).toBeVisible();
      await expect(page.getByText('Изключена', { exact: true })).toBeVisible();
    });

    let codes: string[] = [];
    await test.step('enable: password dialog, QR code, code, recovery codes', async () => {
      codes = await enableTwoFactorThroughUi(page, { thorough: true });

      // Not required for this user: after „Готово“ the page stays and shows the new state.
      await expect(page.getByText('Двуфакторната защита е включена.')).toBeVisible();
      await expect(page).toHaveURL(/\/profile\/security$/);
      await expect(page.getByText('Включена', { exact: true })).toBeVisible();
      // The recovery codes are gone from the page once „Готово“ was pressed.
      await expect(page.getByRole('list', { name: 'Кодове за възстановяване' })).toHaveCount(0);
    });

    await test.step('log out and log in with a recovery code', async () => {
      await page.getByRole('button', { name: TWOFA_USER.name }).click();
      await page.getByRole('menuitem', { name: 'Изход' }).click();
      await expect(page).toHaveURL(/\/login$/);

      await page.getByLabel('Имейл').fill(TWOFA_USER.email);
      await page.getByLabel('Парола').fill(PASSWORD);
      await page.getByRole('button', { name: 'Вход' }).click();

      await expect(page.getByRole('heading', { name: CHALLENGE_HEADING })).toBeVisible();
      await page.getByRole('button', { name: 'Използвай код за възстановяване' }).click();
      await page.getByLabel('Код за възстановяване').fill(codes[0]);
      await page.getByRole('button', { name: 'Потвърди' }).click();
      await expect(page).toHaveURL(/\/dashboard$/);
    });

    await test.step('disable it again (needs the password: this is a new session)', async () => {
      await page.goto('/profile/security');
      await expect(page.getByText('Включена', { exact: true })).toBeVisible();

      await page.getByRole('button', { name: 'Изключи', exact: true }).click();
      const alert = page.getByRole('alertdialog');
      // The safe choice has the focus.
      await expect(alert.getByRole('button', { name: 'Отказ' })).toBeFocused();
      await alert.getByRole('button', { name: 'Изключи', exact: true }).click();

      await confirmPasswordInDialog(page);
      await expect(page.getByText('Двуфакторната защита е изключена.')).toBeVisible();
      await expect(page.getByText('Изключена', { exact: true })).toBeVisible();
    });
  });
});

// ---------------------------------------------------------------------------------------------
// Fortify's QR SVG has no quiet zone, so on a dark page the dark modules merge with the
// background and an authenticator app cannot scan it. The frame must be white with padding of at
// least 4 modules (~4.7 px each) in BOTH themes, and the image a fixed 192 px.
// ---------------------------------------------------------------------------------------------
for (const scheme of ['light', 'dark'] as const) {
  test.describe(`QR code is scannable (${scheme})`, () => {
    test.use({
      storageState: GUEST,
      expectedConsoleErrors: allowErrors(GUEST_SESSION_PROBE, PASSWORD_REQUIRED),
    });

    test.beforeAll(resetTwoFaUser);
    test.afterAll(resetTwoFaUser);

    test('white frame with a quiet zone, fixed size', async ({ page }) => {
      test.setTimeout(120_000);
      await emulateScheme(page, scheme);
      await submitCredentials(page, TWOFA_USER.email);
      await expect(page).toHaveURL(/\/dashboard$/);
      await page.goto('/profile/security');
      await expectTheme(page, scheme);

      await page.getByRole('button', { name: 'Включи', exact: true }).click();
      await confirmPasswordInDialog(page);

      const qr = page.getByRole('img', { name: 'QR код за приложението за удостоверяване' });
      await expect(qr).toBeVisible();

      const frame = await page.getByTestId('qr-frame').evaluate((element) => {
        const style = getComputedStyle(element);
        return {
          background: style.backgroundColor,
          padding: [style.paddingTop, style.paddingRight, style.paddingBottom, style.paddingLeft].map(parseFloat),
        };
      });
      expect(frame.background).toBe('rgb(255, 255, 255)');
      // 4 modules of the 192 px / 41 modules image = ~18.7 px.
      for (const side of frame.padding) {
        expect(side).toBeGreaterThanOrEqual(19);
      }

      const box = await qr.boundingBox();
      expect(box?.width).toBe(192);
      expect(box?.height).toBe(192);
    });
  });
}

// ---------------------------------------------------------------------------------------------
// The owner's challenge. The seeded owner has a fixed secret; ONLY auth.setup.ts may submit a
// valid owner code, so this test uses a code that is wrong for the previous, current and next step.
// ---------------------------------------------------------------------------------------------
test.describe('owner login: wrong code', () => {
  test.use({
    storageState: GUEST,
    expectedConsoleErrors: allowErrors(GUEST_SESSION_PROBE, /status of 422.*\/two-factor-challenge:\d/),
  });

  test('a wrong code is refused with a clear message', async ({ page }) => {
    await submitCredentials(page, OWNER.email);
    await expect(page.getByRole('heading', { name: CHALLENGE_HEADING })).toBeVisible();

    await page.getByLabel('Код за удостоверяване').fill(invalidTotp(OWNER_TOTP_SECRET));
    await page.getByRole('button', { name: 'Потвърди' }).click();

    await expect(page.getByRole('alert').filter({ hasText: 'Невалиден код.' })).toBeVisible();
    await expect(page).toHaveURL(/\/login$/);
    // Still on the challenge step, ready for another try.
    await expect(page.getByLabel('Код за удостоверяване')).toBeVisible();
  });
});

test.describe('owner: 2FA is required', () => {
  test.use({ storageState: authFile('owner') });

  test('the security page shows it is on and offers no way to turn it off', async ({ page }) => {
    await page.goto('/profile/security');
    await expect(page.getByRole('heading', { level: 1, name: 'Сигурност' })).toBeVisible();

    await expect(page.getByText('Включена', { exact: true })).toBeVisible();
    await expect(page.getByText(/задължителна за твоя профил, затова не може да бъде изключена/)).toBeVisible();
    await expect(page.getByRole('button', { name: 'Изключи', exact: true })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Нови кодове за възстановяване' })).toBeVisible();
  });
});
