import type { Page } from '@playwright/test';

import { ApiClient } from '../support/api';
import { allowErrors, expect, guardContext, test } from '../support/fixtures';
import { authFile } from '../support/users';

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

    // The app redirects to the detail page of the new tool and shows a toast.
    await expect(page.getByRole('heading', { level: 1, name })).toBeVisible();
    await expect(page.getByText('Инструментът е добавен.')).toBeVisible();
    await expect(page).toHaveURL(/\/tools\/\d+$/);
    createdId = Number(new URL(page.url()).pathname.split('/').pop());

    // Find it with the search filter.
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

    // Open it and delete it through the confirmation.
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

test.describe('edit and delete permissions', () => {
  // The default page acts as `qa`: neither the creator nor the owner.
  test.use({ storageState: authFile('qa') });

  let toolId: number;
  let toolName: string;

  // The tool belongs to `frontend`; the data is prepared through the API.
  test.beforeAll(async () => {
    toolName = uniqueName('permissions');
    const api = await ApiClient.as('frontend');
    toolId = await api.createTool(toolName, CATEGORY);
    await api.dispose();
  });

  test.afterAll(async () => {
    const api = await ApiClient.as('frontend');
    await api.deleteTool(toolId);
    await api.dispose();
  });

  test('only the creator and the owner see edit and delete', async ({
    page,
    browser,
    baseURL,
  }, testInfo) => {
    // A user who is neither: sees the tool, but no actions.
    await page.goto(`/tools/${toolId}`);
    await expect(page.getByRole('heading', { level: 1, name: toolName })).toBeVisible();
    await expect(page.getByRole('link', { name: 'Редактирай' })).toHaveCount(0);
    await expect(page.getByRole('button', { name: 'Изтрий', exact: true })).toHaveCount(0);

    // Controls: the same page does show the actions to the creator and to the
    // owner. Without these, "count 0" could also mean "the page never loaded".
    for (const role of ['frontend', 'owner'] as const) {
      const context = await browser.newContext({ baseURL, storageState: authFile(role) });
      const guard = guardContext(context, testInfo); // hand-made context: same console guard
      const other = await context.newPage();
      await other.goto(`/tools/${toolId}`);
      await expect(other.getByRole('heading', { level: 1, name: toolName })).toBeVisible();
      await expect(other.getByRole('link', { name: 'Редактирай' })).toBeVisible();
      await expect(other.getByRole('button', { name: 'Изтрий', exact: true })).toBeVisible();
      await guard.finish();
      await context.close();
    }
  });
});
