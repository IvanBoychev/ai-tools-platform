import { allowErrors, expect, test } from '../support/fixtures';
import { checkA11y } from '../support/a11y';
import { emulateScheme, expectTheme, type Scheme } from '../support/theme';
import { authFile } from '../support/users';

// An unknown URL used to show Next's default English page (Carbon audit M5). It now shows the
// app's own Bulgarian page inside the normal layout. The path is never a real route.
const MISSING = '/e2e-missing-page';
const SCHEMES: Scheme[] = ['light', 'dark'];

for (const scheme of SCHEMES) {
  test.describe(`unknown URL / ${scheme}`, () => {
    test.use({
      storageState: authFile('owner'),
      // Chromium logs the 404 of the document itself as a console error.
      expectedConsoleErrors: allowErrors(/status of 404.*\/e2e-missing-page/),
    });

    test('shows the Bulgarian page, a way back, and passes axe', async ({ page }, testInfo) => {
      await emulateScheme(page, scheme);
      await page.goto(MISSING);

      await expect(
        page.getByRole('heading', { level: 1, name: 'Страницата не е намерена' }),
      ).toBeVisible();
      await expect(page.getByText('Адресът е грешен или страницата вече не съществува.')).toBeVisible();
      await expect(page).toHaveTitle('Страницата не е намерена | AI инструменти');
      // Not Next's English default.
      await expect(page.getByText('This page could not be found')).toHaveCount(0);

      // The layout is intact: the top bar is there, and the way back leads to the dashboard.
      await expect(page.getByRole('link', { name: 'AI инструменти' })).toBeVisible();
      const back = page.getByRole('link', { name: 'Към таблото' });
      await expect(back).toHaveAttribute('href', '/dashboard');

      await page.waitForLoadState('networkidle');
      await expectTheme(page, scheme);
      await checkA11y(page, testInfo);

      await back.click();
      await expect(page).toHaveURL(/\/dashboard$/);
      await expect(page.getByRole('heading', { level: 1, name: /Здравей/ })).toBeVisible();
    });
  });
}

test.describe('unknown URL: status', () => {
  test.use({
    storageState: authFile('owner'),
    expectedConsoleErrors: allowErrors(/status of 404.*\/e2e-missing-page/),
  });

  test('answers 404, not a 200 with an error page', async ({ page }) => {
    const response = await page.goto(MISSING);
    expect(response?.status()).toBe(404);
  });
});
