import path from 'node:path';

import { allowErrors, GUEST_SESSION_PROBE, test } from '../support/fixtures';
import { createPageTool, deletePageTool, openPage, PAGES } from '../support/pages';
import { emulateScheme, expectTheme, type Scheme } from '../support/theme';
import { authFile } from '../support/users';

// Run with `npm run screenshots` (own config; not part of `npm test`).
const WIDTHS = [375, 1280];
const SCHEMES: Scheme[] = ['light', 'dark'];
const OUT_DIR = path.join(__dirname, '..', 'screenshots');

test.describe('screenshots', () => {
  let tool: { id: number; name: string };

  test.beforeAll(async () => {
    tool = await createPageTool('screenshots');
  });
  test.afterAll(async () => {
    await deletePageTool(tool.id);
  });

  for (const spec of PAGES) {
    for (const width of WIDTHS) {
      for (const scheme of SCHEMES) {
        test.describe(`${spec.key} ${width} ${scheme}`, () => {
          test.use({
            storageState: spec.guest ? { cookies: [], origins: [] } : authFile('owner'),
            viewport: { width, height: 900 },
            expectedConsoleErrors: spec.guest ? allowErrors(GUEST_SESSION_PROBE) : allowErrors(),
          });

          test('capture', async ({ page }) => {
            await emulateScheme(page, scheme);
            await openPage(page, spec, tool);
            await expectTheme(page, scheme);
            await page.screenshot({
              path: path.join(OUT_DIR, `${spec.key}-${width}-${scheme}.png`),
              fullPage: true,
              animations: 'disabled',
            });
          });
        });
      }
    }
  }
});
