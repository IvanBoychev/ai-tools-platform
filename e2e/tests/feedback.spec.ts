import { ApiClient } from '../support/api';
import { expect, test } from '../support/fixtures';
import { createApprovedTool, deletePageTool } from '../support/pages';
import { authFile } from '../support/users';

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
