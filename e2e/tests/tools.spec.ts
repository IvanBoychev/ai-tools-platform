import type { Browser, Page, TestInfo } from '@playwright/test';

import { ApiClient } from '../support/api';
import { allowErrors, expect, guardContext, test } from '../support/fixtures';
import { authFile, type RoleValue } from '../support/users';

// Seeded by CategorySeeder.
const CATEGORY = 'Асистенти за код';

// Leftovers of an aborted run are recognisable by this prefix (see e2e/README.md).
function uniqueName(kind: string): string {
  return `E2E smoke ${kind} ${Date.now()}`;
}

async function searchFor(page: Page, text: string): Promise<void> {
  await page.getByRole('searchbox', { name: 'Търсене по име' }).fill(text);
  // The search is debounced (300 ms) and written to the URL.
  await expect(page).toHaveURL(/[?&]search=/);
}

const PENDING_BANNER = 'Чака одобрение – вижда се само от теб и администратора.';
const SENT_FOR_APPROVAL = 'Инструментът е изпратен за одобрение.';

/** Fills the create form with the minimum required fields and submits it. */
async function createViaForm(page: Page, name: string): Promise<void> {
  await page.goto('/tools/new');
  await page.getByLabel('Име', { exact: true }).fill(name);
  await page.getByLabel('Линк', { exact: true }).fill('https://example.com');
  await page.getByLabel('Описание').fill('Created by the Playwright smoke tests.');
  await page.getByLabel('Как се използва').fill('Safe to delete.');
  await page
    .getByRole('group', { name: 'Категории' })
    .getByRole('checkbox', { name: CATEGORY })
    .check();
  await page
    .getByRole('group', { name: 'Препоръчани роли' })
    .getByRole('checkbox', { name: 'Frontend', exact: true })
    .check();
  await page.getByRole('button', { name: 'Добави инструмент' }).click();
}

/** The owner approves through the API (the tool must be public before a category filter finds it). */
async function approveAsOwner(id: number): Promise<void> {
  const owner = await ApiClient.as('owner');
  try {
    await owner.approveTool(id);
  } finally {
    await owner.dispose();
  }
}

test.describe('an owner save is approved at once (owner role)', () => {
  test.use({ storageState: authFile('owner') });

  let createdId: number | null = null;

  test.afterEach(async () => {
    if (createdId !== null) {
      const api = await ApiClient.as('owner');
      await api.deleteTool(createdId);
      await api.dispose();
      createdId = null;
    }
  });

  // The owner's tools skip the review: the old toast and no banner, and the tool is in the catalogue.
  test('create keeps „Инструментът е добавен.“, shows no review banner and lists the tool', async ({
    page,
  }) => {
    const name = uniqueName('owner');
    await createViaForm(page, name);

    await expect(page.getByRole('heading', { level: 1, name })).toBeVisible();
    await expect(page.getByText('Инструментът е добавен.')).toBeVisible();
    await expect(page.getByText(SENT_FOR_APPROVAL)).toHaveCount(0);
    await expect(page.getByText(PENDING_BANNER)).toHaveCount(0);
    await expect(page).toHaveURL(/\/tools\/\d+$/);
    createdId = Number(new URL(page.url()).pathname.split('/').pop());

    await page.goto('/tools');
    await searchFor(page, name);
    await expect(page.getByRole('link', { name })).toHaveCount(1);
  });
});

test.describe('tool lifecycle (frontend role)', () => {
  test.use({
    storageState: authFile('frontend'),
    // The test opens the deleted tool on purpose: GET /api/tools/{id} → 404.
    expectedConsoleErrors: allowErrors(/status of 404.*\/api\/tools\/\d+:\d/),
  });

  let createdId: number | null = null;

  // Safety net: if the test fails halfway, do not leave the tool behind.
  test.afterEach(async () => {
    if (createdId !== null) {
      const api = await ApiClient.as('frontend');
      await api.deleteTool(createdId); // 404 (already deleted) is fine
      await api.dispose();
      createdId = null;
    }
  });

  test('create → find by search and category → delete', async ({ page }) => {
    const name = uniqueName('lifecycle');

    // Create, with the minimum required fields and no images.
    await createViaForm(page, name);

    // A non-owner's tool is pending: the app redirects to its detail page (the status banner is
    // there) and the toast says it was sent for approval.
    await expect(page.getByRole('heading', { level: 1, name })).toBeVisible();
    await expect(page.getByText(SENT_FOR_APPROVAL)).toBeVisible();
    await expect(page.getByText(PENDING_BANNER)).toBeVisible();
    await expect(page).toHaveURL(/\/tools\/\d+$/);
    createdId = Number(new URL(page.url()).pathname.split('/').pop());

    // Pending tools are not in the catalogue, not even for their author: the empty state points to Профил.
    await page.goto('/tools');
    await searchFor(page, name);
    await expect(page.getByText('Няма инструменти по тези филтри.')).toBeVisible();
    const hint = page.getByText('Твоите инструменти, които чакат одобрение, са в Профил.');
    await expect(hint).toBeVisible();
    await hint.getByRole('link', { name: 'Профил' }).click();
    await expect(page).toHaveURL(/\/profile$/);

    // Once the owner approves it, the search finds it.
    await approveAsOwner(createdId);
    await page.goto('/tools');
    await searchFor(page, name);
    const card = page.getByRole('link', { name });
    await expect(card).toHaveCount(1);

    // Find it with a category filter.
    await page.getByRole('button', { name: 'Изчисти филтрите' }).click();
    const categorySelect = page.getByRole('combobox', { name: 'Категория' });
    // Option labels carry a count, e.g. "Асистенти за код (3)": read the slug.
    const slug = await categorySelect
      .getByRole('option', { name: new RegExp(`^${CATEGORY}`) })
      .getAttribute('value');
    expect(slug).toBeTruthy();
    await categorySelect.selectOption(slug!);
    await expect(page).toHaveURL(/[?&]category=/);
    await expect(card).toBeVisible();

    // Open it and edit it: a real change by a non-owner sends it back to review, so the app
    // returns to the detail page with the banner and says so; the tool leaves the catalogue.
    await card.click();
    await expect(page.getByRole('heading', { level: 1, name })).toBeVisible();
    await page.getByRole('link', { name: 'Редактирай' }).click();
    await page.getByLabel('Описание').fill('Edited by the Playwright smoke tests.');
    await page.getByRole('button', { name: 'Запази промените' }).click();
    await expect(page.getByText(SENT_FOR_APPROVAL)).toBeVisible();
    await expect(page.getByText(PENDING_BANNER)).toBeVisible();
    await expect(page).toHaveURL(/\/tools\/\d+$/);
    await page.goto('/tools');
    await searchFor(page, name);
    await expect(page.getByText('Няма инструменти по тези филтри.')).toBeVisible();

    // Approved again, then delete it through the confirmation.
    await approveAsOwner(createdId);
    await page.goto('/tools');
    await searchFor(page, name);
    await card.click();
    await expect(page.getByRole('heading', { level: 1, name })).toBeVisible();
    await page.getByRole('button', { name: 'Изтрий', exact: true }).click();
    const dialog = page.getByRole('alertdialog', { name: `Да изтрием ли „${name}“?` });
    await expect(dialog).toBeVisible();
    // Focus starts on the safe action.
    await expect(dialog.getByRole('button', { name: 'Отказ' })).toBeFocused();
    await dialog.getByRole('button', { name: 'Изтрий', exact: true }).click();
    await expect(page).toHaveURL(/\/tools$/);
    await expect(page.getByText('Инструментът е изтрит.')).toBeVisible();

    // It is gone: not in the list, and its page says "not found".
    await searchFor(page, name);
    await expect(page.getByText('Няма инструменти по тези филтри.')).toBeVisible();
    await page.goto(`/tools/${createdId}`);
    await expect(
      page.getByRole('heading', { level: 1, name: 'Инструментът не е намерен.' }),
    ).toBeVisible();
  });
});

/**
 * The tool page as another role, in a fresh context with the same console guard as the
 * fixture: the tool is there, with the edit and delete actions. Used as the "control" next
 * to an assertion that something is missing (without it, "count 0" could also mean "the
 * page never loaded").
 */
async function expectToolWithActions(
  browser: Browser,
  baseURL: string | undefined,
  testInfo: TestInfo,
  role: RoleValue,
  toolId: number,
  toolName: string,
): Promise<void> {
  const context = await browser.newContext({ baseURL, storageState: authFile(role) });
  const guard = guardContext(context, testInfo);
  const page = await context.newPage();
  await page.goto(`/tools/${toolId}`);
  await expect(page.getByRole('heading', { level: 1, name: toolName })).toBeVisible();
  await expect(page.getByRole('link', { name: 'Редактирай' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Изтрий', exact: true })).toBeVisible();
  await guard.finish();
  await context.close();
}

test.describe('visibility and permissions', () => {
  // The default page acts as `qa`: neither the creator nor the owner.
  test.use({
    storageState: authFile('qa'),
    // The first test opens a hidden tool on purpose: GET /api/tools/{id} → 404.
    expectedConsoleErrors: allowErrors(/status of 404.*\/api\/tools\/\d+:\d/),
  });

  let pendingId: number;
  let pendingName: string;
  let approvedId: number;

  // A new tool of `frontend` is pending, so hidden from everyone but its author and the owner.
  // `Cursor` is a seeded, approved tool of `frontend`. The data is prepared through the API.
  test.beforeAll(async () => {
    pendingName = uniqueName('pending');
    const api = await ApiClient.as('frontend');
    pendingId = await api.createTool(pendingName, CATEGORY);
    approvedId = await api.findToolId('Cursor');
    await api.dispose();
  });

  test.afterAll(async () => {
    const api = await ApiClient.as('frontend');
    await api.deleteTool(pendingId);
    await api.dispose();
  });

  test('a pending tool is hidden from others, but its author and the owner see it', async ({
    page,
    browser,
    baseURL,
  }, testInfo) => {
    // Someone else: the same "not found" view as for a missing tool, and no trace in the list.
    await page.goto(`/tools/${pendingId}`);
    await expect(
      page.getByRole('heading', { level: 1, name: 'Инструментът не е намерен.' }),
    ).toBeVisible();
    await page.goto('/tools');
    await searchFor(page, pendingName);
    await expect(page.getByText('Няма инструменти по тези филтри.')).toBeVisible();

    // Controls: the author and the owner do see it.
    for (const role of ['frontend', 'owner'] as const) {
      await expectToolWithActions(browser, baseURL, testInfo, role, pendingId, pendingName);
    }
  });

  test('on an approved tool only the creator and the owner see edit and delete', async ({
    page,
    browser,
    baseURL,
  }, testInfo) => {
    // A user who is neither: sees the tool, but no actions.
    await page.goto(`/tools/${approvedId}`);
    await expect(page.getByRole('heading', { level: 1, name: 'Cursor' })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Редактирай' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Изтрий', exact: true })).toHaveCount(0);

    for (const role of ['frontend', 'owner'] as const) {
      await expectToolWithActions(browser, baseURL, testInfo, role, approvedId, 'Cursor');
    }
  });
});
