import { allowErrors, GUEST_SESSION_PROBE, test } from '../support/fixtures';
import { checkA11y } from '../support/a11y';
import { createPageTool, deletePageTool, openPage, PAGES } from '../support/pages';
import { emulateScheme, expectTheme, type Scheme } from '../support/theme';
import { authFile } from '../support/users';

const SCHEMES: Scheme[] = ['light', 'dark'];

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
