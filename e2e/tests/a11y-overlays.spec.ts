import { allowErrors, expect, test } from '../support/fixtures';
import { checkA11y } from '../support/a11y';
import { ApiClient } from '../support/api';
import { createApprovedTool, createPageTool, deletePageTool } from '../support/pages';
import { emulateScheme, expectTheme, type Scheme } from '../support/theme';
import { authFile } from '../support/users';

// Axe on everything that opens OVER a page: the user menu, the mobile sheet, every kind of dialog,
// a toast and the edit form (Carbon audit, T1). The pages themselves are scanned in a11y.spec.ts;
// this file scans the page WITH the overlay open, because that is where the page behind it can break
// (Radix hides it with `aria-hidden`, which is a serious violation while something in it is still
// focusable). Same gate as a11y.spec.ts: serious + critical, light and dark.
//
// No new logins: every test uses the stored owner session (`owner.json`). Test data goes through the
// API with that role, and each test removes its own data.
const SCHEMES: Scheme[] = ['light', 'dark'];

/**
 * Dialogs and the sheet fade in (240 ms): axe would measure half-blended colours. `finished`
 * rejects when an animation is cancelled (a toast leaving, a dialog unmounting), which is fine here.
 */
const settle = (page: import('@playwright/test').Page) =>
  page.evaluate(() =>
    Promise.all(document.getAnimations().map((a) => a.finished.catch(() => undefined))),
  );

async function open(
  page: import('@playwright/test').Page,
  scheme: Scheme,
  url: string,
  heading: string | RegExp,
): Promise<void> {
  await emulateScheme(page, scheme);
  await page.goto(url);
  await page.getByRole('heading', { level: 1, name: heading }).waitFor({ state: 'visible' });
  await page.waitForLoadState('networkidle');
  await expectTheme(page, scheme);
}

for (const scheme of SCHEMES) {
  test.describe(`accessibility with an overlay open / ${scheme}`, () => {
    test.use({ storageState: authFile('owner'), expectedConsoleErrors: allowErrors() });

    test('user menu', async ({ page }, testInfo) => {
      await open(page, scheme, '/dashboard', /Здравей/);
      await page.getByRole('button', { name: /Иван Иванов/ }).click();
      await expect(page.getByRole('menu')).toBeVisible();
      await settle(page);
      await checkA11y(page, testInfo);
    });

    test.describe('mobile sheet (375 px)', () => {
      test.use({ viewport: { width: 375, height: 812 } });

      test('menu sheet', async ({ page }, testInfo) => {
        await open(page, scheme, '/dashboard', /Здравей/);
        const trigger = page.getByRole('button', { name: 'Меню' });
        await trigger.click();
        const sheet = page.getByRole('dialog');
        await expect(sheet).toBeVisible();
        await settle(page);
        // S1: focus starts on the first nav link, not on the theme radio at the bottom.
        await expect(sheet.getByRole('navigation').getByRole('link').first()).toBeFocused();
        await checkA11y(page, testInfo);
        // Esc closes the sheet and focus goes back to the button that opened it.
        await page.keyboard.press('Escape');
        await expect(sheet).toBeHidden();
        await expect(trigger).toBeFocused();
      });
    });

    test('new category dialog', async ({ page }, testInfo) => {
      await open(page, scheme, '/tools/new', 'Нов инструмент');
      await page.getByRole('button', { name: /Нова категория/ }).click();
      await expect(page.getByRole('dialog', { name: 'Нова категория' })).toBeVisible();
      await settle(page);
      await checkA11y(page, testInfo);
    });

    test('confirm-action alertdialog (new recovery codes)', async ({ page }, testInfo) => {
      await open(page, scheme, '/profile/security', 'Сигурност');
      await page.getByRole('button', { name: 'Нови кодове за възстановяване' }).click();
      await expect(page.getByRole('alertdialog')).toBeVisible();
      await settle(page);
      await checkA11y(page, testInfo);
      // Never confirmed: that would replace the owner's recovery codes.
      await page.keyboard.press('Escape');
      await expect(page.getByRole('alertdialog')).toBeHidden();
    });

    test.describe('password dialog (forced 423)', () => {
      // The 423 is provoked on purpose; Chromium logs every failed request as a console error.
      test.use({ expectedConsoleErrors: allowErrors(/status of 423.*\/api\/admin\/settings:\d/) });

      test('password dialog', async ({ page }, testInfo) => {
        await page.route('**/api/admin/settings', async (route) => {
          if (route.request().method() === 'PUT') {
            await route.fulfill({
              status: 423,
              contentType: 'application/json',
              body: JSON.stringify({ message: 'Потвърди паролата си, за да продължиш.' }),
            });
            return;
          }
          await route.continue();
        });
        await open(page, scheme, '/admin/settings', 'Настройки');
        await page.getByRole('radio', { name: /Всички потребители/ }).check();
        await page.getByRole('button', { name: 'Запази' }).click();
        await expect(page.getByRole('dialog', { name: 'Потвърди паролата' })).toBeVisible();
        await settle(page);
        await checkA11y(page, testInfo);
      });
    });

    test.describe('prepared tool', () => {
      let tool: { id: number; name: string };

      test.beforeAll(async () => {
        tool = await createPageTool('a11y-overlay-edit');
      });
      test.afterAll(async () => {
        await deletePageTool(tool.id);
      });

      test('edit page', async ({ page }, testInfo) => {
        await open(page, scheme, `/tools/${tool.id}/edit`, 'Редакция на инструмент');
        await checkA11y(page, testInfo);
      });
    });

    // Ratings and comments (Day 5 Stage 4b): the section with its radio group, an open inline edit and the
    // delete dialog (as the owner moderating someone else's comment). The tool is written by `frontend`, so
    // the owner sees the rating widget; one comment is the owner's own (edit + delete), one is qa's (delete).
    test.describe('prepared tool with ratings and comments', () => {
      let tool: { id: number; name: string };

      test.beforeAll(async () => {
        tool = await createApprovedTool('a11y-feedback', 'frontend');
        for (const [role, body] of [
          ['qa', 'Коментар на QA за проверка на достъпността.'],
          ['owner', 'Коментар на собственика.\nС втори ред.'],
        ] as const) {
          const api = await ApiClient.as(role);
          await api.addComment(tool.id, body);
          await api.dispose();
        }
        const rater = await ApiClient.as('designer');
        await rater.rateTool(tool.id, 4);
        await rater.dispose();
      });
      test.afterAll(async () => {
        await deletePageTool(tool.id);
      });

      const section = (page: import('@playwright/test').Page) => page.getByTestId('feedback-section');

      test('feedback section', async ({ page }, testInfo) => {
        await open(page, scheme, `/tools/${tool.id}`, tool.name);
        await expect(section(page).getByTestId('comment')).toHaveCount(2);
        await section(page).scrollIntoViewIfNeeded();
        await settle(page);
        await checkA11y(page, testInfo);
      });

      test('comment edit open', async ({ page }, testInfo) => {
        await open(page, scheme, `/tools/${tool.id}`, tool.name);
        await section(page).getByRole('button', { name: 'Редактирай коментара от Иван Иванов' }).click();
        await expect(section(page).getByRole('textbox', { name: 'Редактирай коментара' })).toBeFocused();
        await settle(page);
        await checkA11y(page, testInfo);
      });

      test('comment delete alertdialog', async ({ page }, testInfo) => {
        await open(page, scheme, `/tools/${tool.id}`, tool.name);
        await section(page).getByRole('button', { name: 'Изтрий коментара от Георги Николов' }).click();
        const dialog = page.getByRole('alertdialog', { name: 'Да изтрием ли коментара?' });
        await expect(dialog).toBeVisible();
        await settle(page);
        await checkA11y(page, testInfo);
        // Never confirmed here: the comment is the next test's.
        await page.keyboard.press('Escape');
        await expect(dialog).toBeHidden();
      });
    });

    test('error toast stays until closed, reachable and closable by keyboard', async ({ page }, testInfo) => {
      // The copy button fails (clipboard refuses) → the error toast with an instruction (S2).
      await page.addInitScript(() => {
        Object.defineProperty(navigator, 'clipboard', {
          configurable: true,
          value: { writeText: () => Promise.reject(new Error('denied')) },
        });
      });
      // The owner's real recovery codes are never replaced: both calls are answered here.
      await page.route('**/user/two-factor-recovery-codes', async (route) => {
        if (route.request().method() === 'POST') {
          await route.fulfill({ status: 204 });
        } else if (route.request().method() === 'GET') {
          await route.fulfill({
            status: 200,
            contentType: 'application/json',
            body: JSON.stringify(['AAAAA-11111', 'BBBBB-22222']),
          });
        } else {
          await route.continue();
        }
      });

      await open(page, scheme, '/profile/security', 'Сигурност');
      await page.getByRole('button', { name: 'Нови кодове за възстановяване' }).click();
      await page.getByRole('alertdialog').getByRole('button', { name: 'Създай нови' }).click();
      await expect(
        page.getByRole('heading', { name: 'Нови кодове за възстановяване' }),
      ).toBeVisible();
      await page.getByRole('button', { name: 'Копирай' }).click();

      const toast = page.locator('[data-sonner-toast][data-type="error"]');
      await expect(toast).toBeVisible();
      await expect(toast).toContainText('Маркирай кодовете и ги копирай ръчно.');
      // The region is named in Bulgarian (Sonner's default is the English „Notifications alt+T“).
      await expect(page.getByRole('region', { name: 'Известия' })).toHaveCount(1);

      // Sonner's default is 4 s; this one must still be there well after that.
      await page.waitForTimeout(6000);
      await expect(toast).toBeVisible();
      await settle(page);
      await checkA11y(page, testInfo);

      // Keyboard only. Probed: Alt+T focuses the toast region (<ol>), Tab moves to the toast
      // (<li>), the next Tab to its close button.
      const close = toast.getByRole('button', { name: 'Затвори известието' });
      await page.keyboard.press('Alt+KeyT');
      await page.keyboard.press('Tab');
      await page.keyboard.press('Tab');
      await expect(close).toBeFocused();
      await page.keyboard.press('Enter');
      await expect(toast).toBeHidden();
    });

    test('delete alertdialog, then the toast', async ({ page }, testInfo) => {
      // Its own tool: the test deletes it through the UI.
      const tool = await createPageTool('a11y-overlay-delete');
      try {
        await open(page, scheme, `/tools/${tool.id}`, tool.name);
        await page.getByRole('button', { name: 'Изтрий' }).click();
        const dialog = page.getByRole('alertdialog');
        await expect(dialog).toBeVisible();
        await settle(page);
        await checkA11y(page, testInfo);

        await dialog.getByRole('button', { name: 'Изтрий' }).click();
        await expect(page.locator('[data-sonner-toast]').first()).toBeVisible();
        await settle(page);
        await checkA11y(page, testInfo);
      } finally {
        // Normally gone already; the call is a no-op for a deleted tool.
        await deletePageTool(tool.id).catch(() => undefined);
      }
    });
  });
}
