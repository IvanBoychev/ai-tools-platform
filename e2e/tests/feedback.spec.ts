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

// ---- comments: list, form, „Покажи още“ (Stage 4b, commit 4a) --------------------------------------

/** `role` posts a comment through the API (the create limit is 10 a minute per user: keep it low). */
async function commentAs(role: RoleValue, toolId: number, body: string): Promise<number> {
  const api = await ApiClient.as(role);
  try {
    return await api.addComment(toolId, body);
  } finally {
    await api.dispose();
  }
}

const feedback = (page: Page) => page.getByTestId('feedback-section');
const commentRows = (page: Page) => feedback(page).getByTestId('comment');

test.describe('comments: the form and the list', () => {
  test.use({ storageState: authFile('qa') });

  test('empty state, a two-line comment with a live counter, shown as text with its line break', async ({
    page,
  }) => {
    const tool = await newTool('comments');
    await page.goto(`/tools/${tool.id}`);
    const section = feedback(page);

    await expect(section.getByRole('heading', { level: 3, name: 'Коментари' })).toBeVisible();
    await expect(section.getByText('Още няма коментари. Бъди първият.')).toBeVisible();

    const box = section.getByLabel('Добави коментар');
    await expect(section.getByText('0 / 1000')).toBeVisible();
    const text = 'Първи ред\nВтори ред';
    await box.fill(text);
    await expect(section.getByText(`${text.length} / 1000`)).toBeVisible();

    await section.getByRole('button', { name: 'Публикувай' }).click();
    await expect(page.getByText('Коментарът е публикуван.')).toBeVisible();
    await expect(box).toHaveValue('');
    await expect(section.getByText('0 / 1000')).toBeVisible();
    await expect(section.getByText('Още няма коментари. Бъди първият.')).toHaveCount(0);

    const row = commentRows(page);
    await expect(row).toHaveCount(1);
    await expect(row.getByText('Георги Николов')).toBeVisible();
    const time = row.locator('time');
    await expect(time).toHaveAttribute('datetime', /^\d{4}-\d{2}-\d{2}T/);
    await expect(time).toHaveAttribute('title', /\d/); // the exact moment, for a mouse user
    // Relative („току-що“), or a minute or two when the container's clock runs a little behind.
    await expect(time).toHaveText(/^(току-що|преди \d+ мин\.)$/);
    const body = row.getByTestId('comment-body');
    await expect(body).toHaveCSS('white-space', 'pre-line');
    expect(await body.evaluate((element) => (element as HTMLElement).innerText)).toBe(text);
    await expect(row.getByText('(редактиран)')).toHaveCount(0);
  });

  test('a whitespace-only comment is refused in the field and nothing is sent', async ({ page }) => {
    const tool = await newTool('comments-blank');
    await page.goto(`/tools/${tool.id}`);
    const posts: string[] = [];
    page.on('request', (request) => {
      if (request.method() === 'POST' && /\/comments/.test(request.url())) {
        posts.push(request.url());
      }
    });

    const box = feedback(page).getByLabel('Добави коментар');
    await box.fill('   \n  ');
    await feedback(page).getByRole('button', { name: 'Публикувай' }).click();

    await expect(feedback(page).getByText('Напиши коментар.')).toBeVisible();
    await expect(box).toBeFocused();
    expect(posts).toEqual([]);
  });

  test('a comment with HTML is shown as text and nothing runs', async ({ page }) => {
    const tool = await newTool('comments-xss');
    const dialogs: string[] = [];
    page.on('dialog', (dialog) => {
      dialogs.push(dialog.message());
      void dialog.dismiss();
    });
    await page.goto(`/tools/${tool.id}`);

    const payload = '<script>alert(1)</script>\n<img src=x onerror="window.__xss=1">';
    await feedback(page).getByLabel('Добави коментар').fill(payload);
    await feedback(page).getByRole('button', { name: 'Публикувай' }).click();
    await expect(commentRows(page)).toHaveCount(1);

    const check = async () => {
      const body = commentRows(page).getByTestId('comment-body');
      // The text is there, byte for byte, with its line break ...
      await expect(body).toBeVisible();
      expect(await body.evaluate((element) => (element as HTMLElement).innerText)).toBe(payload);
      // ... and it is text: no element came out of it, nothing ran, no dialog opened.
      await expect(commentRows(page).locator('script, img')).toHaveCount(0);
      await expect(body).toHaveCSS('unicode-bidi', 'isolate');
      expect(await page.evaluate(() => (window as unknown as { __xss?: number }).__xss)).toBeUndefined();
    };
    await check();

    // And again after a reload: the stored text comes back from the API and is still only text.
    await page.reload();
    await expect(commentRows(page)).toHaveCount(1);
    await check();
    expect(dialogs).toEqual([]);
  });

  test('the tool\'s author can comment on their own tool', async ({ browser, baseURL }, testInfo) => {
    const tool = await newTool('comments-author'); // written by `frontend`
    await asRole(browser, baseURL, testInfo, 'frontend', async (page) => {
      await page.goto(`/tools/${tool.id}`);
      await feedback(page).getByLabel('Добави коментар').fill('Отговор от автора.');
      await feedback(page).getByRole('button', { name: 'Публикувай' }).click();
      await expect(commentRows(page).getByText('Елена Петрова')).toBeVisible();
      await expect(commentRows(page).getByText('Отговор от автора.')).toBeVisible();
    });
  });

  test('a half-typed comment is gone when the page is shown again', async ({ page }) => {
    const tool = await newTool('comments-draft');
    await page.goto(`/tools?search=${encodeURIComponent(tool.name)}`);
    await page.getByRole('link', { name: new RegExp(tool.name) }).click();
    await expect(page.getByRole('heading', { level: 1, name: tool.name })).toBeVisible();

    await feedback(page).getByLabel('Добави коментар').fill('Недовършен коментар');
    await expect(feedback(page).getByText('19 / 1000')).toBeVisible();

    // Back and forward: the tool page is hidden and shown again, not rebuilt (Cache Components).
    await page.goBack();
    await expect(page).toHaveURL(/\/tools\?search=/);
    await page.goForward();
    await expect(page.getByRole('heading', { level: 1, name: tool.name })).toBeVisible();

    await expect(feedback(page).getByLabel('Добави коментар')).toHaveValue('');
    await expect(feedback(page).getByText('0 / 1000')).toBeVisible();
    // The re-shown page reloads the tool and its comments: let them land before the tool is deleted.
    await expect(feedback(page).getByText('Още няма коментари. Бъди първият.')).toBeVisible();
    await page.waitForLoadState('networkidle');
  });
});

test.describe('comments at 375 px', () => {
  test.use({ storageState: authFile('qa'), viewport: { width: 375, height: 812 } });

  test('a very long unbroken text does not push the page sideways', async ({ page }) => {
    const tool = await newTool('comments-375');
    await commentAs('pm', tool.id, 'x'.repeat(300));
    await page.goto(`/tools/${tool.id}`);

    await expect(commentRows(page)).toHaveCount(1);
    const overflow = await page.evaluate(
      () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
    );
    expect(overflow).toBeLessThanOrEqual(0);

    const button = feedback(page).getByRole('button', { name: 'Публикувай' });
    await button.scrollIntoViewIfNeeded();
    const box = await button.boundingBox();
    expect(box).not.toBeNull();
    expect(box!.x + box!.width).toBeLessThanOrEqual(375);
  });
});

test.describe('„Покажи още“', () => {
  test.use({ storageState: authFile('qa') });

  test('loads the next page, says how many are shown and hands the focus to the first new row', async ({
    page,
  }) => {
    const tool = await newTool('comments-more');
    // 21 comments from five users (4-5 each: the create limit is 10 a minute per user, and the rest of this
    // file uses the same users).
    const ids: number[] = [];
    const perRole = { backend: 5, designer: 4, pm: 4, frontend: 4, owner: 4 } as const;
    for (const [role, count] of Object.entries(perRole) as [RoleValue, number][]) {
      for (let n = 1; n <= count; n++) {
        ids.push(await commentAs(role, tool.id, `${role} ${n}`));
      }
    }
    await page.goto(`/tools/${tool.id}`);

    await expect(commentRows(page)).toHaveCount(20);
    await expect(feedback(page).getByText('Показани: 20 от 21')).toBeVisible();

    await feedback(page).getByRole('button', { name: 'Покажи още' }).click();

    await expect(commentRows(page)).toHaveCount(21);
    await expect(feedback(page).getByText(/Показани:/)).toHaveCount(0);
    await expect(feedback(page).getByRole('button', { name: 'Покажи още' })).toHaveCount(0);
    // Newest first, so the one that came in on the second page is the oldest: the first comment made.
    await expect(commentRows(page).last()).toBeFocused();
    await expect(commentRows(page).last()).toHaveAttribute('id', `comment-${ids[0]}`);
  });
});

test.describe('comment form errors', () => {
  test.use({
    storageState: authFile('qa'),
    expectedConsoleErrors: allowErrors(/status of 4(22|29).*\/api\/tools\/\d+\/comments:\d/),
  });

  test('429 is shown inline and the draft is kept', async ({ page }) => {
    const tool = await newTool('comments-429');
    await page.route(`**/api/tools/${tool.id}/comments`, async (route) => {
      if (route.request().method() === 'POST') {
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

    const box = feedback(page).getByLabel('Добави коментар');
    await box.fill('Моят коментар');
    await feedback(page).getByRole('button', { name: 'Публикувай' }).click();

    await expect(feedback(page).getByRole('alert')).toContainText(
      'Твърде много коментари. Опитай пак след минута.',
    );
    await expect(box).toHaveValue('Моят коментар');
    await expect(commentRows(page)).toHaveCount(0);
  });

  test('422 is shown under the field and the draft is kept', async ({ page }) => {
    const tool = await newTool('comments-422');
    await page.route(`**/api/tools/${tool.id}/comments`, async (route) => {
      if (route.request().method() === 'POST') {
        await route.fulfill({
          status: 422,
          contentType: 'application/json',
          body: JSON.stringify({
            message: 'Невалидни данни.',
            errors: { body: ['Коментарът е твърде дълъг.'] },
          }),
        });
        return;
      }
      await route.continue();
    });
    await page.goto(`/tools/${tool.id}`);

    const box = feedback(page).getByLabel('Добави коментар');
    await box.fill('Моят коментар');
    await feedback(page).getByRole('button', { name: 'Публикувай' }).click();

    await expect(feedback(page).getByText('Коментарът е твърде дълъг.')).toBeVisible();
    await expect(box).toHaveAttribute('aria-invalid', 'true');
    await expect(box).toHaveValue('Моят коментар');
  });
});
// ---- comments: edit, delete, moderation (Stage 4b, commit 4b) ---------------------------------------

test.describe('comments: edit your own', () => {
  test.use({ storageState: authFile('qa') });

  test('starts in the field, saves with „(редактиран)“; cancel and Esc drop the draft; focus returns', async ({
    page,
  }) => {
    const tool = await newTool('comments-edit');
    const original = 'Първоначален текст';
    await commentAs('qa', tool.id, original);
    await page.goto(`/tools/${tool.id}`);

    const row = commentRows(page).first();
    const editButton = row.getByRole('button', { name: 'Редактирай коментара от Георги Николов' });
    const editor = row.getByRole('textbox', { name: 'Редактирай коментара' });

    // „Отказ“: the draft is dropped, nothing is marked as edited, the focus is back on „Редактирай“.
    await editButton.click();
    await expect(editor).toBeFocused();
    await expect(editor).toHaveValue(original);
    await expect(row.getByText(`${original.length} / 1000`)).toBeVisible();
    await editor.fill('Чернова, която ще отпадне');
    await row.getByRole('button', { name: 'Отказ' }).click();
    await expect(row.getByTestId('comment-body')).toHaveText(original);
    await expect(editButton).toBeFocused();
    await expect(row.getByText('(редактиран)')).toHaveCount(0);

    // Esc does the same.
    await editButton.click();
    await editor.fill('Друга чернова');
    await page.keyboard.press('Escape');
    await expect(row.getByTestId('comment-body')).toHaveText(original);
    await expect(editButton).toBeFocused();

    // „Запази“.
    await editButton.click();
    await editor.fill('Поправен текст');
    await row.getByRole('button', { name: 'Запази' }).click();
    await expect(page.getByText('Коментарът е запазен.')).toBeVisible();
    await expect(row.getByTestId('comment-body')).toHaveText('Поправен текст');
    await expect(row.getByText('(редактиран)')).toBeVisible();
    await expect(editButton).toBeFocused();

    // It is stored: the reload shows the new text and the mark.
    await page.reload();
    await expect(commentRows(page).first().getByTestId('comment-body')).toHaveText('Поправен текст');
    await expect(commentRows(page).first().getByText('(редактиран)')).toBeVisible();
  });

});

// The viewers of the next groups differ on purpose: creating comments is limited to 10 a minute per user
// and this file makes many. Which role is signed in does not matter for what these check.
test.describe('comments: edit, unchanged text', () => {
  test.use({ storageState: authFile('pm') });

  test('saving the same text sends nothing and does not mark the comment as edited', async ({ page }) => {
    const tool = await newTool('comments-same');
    await commentAs('pm', tool.id, 'Същият текст');
    await page.goto(`/tools/${tool.id}`);
    const patches: string[] = [];
    page.on('request', (request) => {
      if (request.method() === 'PATCH') {
        patches.push(request.url());
      }
    });

    const row = commentRows(page).first();
    await row.getByRole('button', { name: /^Редактирай/ }).click();
    await row.getByRole('button', { name: 'Запази' }).click();

    await expect(row.getByRole('textbox', { name: 'Редактирай коментара' })).toHaveCount(0);
    await expect(row.getByText('(редактиран)')).toHaveCount(0);
    expect(patches).toEqual([]);
  });
});

test.describe('comments: who has buttons, one edit at a time', () => {
  test.use({ storageState: authFile('designer') });

  test('only your own comments have buttons, and only one edit is open at a time', async ({ page }) => {
    const tool = await newTool('comments-one-edit');
    await commentAs('designer', tool.id, 'Моят първи');
    await commentAs('designer', tool.id, 'Моят втори');
    await commentAs('pm', tool.id, 'Чужд коментар');
    await page.goto(`/tools/${tool.id}`);
    await expect(commentRows(page)).toHaveCount(3);

    const foreign = commentRows(page).filter({ hasText: 'Чужд коментар' });
    await expect(foreign.getByRole('button')).toHaveCount(0);

    const first = commentRows(page).filter({ hasText: 'Моят първи' });
    const second = commentRows(page).filter({ hasText: 'Моят втори' });
    await first.getByRole('button', { name: /^Редактирай/ }).click();
    await expect(first.getByRole('textbox', { name: 'Редактирай коментара' })).toBeVisible();
    await second.getByRole('button', { name: /^Редактирай/ }).click();
    await expect(second.getByRole('textbox', { name: 'Редактирай коментара' })).toBeVisible();
    // The first editor (and its draft) is closed.
    await expect(first.getByRole('textbox', { name: 'Редактирай коментара' })).toHaveCount(0);
    await expect(page.getByRole('textbox', { name: 'Редактирай коментара' })).toHaveCount(1);
  });
});
test.describe('comments: delete your own', () => {
  test.use({ storageState: authFile('designer') });

  test('asks first (focus on „Отказ“, Esc keeps it), then removes it and moves the focus to the heading', async ({
    page,
  }) => {
    const tool = await newTool('comments-delete');
    await commentAs('designer', tool.id, 'За изтриване');
    await page.goto(`/tools/${tool.id}`);

    const row = commentRows(page).first();
    const trigger = row.getByRole('button', { name: 'Изтрий коментара от Николета Стоянова' });
    await trigger.click();
    const dialog = page.getByRole('alertdialog', { name: 'Да изтрием ли коментара?' });
    await expect(dialog).toBeVisible();
    await expect(dialog.getByText('Коментарът ще бъде изтрит окончателно.')).toBeVisible();
    await expect(dialog.getByText(/одит лога/)).toHaveCount(0); // your own: not a moderation
    await expect(dialog.getByRole('button', { name: 'Отказ' })).toBeFocused();

    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();
    await expect(trigger).toBeFocused();
    await expect(commentRows(page)).toHaveCount(1);

    await trigger.click();
    await dialog.getByRole('button', { name: 'Изтрий' }).click();
    await expect(page.getByText('Коментарът е изтрит.')).toBeVisible();
    await expect(commentRows(page)).toHaveCount(0);
    await expect(feedback(page).getByText('Още няма коментари. Бъди първият.')).toBeVisible();
    // The button that had the focus is gone: the heading takes it.
    await expect(feedback(page).getByRole('heading', { level: 3, name: 'Коментари' })).toBeFocused();
  });
});

test.describe('the owner moderates comments', () => {
  test.use({ storageState: authFile('owner') });

  test("deletes someone else's comment, cannot edit it, and the audit log records it without the text", async ({
    page,
  }) => {
    const tool = await newTool('comments-moderation');
    const text = 'Неподходящ коментар на qa';
    const commentId = await commentAs('qa', tool.id, text);
    await page.goto(`/tools/${tool.id}`);

    const row = commentRows(page).first();
    await expect(row.getByRole('button', { name: /^Редактирай/ })).toHaveCount(0); // not even the owner edits
    await row.getByRole('button', { name: 'Изтрий коментара от Георги Николов' }).click();
    const dialog = page.getByRole('alertdialog', { name: 'Да изтрием ли коментара?' });
    await expect(dialog).toContainText(
      'Коментарът на Георги Николов ще бъде изтрит окончателно. Изтриването се записва в одит лога.',
    );
    await dialog.getByRole('button', { name: 'Изтрий' }).click();
    await expect(page.getByText('Коментарът е изтрит.')).toBeVisible();
    await expect(commentRows(page)).toHaveCount(0);

    await page.goto('/admin/audit?action=comment.');
    await expect(page.getByRole('heading', { level: 1, name: 'Одит лог' })).toBeVisible();
    const auditRow = page
      .getByRole('row')
      .filter({ hasText: tool.name })
      .filter({ hasText: 'Изтрит коментар (модерация)' });
    await expect(auditRow).toBeVisible();
    await expect(auditRow).toContainText('Иван Иванов');
    await expect(auditRow).toContainText(`Коментар №${commentId}`);
    await expect(auditRow).toContainText(/Автор №\d+/);
    // Ids only: the text of the comment is never written down, and no raw JSON is shown.
    await expect(auditRow).not.toContainText(text);
    await expect(auditRow).not.toContainText('{');
  });

  test("the owner's own comment has both buttons and no audit sentence", async ({ page }) => {
    const tool = await newTool('comments-owner-own');
    await commentAs('owner', tool.id, 'Коментар на собственика');
    await page.goto(`/tools/${tool.id}`);

    const row = commentRows(page).first();
    await expect(row.getByRole('button', { name: 'Редактирай коментара от Иван Иванов' })).toBeVisible();
    await row.getByRole('button', { name: 'Изтрий коментара от Иван Иванов' }).click();
    const dialog = page.getByRole('alertdialog', { name: 'Да изтрием ли коментара?' });
    await expect(dialog).toContainText('Коментарът ще бъде изтрит окончателно.');
    await expect(dialog.getByText(/одит лога/)).toHaveCount(0);
    await dialog.getByRole('button', { name: 'Отказ' }).click();
    await expect(dialog).toBeHidden();
  });

  test('a comment without an author is shown as „Изтрит потребител“', async ({ page }) => {
    const tool = await newTool('comments-no-author');
    await commentAs('qa', tool.id, 'Писал го е изтрит потребител');
    // The API sends `author: null` once an account is removed (nothing in the app can remove one).
    await page.route(new RegExp(`/api/tools/${tool.id}/comments\\?page=1`), async (route) => {
      const response = await route.fetch();
      const json = await response.json();
      json.data = json.data.map((comment: object) => ({
        ...comment,
        author: null,
        can: { update: false, delete: true },
      }));
      await route.fulfill({ response, json });
    });
    await page.goto(`/tools/${tool.id}`);

    const row = commentRows(page).first();
    await expect(row.getByText('Изтрит потребител', { exact: true })).toBeVisible();
    await row.getByRole('button', { name: 'Изтрий коментара от Изтрит потребител' }).click();
    await expect(page.getByRole('alertdialog')).toContainText('Коментарът на Изтрит потребител ще бъде изтрит');
  });
});

test.describe('comment edit and delete errors', () => {
  test.use({
    storageState: authFile('backend'),
    expectedConsoleErrors: allowErrors(/status of (404|429|500).*\/api\/comments\/\d+:\d/),
  });

  /** Answers `method` on this comment with a fixed status; everything else goes through. */
  async function answer(page: Page, commentId: number, method: string, status: number, body: object) {
    await page.route(`**/api/comments/${commentId}`, async (route) => {
      if (route.request().method() === method) {
        await route.fulfill({ status, contentType: 'application/json', body: JSON.stringify(body) });
        return;
      }
      await route.continue();
    });
  }

  test('an edit refused with 429 says so inline and keeps the draft', async ({ page }) => {
    const tool = await newTool('comments-edit-429');
    const id = await commentAs('backend', tool.id, 'Текст');
    await answer(page, id, 'PATCH', 429, { message: 'Твърде много опити. Опитайте отново след 30 сек.' });
    await page.goto(`/tools/${tool.id}`);

    const row = commentRows(page).first();
    await row.getByRole('button', { name: /^Редактирай/ }).click();
    const editor = row.getByRole('textbox', { name: 'Редактирай коментара' });
    await editor.fill('Нов текст');
    await row.getByRole('button', { name: 'Запази' }).click();

    await expect(row.getByRole('alert')).toContainText('Твърде много редакции. Опитай пак след минута.');
    await expect(editor).toHaveValue('Нов текст');
    await expect(editor).toBeFocused();
  });

  test('an edit of a comment that is gone (404) takes the row out and says so', async ({ page }) => {
    const tool = await newTool('comments-edit-404');
    const id = await commentAs('backend', tool.id, 'Текст');
    await answer(page, id, 'PATCH', 404, { message: 'Не е намерено.' });
    await page.goto(`/tools/${tool.id}`);

    const row = commentRows(page).first();
    await row.getByRole('button', { name: /^Редактирай/ }).click();
    await row.getByRole('textbox', { name: 'Редактирай коментара' }).fill('Нов текст');
    await row.getByRole('button', { name: 'Запази' }).click();

    await expect(commentRows(page)).toHaveCount(0);
    await expect(feedback(page).getByTestId('comments-notice')).toContainText('Коментарът вече не съществува.');
    await expect(feedback(page).getByRole('heading', { level: 3, name: 'Коментари' })).toBeFocused();
  });

  test('a failed delete (500) is shown inside the dialog, which stays open', async ({ page }) => {
    const tool = await newTool('comments-delete-500');
    const id = await commentAs('backend', tool.id, 'Текст');
    await answer(page, id, 'DELETE', 500, { message: 'Server Error' });
    await page.goto(`/tools/${tool.id}`);

    await commentRows(page).first().getByRole('button', { name: /^Изтрий/ }).click();
    const dialog = page.getByRole('alertdialog');
    await dialog.getByRole('button', { name: 'Изтрий' }).click();

    await expect(dialog.getByRole('alert')).toContainText('Възникна грешка. Опитай отново.');
    await expect(dialog).toBeVisible();
    await expect(commentRows(page)).toHaveCount(1);
    await dialog.getByRole('button', { name: 'Отказ' }).click();
    await expect(dialog).toBeHidden();
  });

  test('a delete of a comment that is gone (404) closes the dialog and says so', async ({ page }) => {
    const tool = await newTool('comments-delete-404');
    const id = await commentAs('backend', tool.id, 'Текст');
    await answer(page, id, 'DELETE', 404, { message: 'Не е намерено.' });
    await page.goto(`/tools/${tool.id}`);

    await commentRows(page).first().getByRole('button', { name: /^Изтрий/ }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Изтрий' }).click();

    await expect(page.getByRole('alertdialog')).toBeHidden();
    await expect(commentRows(page)).toHaveCount(0);
    await expect(feedback(page).getByTestId('comments-notice')).toContainText('Коментарът вече не съществува.');
  });
});

test.describe('comment edit and delete: nothing outlives the page', () => {
  test.use({ storageState: authFile('designer') });

  test('an open edit with a draft and an open delete dialog are gone when the page is shown again', async ({
    page,
  }) => {
    const tool = await newTool('comments-draft-edit');
    const original = 'Мой коментар';
    await commentAs('designer', tool.id, original);
    await page.goto(`/tools?search=${encodeURIComponent(tool.name)}`);
    await page.getByRole('link', { name: new RegExp(tool.name) }).click();
    await expect(page.getByRole('heading', { level: 1, name: tool.name })).toBeVisible();

    const row = commentRows(page).first();
    await row.getByRole('button', { name: /^Редактирай/ }).click();
    await row.getByRole('textbox', { name: 'Редактирай коментара' }).fill('Недовършена редакция');

    await page.goBack();
    await expect(page).toHaveURL(/\/tools\?search=/);
    await page.goForward();
    await expect(page.getByRole('heading', { level: 1, name: tool.name })).toBeVisible();

    await expect(page.getByRole('textbox', { name: 'Редактирай коментара' })).toHaveCount(0);
    await expect(commentRows(page).first().getByTestId('comment-body')).toHaveText(original);

    // The delete dialog, left open, is closed too.
    await commentRows(page).first().getByRole('button', { name: /^Изтрий/ }).click();
    await expect(page.getByRole('alertdialog')).toBeVisible();
    await page.goBack();
    await expect(page).toHaveURL(/\/tools\?search=/);
    await page.goForward();
    await expect(page.getByRole('heading', { level: 1, name: tool.name })).toBeVisible();
    await expect(page.getByRole('alertdialog')).toHaveCount(0);
    await expect(commentRows(page)).toHaveCount(1);
    await page.waitForLoadState('networkidle'); // the re-show requests must land before the tool is deleted
  });
});
// A tool that goes back to review while its page is hidden (an author's edit): the page is shown again
// with the last known tool (approved), and the section must not ask for comments of a tool that is not
// approved any more (the API answers 422, a console error the guard fails). Found by the full run:
// `tools.spec.ts` "create → find … → delete" edits an approved tool and comes back to its page.
test.describe('a tool that went back to review while its page was hidden', () => {
  test.use({ storageState: authFile('frontend') });

  test('shows no section and asks for no comments when the page is shown again', async ({ page }) => {
    const tool = await newTool('comments-back-to-review');
    await page.goto(`/tools?search=${encodeURIComponent(tool.name)}`);
    await page.getByRole('link', { name: new RegExp(tool.name) }).click();
    await expect(feedback(page)).toBeVisible();
    await page.goBack(); // the tool page is hidden, not rebuilt

    const api = await ApiClient.as('frontend');
    try {
      await api.updateTool(tool.id, tool.name, 'Асистенти за код', 'Changed while the page was hidden.');
    } finally {
      await api.dispose();
    }

    const commentRequests: string[] = [];
    page.on('request', (request) => {
      if (/\/comments/.test(request.url())) {
        commentRequests.push(request.url());
      }
    });
    await page.goForward();
    await expect(page.getByText('Чака одобрение – вижда се само от теб и администратора.')).toBeVisible();
    await expect(feedback(page)).toHaveCount(0);
    await page.waitForLoadState('networkidle');
    expect(commentRequests).toEqual([]);
  });
});