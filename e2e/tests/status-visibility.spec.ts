import type { Browser, Page, TestInfo } from '@playwright/test';

import { ApiClient } from '../support/api';
import { expect, guardContext, test } from '../support/fixtures';
import { authFile, type RoleValue } from '../support/users';

const CATEGORY = 'Асистенти за код';
const PENDING_LABEL = 'Чака одобрение';
const STATUS_LABELS = [PENDING_LABEL, 'Одобрен', 'Отказан'];

const createdIds: number[] = [];

test.afterEach(async () => {
  const owner = await ApiClient.as('owner');
  try {
    for (const id of createdIds.splice(0)) {
      await owner.deleteTool(id);
    }
  } finally {
    await owner.dispose();
  }
});

/** A tool made by the frontend role: pending, because only the owner's tools are approved at once. */
async function createPendingTool(): Promise<{ id: number; name: string }> {
  const name = `E2E smoke status ${Date.now()}`;
  const author = await ApiClient.as('frontend');
  try {
    const id = await author.createTool(name, CATEGORY);
    createdIds.push(id);
    return { id, name };
  } finally {
    await author.dispose();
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

// Day 5, D2: the catalogue (/tools and the dashboard) lists approved tools only, for every role, the
// owner and the author included. Own tools in any status are in Профил; the owner reviews in
// Администрация. The detail link works from both places.
test.describe('a pending tool is not in the catalogue', () => {
  test('for any role, the author and the owner included; present in Профил and Администрация', async ({
    browser,
    baseURL,
  }, testInfo) => {
    const { id, name } = await createPendingTool();

    // Everyone, including the author (`frontend`) and the owner: absent from /tools and the dashboard.
    for (const role of ['qa', 'frontend', 'owner'] as const) {
      await asRole(browser, baseURL, testInfo, role, async (page) => {
        await page.goto(`/tools?search=${encodeURIComponent(name)}`);
        await expect(page.getByText('Няма инструменти по тези филтри.')).toBeVisible();
        await expect(page.getByText(name)).toHaveCount(0);

        await page.goto('/dashboard');
        const latest = page.getByRole('region', { name: 'Последно добавени' });
        await expect(latest.getByRole('heading', { level: 3 }).first()).toBeVisible();
        await expect(latest.getByText(name)).toHaveCount(0);
      });
    }

    // The author finds it in Профил, with its status tag, and the tile opens the detail page.
    await asRole(browser, baseURL, testInfo, 'frontend', async (page) => {
      await page.goto('/profile');
      const tile = page.getByRole('link', { name: new RegExp(name) });
      await expect(tile).toBeVisible();
      await expect(tile.getByText(PENDING_LABEL)).toBeVisible();
      await tile.click();
      await expect(page.getByRole('heading', { level: 1, name })).toBeVisible();
    });

    // The owner finds it in the admin list, and its name opens the detail page.
    await asRole(browser, baseURL, testInfo, 'owner', async (page) => {
      await page.goto(`/admin/tools?${new URLSearchParams({ status: 'pending', q: name })}`);
      const link = page.getByRole('link', { name });
      await expect(link.first()).toBeVisible();
      await link.first().click();
      await expect(page).toHaveURL(new RegExp(`/tools/${id}$`));
      await expect(page.getByRole('heading', { level: 1, name })).toBeVisible();
    });
  });
});

test.describe('approved tools in the catalogue', () => {
  test.use({ storageState: authFile('qa') });

  // The seeded dev data has a pending tool authored by qa itself („Postbot“): the catalogue still
  // does not list it, so these tests look at a tool qa did NOT write.
  test('a tool shows up once approved and carries no status tag', async ({ page }) => {
    const { id, name } = await createPendingTool();
    const search = `/tools?search=${encodeURIComponent(name)}`;

    await page.goto(search);
    await expect(page.getByText('Няма инструменти по тези филтри.')).toBeVisible();

    const owner = await ApiClient.as('owner');
    try {
      await owner.approveTool(id);
    } finally {
      await owner.dispose();
    }

    await page.goto(search);
    const tile = page.getByRole('link', { name: new RegExp(name) });
    await expect(tile).toBeVisible();
    for (const label of STATUS_LABELS) {
      await expect(tile.getByText(label, { exact: true })).toHaveCount(0);
    }
  });

  test('the catalogue shows no status tag at all', async ({ page }) => {
    await page.goto('/tools');
    // The tile titles are h2 here (h1 → h2); on the dashboard they are h3 under a section h2.
    await expect(page.getByRole('heading', { level: 2 }).first()).toBeVisible();

    for (const label of STATUS_LABELS) {
      await expect(page.getByText(label, { exact: true })).toHaveCount(0);
    }
  });
});
