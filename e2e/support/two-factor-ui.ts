import { expect, type Locator, type Page } from '@playwright/test';

import { currentTotp, invalidTotp } from './totp';
import { PASSWORD } from './users';

/**
 * Console errors the enable/disable flow provokes on purpose. Chromium logs every non-2xx answer;
 * the app handles each of them:
 * - 423: Fortify's `password.confirm` (a fresh session has not confirmed its password yet) → the
 *   app opens the password dialog and retries. Same URL for enabling and disabling.
 * - 422 on `confirm-password`: the wrong password typed on purpose.
 * - 422 on `confirmed-two-factor-authentication`: the wrong code typed on purpose.
 */
export const PASSWORD_REQUIRED = /status of 423.*\/user\/two-factor-authentication:\d/;
export const WRONG_PASSWORD = /status of 422.*\/user\/confirm-password:\d/;
export const WRONG_SETUP_CODE = /status of 422.*\/user\/confirmed-two-factor-authentication:\d/;

/** Answers the password dialog (the app's reaction to a 423). */
export async function confirmPasswordInDialog(page: Page, password = PASSWORD): Promise<void> {
  const dialog = page.getByRole('dialog', { name: 'Потвърди паролата' });
  await expect(dialog).toBeVisible();
  await dialog.getByLabel('Парола').fill(password);
  await dialog.getByRole('button', { name: 'Потвърди' }).click();
  await expect(dialog).toBeHidden();
}

/**
 * After clicking a sensitive action: waits for either the password dialog (the API answered 423) or
 * the expected `outcome`. The owner's saved session is shared by all tests and a confirmation lasts
 * 15 minutes, so whether the dialog shows depends on what ran before: handle both.
 */
export async function confirmPasswordIfAsked(page: Page, outcome: Locator): Promise<void> {
  const dialog = page.getByRole('dialog', { name: 'Потвърди паролата' });
  await expect(dialog.or(outcome)).toBeVisible();
  if (await dialog.isVisible()) {
    await confirmPasswordInDialog(page);
  }
  await expect(outcome).toBeVisible();
}

/**
 * On /profile/security with 2FA off: runs the whole setup through the UI (password dialog, QR code
 * and key, code, recovery codes, „Записах ги“, „Готово“) and returns the 8 recovery codes.
 * Ends right after „Готово“ is clicked: where the app goes next is the caller's assertion.
 *
 * `thorough` adds the refusals on the way (wrong password, wrong code, „Готово“ locked until the
 * box is ticked). It uses extra requests, so only one test needs it.
 */
export async function enableTwoFactorThroughUi(
  page: Page,
  { thorough = false }: { thorough?: boolean } = {},
): Promise<string[]> {
  await page.getByRole('button', { name: 'Включи', exact: true }).click();

  if (thorough) {
    const dialog = page.getByRole('dialog', { name: 'Потвърди паролата' });
    await expect(dialog).toBeVisible();
    await dialog.getByLabel('Парола').fill('wrong-password');
    await dialog.getByRole('button', { name: 'Потвърди' }).click();
    await expect(dialog.getByRole('alert').filter({ hasText: 'Грешна парола.' })).toBeVisible();
  }
  await confirmPasswordInDialog(page);

  // QR code as an <img> with a data URI (never inline SVG markup) and the key as text.
  const qr = page.getByRole('img', { name: 'QR код за приложението за удостоверяване' });
  await expect(qr).toBeVisible();
  await expect(qr).toHaveAttribute('src', /^data:image\/svg\+xml;base64,/);
  const secretKey = await page.getByLabel('Ключ за ръчно въвеждане').inputValue();
  expect(secretKey).toMatch(/^[A-Z2-7]{16}$/);

  const codeField = page.getByLabel('Код от приложението');
  const confirm = page.getByRole('button', { name: 'Потвърди и включи' });
  if (thorough) {
    await codeField.fill(invalidTotp(secretKey));
    await confirm.click();
    await expect(page.getByText(/Невалиден код\./)).toBeVisible();
  }
  // The secret is new for this setup, so its code cannot collide with an earlier use
  // (Fortify's replay protection is per code, and this account never logs in with a TOTP code).
  await codeField.fill(currentTotp(secretKey));
  await confirm.click();

  await expect(page.getByRole('heading', { name: 'Кодове за възстановяване' })).toBeVisible();
  const codes = await page
    .getByRole('list', { name: 'Кодове за възстановяване' })
    .getByRole('listitem')
    .allTextContents();
  expect(codes).toHaveLength(8);

  const done = page.getByRole('button', { name: 'Готово' });
  if (thorough) {
    await expect(done).toBeDisabled();
  }
  await page.getByLabel('Записах ги').check();
  await expect(done).toBeEnabled();
  await done.click();

  return codes;
}
