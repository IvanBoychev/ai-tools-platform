import { allowErrors, expect, GUEST_SESSION_PROBE, test } from '../support/fixtures';
import { emulateScheme, expectTheme } from '../support/theme';
import { authFile, gotoLogin, PASSWORD, USERS } from '../support/users';

const nav = (page: import('@playwright/test').Page) =>
  page.getByRole('navigation', { name: 'Основно меню' });

test.describe('role-based navigation', () => {
  test.describe('owner', () => {
    test.use({ storageState: authFile('owner') });

    test('sees „Потребители“ and can open the list', async ({ page }) => {
      await page.goto('/dashboard');
      await expect(nav(page).getByRole('link', { name: 'Инструменти' })).toBeVisible();
      await nav(page).getByRole('link', { name: 'Потребители' }).click();
      await expect(page).toHaveURL(/\/users$/);
      await expect(page.getByRole('heading', { level: 1, name: 'Потребители' })).toBeVisible();
    });
  });

  test.describe('frontend', () => {
    test.use({
      storageState: authFile('frontend'),
      // The 403 from GET /api/users is the point of the second test.
      expectedConsoleErrors: allowErrors(/status of 403.*\/api\/users:\d/),
    });

    test('does not see „Потребители“ in the nav', async ({ page }) => {
      await page.goto('/dashboard');
      // Control: the nav is rendered (otherwise "count 0" proves nothing).
      await expect(nav(page).getByRole('link', { name: 'Инструменти' })).toBeVisible();
      await expect(nav(page).getByRole('link', { name: 'Потребители' })).toHaveCount(0);
    });

    test('/users shows the 403 view (the API decides)', async ({ page }) => {
      await page.goto('/users');
      await expect(
        page.getByRole('heading', { level: 1, name: 'Нямаш достъп до тази страница.' }),
      ).toBeVisible();
      await expect(page.getByText('Списъкът с потребители е само за собственика.')).toBeVisible();
    });
  });
});

test.describe('short viewports (e.g. 200 % zoom)', () => {
  test.describe('mobile sheet', () => {
    // A fresh login (not the stored session): „Изход“ below ends the session on
    // the server, which must not kill the session other tests reuse.
    test.use({
      storageState: { cookies: [], origins: [] },
      viewport: { width: 375, height: 480 },
      // Guest probe on /login, before and after the logout.
      expectedConsoleErrors: allowErrors(GUEST_SESSION_PROBE),
    });

    test('theme options and „Изход“ stay reachable (the sheet scrolls)', async ({ page }) => {
      const user = USERS.find((u) => u.role === 'designer')!;
      await emulateScheme(page, 'light');
      await gotoLogin(page);
      await page.getByLabel('Имейл').fill(user.email);
      await page.getByLabel('Парола').fill(PASSWORD);
      await page.getByRole('button', { name: 'Вход' }).click();
      await expect(page).toHaveURL(/\/dashboard$/);

      await page.getByRole('button', { name: 'Меню' }).click();
      const sheet = page.getByRole('dialog', { name: 'Меню' });
      await expect(sheet).toBeVisible();

      // Title and close button stay usable while the body scrolls.
      await expect(sheet.getByRole('button', { name: 'Затвори' })).toBeInViewport();

      // Both are below the fold at 480 px: Playwright scrolls them into view
      // only if the sheet can scroll; otherwise these clicks time out.
      await sheet.getByRole('radio', { name: 'Тъмна' }).click();
      await expectTheme(page, 'dark');

      const logout = sheet.getByRole('button', { name: 'Изход' });
      await logout.click();
      await expect(page).toHaveURL(/\/login$/);
    });
  });

  test.describe('desktop user menu', () => {
    test.use({
      storageState: authFile('frontend'),
      viewport: { width: 1280, height: 300 },
    });

    test('„Изход“ is reachable (the menu scrolls)', async ({ page }) => {
      const user = USERS.find((u) => u.role === 'frontend')!;
      await page.goto('/dashboard');
      await page.getByRole('button', { name: user.name }).click();
      const logout = page.getByRole('menuitem', { name: 'Изход' });
      await logout.scrollIntoViewIfNeeded();
      await expect(logout).toBeInViewport();
      // Not clicked: that would end the stored session of this role.
    });
  });
});

test.describe('theme choice', () => {
  test.use({ storageState: authFile('frontend') });

  test('persists after reload', async ({ page }) => {
    const user = USERS.find((u) => u.role === 'frontend')!;
    // OS says light, so "dark" after reload can only come from the stored choice.
    await emulateScheme(page, 'light');
    await page.goto('/dashboard');
    await expectTheme(page, 'light');

    await page.getByRole('button', { name: user.name }).click();
    await page.getByRole('menuitemradio', { name: 'Тъмна' }).click();
    await expectTheme(page, 'dark');

    await page.reload();
    await expectTheme(page, 'dark');
    await page.getByRole('button', { name: user.name }).click();
    await expect(page.getByRole('menuitemradio', { name: 'Тъмна' })).toBeChecked();
  });
});
