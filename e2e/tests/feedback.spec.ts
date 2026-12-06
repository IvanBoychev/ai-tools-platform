import type { Browser, Page, TestInfo } from '@playwright/test';

import { ApiClient } from '../support/api';
import { allowErrors, expect, guardContext, test } from '../support/fixtures';
import { createApprovedTool, deletePageTool } from '../support/pages';
import { authFile, type RoleValue } from '../support/users';

// Day 5 Stage 4b: ratings and comments. Every test makes its OWN approved tool (written by `frontend`,
// approved by the owner through the API) and deletes it afterwards, so seeded tools and their
// numbers are never touched and a re-seed cannot change what a test asserts. No new logins: stored
// sessions only.

const created: number[] = [];

test.afterEach(async () => {
  for (const id of created.splice(0)) {
    await deletePageTool(id);
  }
});

async function newTool(kind: string, author: 'frontend' | 'owner' = 'frontend') {
  const tool = await createApprovedTool(kind, author);
  created.push(tool.id);
  return tool;
}

/** `role` rates `toolId` through the API (not the tool's own author). */
async function rateAs(role: 'qa' | 'designer' | 'pm' | 'backend' | 'owner', toolId: number, rating: number) {
  const api = await ApiClient.as(role);
  try {
    await api.rateTool(toolId, rating);
  } finally {
    await api.dispose();
  }
}

/** Runs `check` on a fresh page of this role, with the same console guard as the fixture. */
async function asRole(
  browser: Browser,
  baseURL: string | undefined,
  testInfo: TestInfo,
  role: RoleValue,
  check: (page: Page) => Promise<void>,
): Promise<void> {
  const context = await browser.newContext({ baseURL, storageState: authFile(role) });
  const guard = guardContext(context, testInfo);
  const page = await context.newPage();
  await check(page);
  await guard.finish();
  await context.close();
}

test.describe('rating line on cards', () => {
  test.use({ storageState: authFile('owner') });

  test('shows the average and the count as text, with a full sentence for screen readers', async ({ page }) => {
    const tool = await newTool('card-rating');
    await rateAs('qa', tool.id, 4);
    await rateAs('designer', tool.id, 5);

    await page.goto(`/tools?search=${encodeURIComponent(tool.name)}`);
    const card = page.getByRole('link', { name: new RegExp(tool.name) });
    await expect(card).toBeVisible();

    const line = card.getByTestId('tool-card-rating');
    // The visible text is the short form (the meaning is in the number, not in the star's colour) ...
    await expect(line).toContainText('4,5 (2)');
    // ... and the spoken form is the whole sentence.
    await expect(line.locator('.sr-only')).toHaveText('Средна оценка 4,5 от 5, 2 оценки');
  });

  test('shows nothing for a tool without ratings', async ({ page }) => {
    const tool = await newTool('card-no-rating');

    await page.goto(`/tools?search=${encodeURIComponent(tool.name)}`);
    const card = page.getByRole('link', { name: new RegExp(tool.name) });
    await expect(card).toBeVisible();
    await expect(card.getByTestId('tool-card-rating')).toHaveCount(0);
  });

  test('is on the dashboard too (the newest tools)', async ({ page }) => {
    const tool = await newTool('card-dashboard');
    await rateAs('pm', tool.id, 3);

    await page.goto('/dashboard');
    const card = page
      .getByRole('region', { name: 'Последно добавени' })
      .getByRole('link', { name: new RegExp(tool.name) });
    await expect(card.getByTestId('tool-card-rating')).toContainText('3,0 (1)');
  });
});

test.describe('rating on the tool page', () => {
  // Only the 429 test provokes an error on purpose; the pattern is anchored on the status AND the URL.
  test.use({
    storageState: authFile('qa'),
    expectedConsoleErrors: allowErrors(/status of 429.*\/api\/tools\/\d+\/rating:\d/),
  });

  test('rate, change with the keyboard, see the plural, remove', async ({ page }) => {
    const tool = await newTool('rating');
    await page.goto(`/tools/${tool.id}`);

    const section = page.getByTestId('feedback-section');
    await expect(section.getByRole('heading', { level: 2, name: 'Оценки и коментари' })).toBeVisible();
    const summary = section.getByTestId('rating-summary');
    await expect(summary).toHaveText('Още няма оценки');

    // A radio group (a fieldset with a legend), five options, each named „N звезди от 5“.
    const group = section.getByRole('group', { name: 'Твоята оценка' });
    await expect(group.getByRole('radio')).toHaveCount(5);
    await expect(group.getByRole('radio', { name: '1 звезда от 5' })).not.toBeChecked();
    await expect(group.getByText('Без оценка')).toBeVisible();
    // Every star is at least 40 px (Carbon target size).
    for (const label of await group.locator('label').all()) {
      const box = await label.boundingBox();
      expect(box?.width).toBeGreaterThanOrEqual(40);
      expect(box?.height).toBeGreaterThanOrEqual(40);
    }

    // Click the 4th star: saved at once, with a toast, and the text says it (not only the fill).
    await group.locator('label').filter({ hasText: '4 звезди от 5' }).click();
    await expect(page.getByText('Оценката е запазена.')).toBeVisible();
    await expect(summary).toHaveText('4,0 от 5 · 1 оценка');
    await expect(group.getByText('Твоята оценка: 4 от 5')).toBeVisible();
    await expect(group.getByRole('radio', { name: '4 звезди от 5' })).toBeChecked();

    // Keyboard: arrows move AND select (a native radio group), so ArrowLeft twice = 2 stars.
    await group.getByRole('radio', { name: '4 звезди от 5' }).focus();
    await page.keyboard.press('ArrowLeft');
    await page.keyboard.press('ArrowLeft');
    await expect(summary).toHaveText('2,0 от 5 · 1 оценка');
    await expect(group.getByRole('radio', { name: '2 звезди от 5' })).toBeChecked();

    // It survives a reload (the server has it).
    await page.reload();
    await expect(page.getByTestId('feedback-section').getByRole('radio', { name: '2 звезди от 5' })).toBeChecked();

    // A second rater: the average and the plural change („2 оценки“).
    await rateAs('designer', tool.id, 5);
    await page.reload();
    await expect(page.getByTestId('rating-summary')).toHaveText('3,5 от 5 · 2 оценки');

    // Remove: ghost button; the other rating stays („1 оценка“), the button is gone, focus stays in the group.
    await page.getByRole('button', { name: 'Премахни оценката' }).click();
    await expect(page.getByText('Оценката е премахната.')).toBeVisible();
    await expect(page.getByTestId('rating-summary')).toHaveText('5,0 от 5 · 1 оценка');
    await expect(page.getByRole('button', { name: 'Премахни оценката' })).toHaveCount(0);
    await expect(page.getByRole('radio', { name: '1 звезда от 5' })).toBeFocused();
    await expect(page.getByText('Без оценка')).toBeVisible();
  });

  test('a refused save (429) is shown inline and the stars go back', async ({ page }) => {
    const tool = await newTool('rating-429');
    await page.route(`**/api/tools/${tool.id}/rating`, async (route) => {
      if (route.request().method() === 'PUT') {
        await route.fulfill({
          status: 429,
          contentType: 'application/json',
          headers: { 'Retry-After': '30' },
          body: JSON.stringify({ message: 'Твърде много опити. Опитайте отново след 30 сек.' }),
        });
        return;
      }
      await route.continue();
    });
    await page.goto(`/tools/${tool.id}`);

    const group = page.getByRole('group', { name: 'Твоята оценка' });
    await group.locator('label').filter({ hasText: '3 звезди от 5' }).click();

    await expect(page.getByTestId('feedback-section').getByRole('alert')).toContainText('Твърде много промени на оценката. Опитай пак след минута.');
    await expect(group.getByRole('radio', { name: '3 звезди от 5' })).not.toBeChecked();
    await expect(group.getByText('Без оценка')).toBeVisible();
    await expect(page.getByTestId('rating-summary')).toHaveText('Още няма оценки');
  });
});

test.describe("the author's view", () => {
  test.use({ storageState: authFile('frontend') });

  test('has no rating widget, only the explanation', async ({ page }) => {
    const tool = await newTool('author-view'); // written by `frontend`
    await page.goto(`/tools/${tool.id}`);

    const section = page.getByTestId('feedback-section');
    await expect(section.getByText('Не можеш да оценяваш собствения си инструмент.')).toBeVisible();
    await expect(section.getByRole('group', { name: 'Твоята оценка' })).toHaveCount(0);
    await expect(section.getByRole('radio')).toHaveCount(0);
    // The average is still shown to the author.
    await expect(section.getByTestId('rating-summary')).toHaveText('Още няма оценки');
  });
});

test.describe('a tool that is not approved', () => {
  test('has no section and sends no rating or comment request, for the author and the owner', async ({
    browser,
    baseURL,
  }, testInfo) => {
    const author = await ApiClient.as('frontend');
    const name = `E2E smoke pending-feedback ${Date.now()}`;
    const id = await author.createTool(name, 'Асистенти за код'); // a non-owner's tool is pending
    await author.dispose();
    created.push(id);

    for (const role of ['frontend', 'owner'] as const) {
      await asRole(browser, baseURL, testInfo, role, async (page) => {
        const feedbackRequests: string[] = [];
        page.on('request', (request) => {
          if (/\/api\/tools\/\d+\/(rating|comments)/.test(request.url())) {
            feedbackRequests.push(`${request.method()} ${request.url()}`);
          }
        });

        await page.goto(`/tools/${id}`);
        await expect(page.getByRole('heading', { level: 1, name })).toBeVisible();
        await expect(page.getByText('Чака одобрение').first()).toBeVisible();
        await page.waitForLoadState('networkidle');

        await expect(page.getByTestId('feedback-section')).toHaveCount(0);
        await expect(page.getByRole('heading', { name: 'Оценки и коментари' })).toHaveCount(0);
        expect(feedbackRequests, `${role}: no rating or comment request`).toEqual([]);
      });
    }
  });
});
