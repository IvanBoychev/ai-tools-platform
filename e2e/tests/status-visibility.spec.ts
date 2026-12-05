import { ApiClient } from '../support/api';
import { expect, test } from '../support/fixtures';
import { authFile } from '../support/users';

const CATEGORY = 'Асистенти за код';
const PENDING_LABEL = 'Чака одобрение';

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

// Manual check: an author saw their own pending tool on the dashboard and in /tools without any
// status, so it looked published. The status is sent only to the author and the owner.
test.describe('status tag on tool tiles: the author', () => {
  test.use({ storageState: authFile('frontend') });

  test('sees „Чака одобрение“ on their pending tool on the dashboard and in /tools', async ({
    page,
  }) => {
    const { name } = await createPendingTool();

    await page.goto('/dashboard');
    const latest = page.getByRole('region', { name: 'Последно добавени' });
    const dashboardTile = latest.getByRole('link', { name: new RegExp(name) });
    await expect(dashboardTile).toBeVisible();
    await expect(dashboardTile.getByText(PENDING_LABEL)).toBeVisible();

    await page.goto(`/tools?search=${encodeURIComponent(name)}`);
    const listTile = page.getByRole('link', { name: new RegExp(name) });
    await expect(listTile).toBeVisible();
    await expect(listTile.getByText(PENDING_LABEL)).toBeVisible();
  });

  test('approved tools show no status tag', async ({ page }) => {
    await page.goto('/tools');
    await expect(page.getByRole('heading', { level: 3 }).first()).toBeVisible();

    await expect(page.getByText('Одобрен', { exact: true })).toHaveCount(0);
  });
});

test.describe('status tag on tool tiles: everyone else', () => {
  test.use({ storageState: authFile('qa') });

  // The seeded dev data has a pending tool authored by qa itself („Postbot“): its author may see its
  // tag, so these tests look at tools qa did NOT write.
  test('a pending tool of someone else is not listed for qa, and carries no tag once approved', async ({
    page,
  }) => {
    const { id, name } = await createPendingTool();
    const search = `/tools?search=${encodeURIComponent(name)}`;

    await page.goto(search);
    await expect(page.getByText('Няма инструменти по тези филтри.')).toBeVisible();
    await expect(page.getByText(name)).toHaveCount(0);

    const owner = await ApiClient.as('owner');
    try {
      await owner.approveTool(id);
    } finally {
      await owner.dispose();
    }

    await page.goto(search);
    const tile = page.getByRole('link', { name: new RegExp(name) });
    await expect(tile).toBeVisible();
    // The API does not send `status` to qa, and an approved tool shows no tag anyway.
    for (const label of [PENDING_LABEL, 'Одобрен', 'Отказан']) {
      await expect(tile.getByText(label, { exact: true })).toHaveCount(0);
    }
  });
});
