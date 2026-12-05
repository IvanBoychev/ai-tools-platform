import { allowErrors, GUEST_SESSION_PROBE, test } from '../support/fixtures';
import { checkA11y } from '../support/a11y';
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

test.describe('accessibility (axe: serious + critical)', () => {
  let tool: { id: number; name: string };

  test.beforeAll(async () => {
    tool = await createPageTool('a11y');
  });
  test.afterAll(async () => {
    await deletePageTool(tool.id);
  });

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
