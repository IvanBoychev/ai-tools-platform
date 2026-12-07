import { allowErrors, expect, GUEST_SESSION_PROBE, test } from '../support/fixtures';
import { checkA11y, checkHeadingOrder } from '../support/a11y';
import { ApiClient } from '../support/api';
import { createPageTool, deletePageTool, openPage, PAGES } from '../support/pages';
import { emulateScheme, expectTheme, type Scheme } from '../support/theme';
import { authFile, OWNER, submitCredentials } from '../support/users';

const SCHEMES: Scheme[] = ['light', 'dark'];

// The login challenge step (second step of the owner's login). The scan stops at the VISIBLE
// challenge and never submits a code: only auth.setup.ts may submit a valid owner code (Fortify's
// replay protection, see support/totp.ts). Each scan is one password login of the owner; with the
// setup login and the wrong-code test that makes 4 of the 5 allowed per minute.
test.describe('accessibility: login challenge step', () => {
  for (const scheme of SCHEMES) {
    test.describe(`challenge / ${scheme}`, () => {
      test.use({
        storageState: { cookies: [], origins: [] },
        expectedConsoleErrors: allowErrors(GUEST_SESSION_PROBE),
      });

      test('has no serious or critical violations', async ({ page }, testInfo) => {
        await emulateScheme(page, scheme);
        await submitCredentials(page, OWNER.email);
        await page.getByRole('heading', { name: 'Двуфакторна проверка' }).waitFor({ state: 'visible' });
        await expectTheme(page, scheme);
        await checkA11y(page, testInfo);
      });
    });
  }
});

// The admin queue with the „Откажи“ dialog open (a modal over a list with status data).
test.describe('accessibility: reject dialog (admin queue)', () => {
  let pending: { id: number; name: string };

  test.beforeAll(async () => {
    // The frontend role's tool is pending, so it is in the owner's queue.
    const name = `E2E smoke a11y-reject ${Date.now()}`;
    const author = await ApiClient.as('frontend');
    try {
      pending = { id: await author.createTool(name, 'Асистенти за код'), name };
    } finally {
      await author.dispose();
    }
  });
  test.afterAll(async () => {
    await deletePageTool(pending.id);
  });

  for (const scheme of SCHEMES) {
    test.describe(`reject dialog / ${scheme}`, () => {
      test.use({ storageState: authFile('owner'), expectedConsoleErrors: allowErrors() });

      test('has no serious or critical violations', async ({ page }, testInfo) => {
        await emulateScheme(page, scheme);
        await page.goto('/admin');
        const row = page.getByRole('listitem').filter({ hasText: pending.name });
        await row.getByRole('button', { name: `Откажи ${pending.name}` }).click();
        await expect(page.getByRole('dialog', { name: 'Отказ на инструмент' })).toBeVisible();
        // The dialog and its overlay fade in (240 ms): axe would measure half-blended colours.
        await page.evaluate(() => Promise.all(document.getAnimations().map((a) => a.finished)));
        await expectTheme(page, scheme);
        await checkA11y(page, testInfo);
      });
    });
  }
});

test.describe('accessibility (axe: serious + critical)', () => {
  let tool: { id: number; name: string };

  test.beforeAll(async () => {
    tool = await createPageTool('a11y');
  });
  test.afterAll(async () => {
    await deletePageTool(tool.id);
  });

  // Heading levels do not depend on the theme: light only.
  for (const spec of PAGES) {
    test.describe(`${spec.key} / heading order`, () => {
      test.use({
        storageState: spec.guest ? { cookies: [], origins: [] } : authFile('owner'),
        expectedConsoleErrors: spec.guest ? allowErrors(GUEST_SESSION_PROBE) : allowErrors(),
      });

      test('has no skipped heading level', async ({ page }) => {
        await emulateScheme(page, 'light');
        await openPage(page, spec, tool);
        await checkHeadingOrder(page);
      });
    });
  }

  for (const spec of PAGES) {
    for (const scheme of SCHEMES) {
      test.describe(`${spec.key} / ${scheme}`, () => {
        test.use({
          storageState: spec.guest ? { cookies: [], origins: [] } : authFile('owner'),
          expectedConsoleErrors: spec.guest ? allowErrors(GUEST_SESSION_PROBE) : allowErrors(),
        });

        test('has no serious or critical violations', async ({ page }, testInfo) => {
          await emulateScheme(page, scheme);
          await openPage(page, spec, tool);
          await expectTheme(page, scheme);
          await checkA11y(page, testInfo);
        });
      });
    }
  }
});
