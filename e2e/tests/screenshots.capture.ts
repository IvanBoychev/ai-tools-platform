import path from 'node:path';

import { ApiClient } from '../support/api';
import { allowErrors, GUEST_SESSION_PROBE, test } from '../support/fixtures';
import { createApprovedTool, createPageTool, deletePageTool, openPage, PAGES } from '../support/pages';
import { emulateScheme, expectTheme, type Scheme } from '../support/theme';
import { authFile } from '../support/users';

// Run with `npm run screenshots` (own config; not part of `npm test`).
const WIDTHS = [375, 1280];
const SCHEMES: Scheme[] = ['light', 'dark'];
const OUT_DIR = path.join(__dirname, '..', 'screenshots');

// The ratings and comments section of a tool page, photographed on its own (an element shot): written
// by `frontend`, two ratings, three comments (one multi-line, one edited, one the viewer's own), seen
// by the owner, so the rating widget, the edit button and the moderation button are all on screen.
test.describe('screenshots: feedback section', () => {
  let tool: { id: number; name: string };

  test.beforeAll(async () => {
    tool = await createApprovedTool('screenshots-feedback', 'frontend');
    const post = async (role: 'pm' | 'qa' | 'owner', body: string, rating?: number) => {
      const api = await ApiClient.as(role);
      const id = await api.addComment(tool.id, body);
      if (rating !== undefined) {
        await api.rateTool(tool.id, rating);
      }
      await api.dispose();
      return id;
    };
    await post('pm', 'Работи чудесно за преглед на код.\nПрепоръчвам го на цялия екип.', 5);
    const edited = await post('qa', 'Полезен е, но иска малко привикване.', 4);
    const qa = await ApiClient.as('qa');
    await qa.editComment(edited, 'Полезен е, но иска малко привикване. Подходящ за тестове.');
    await qa.dispose();
    await post('owner', 'Одобрен за ползване в екипите.');
  });
  test.afterAll(async () => {
    await deletePageTool(tool.id);
  });

  for (const width of WIDTHS) {
    for (const scheme of SCHEMES) {
      test.describe(`tool-feedback ${width} ${scheme}`, () => {
        test.use({
          storageState: authFile('owner'),
          viewport: { width, height: 900 },
          expectedConsoleErrors: allowErrors(),
        });

        test('capture', async ({ page }) => {
          await emulateScheme(page, scheme);
          await page.goto(`/tools/${tool.id}`);
          await page.getByRole('heading', { level: 1, name: tool.name }).waitFor({ state: 'visible' });
          const section = page.getByTestId('feedback-section');
          await section.getByTestId('comment').first().waitFor({ state: 'visible' });
          await page.waitForLoadState('networkidle');
          await expectTheme(page, scheme);
          await section.screenshot({
            path: path.join(OUT_DIR, `tool-feedback-${width}-${scheme}.png`),
            animations: 'disabled',
          });
        });
      });
    }
  }
});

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
