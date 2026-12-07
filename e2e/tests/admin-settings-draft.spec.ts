import type { Page } from '@playwright/test';

import { ApiClient } from '../support/api';
import { allowErrors, expect, test } from '../support/fixtures';
import { authFile } from '../support/users';

// Manual check: select „Всички потребители“, press „Запази“, close the password dialog with Esc,
// navigate away and come back: the radio still showed „Всички потребители“ although the saved
// policy was `owner` (Cache Components keeps the hidden page and its draft state). A security
// setting must always show the saved value.
//
// The first PUT is answered with a 423 by the test itself: that always opens the password dialog
// (the shared owner session may already hold a fresh confirmation) and the real policy is never
// changed, so nothing here can lock the other accounts out.
const PASSWORD_REQUIRED_ON_SETTINGS = /status of 423.*\/api\/admin\/settings:\d/;

const mainNav = (page: Page) => page.getByRole('navigation', { name: 'Основно меню' });
const adminNav = (page: Page) => page.getByRole('navigation', { name: 'Администрация' });

const ONLY_OWNER = 'Само собственикът';
const EVERYONE = 'Всички потребители';

async function refuseFirstSave(page: Page): Promise<void> {
  let refused = false;
  await page.route('**/api/admin/settings', async (route) => {
    if (route.request().method() === 'PUT' && !refused) {
      refused = true;
      await route.fulfill({
        status: 423,
        contentType: 'application/json',
        body: JSON.stringify({ message: 'Потвърди паролата си, за да продължиш.' }),
      });
      return;
    }
    await route.continue();
  });
}

/** Leaves the settings page and comes back through the links only (no reload: the page stays cached). */
async function leaveAndComeBack(page: Page): Promise<void> {
  await mainNav(page).getByRole('link', { name: 'Табло' }).click();
  await expect(page).toHaveURL(/\/dashboard$/);
  await mainNav(page).getByRole('link', { name: /^Администрация/ }).click();
  await adminNav(page).getByRole('link', { name: 'Настройки' }).click();
  await expect(page.getByRole('heading', { level: 1, name: 'Настройки' })).toBeVisible();
}

// The same problem in the reject dialog: a dialog left open and a half-typed reason must not be
// waiting when the page comes back.
test.describe('admin queue: the reject dialog does not outlive the page', () => {
  test.use({ storageState: authFile('owner') });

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

  test('an open dialog with a typed reason is closed and empty when the page is shown again', async ({
    page,
  }) => {
    const name = `E2E smoke draft ${Date.now()}`;
    const author = await ApiClient.as('frontend');
    try {
      createdIds.push(await author.createTool(name, 'Асистенти за код'));
    } finally {
      await author.dispose();
    }

    await page.goto('/dashboard');
    await mainNav(page).getByRole('link', { name: /^Администрация/ }).click();
    await expect(page.getByRole('heading', { level: 1, name: 'Чакащи инструменти' })).toBeVisible();

    await page.getByRole('button', { name: `Откажи ${name}` }).click();
    const dialog = page.getByRole('dialog', { name: 'Отказ на инструмент' });
    await dialog.getByLabel('Причина за отказа').fill('Недовършена причина');

    // Back and forward: the queue page is hidden and shown again, not rebuilt.
    await page.goBack();
    await expect(page).toHaveURL(/\/dashboard$/);
    await page.goForward();
    await expect(page.getByRole('heading', { level: 1, name: 'Чакащи инструменти' })).toBeVisible();

    await expect(dialog).toBeHidden();
    await page.getByRole('button', { name: `Откажи ${name}` }).click();
    await expect(dialog.getByLabel('Причина за отказа')).toHaveValue('');
  });
});

test.describe('admin settings: a draft never outlives the page', () => {
  test.use({
    storageState: authFile('owner'),
    expectedConsoleErrors: allowErrors(PASSWORD_REQUIRED_ON_SETTINGS),
  });

  test('cancelling the password dialog restores the saved value and says nothing was saved', async ({
    page,
  }) => {
    await refuseFirstSave(page);
    await page.goto('/admin/settings');
    await expect(page.getByRole('radio', { name: new RegExp(ONLY_OWNER) })).toBeChecked();

    await page.getByRole('radio', { name: new RegExp(EVERYONE) }).check();
    await page.getByRole('button', { name: 'Запази' }).click();
    const dialog = page.getByRole('dialog', { name: 'Потвърди паролата' });
    await expect(dialog).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(dialog).toBeHidden();

    await expect(page.getByRole('radio', { name: new RegExp(ONLY_OWNER) })).toBeChecked();
    await expect(page.getByRole('radio', { name: new RegExp(EVERYONE) })).not.toBeChecked();
    await expect(page.getByRole('button', { name: 'Запази' })).toBeDisabled();
    await expect(page.getByText('Промяната не е запазена.')).toBeVisible();
  });

  test('the exact manual-check steps: select, save, Esc, navigate away, come back', async ({
    page,
  }) => {
    await refuseFirstSave(page);
    await page.goto('/admin/settings');
    await page.getByRole('radio', { name: new RegExp(EVERYONE) }).check();
    await page.getByRole('button', { name: 'Запази' }).click();
    await expect(page.getByRole('dialog', { name: 'Потвърди паролата' })).toBeVisible();
    await page.keyboard.press('Escape');

    await leaveAndComeBack(page);

    await expect(page.getByRole('radio', { name: new RegExp(ONLY_OWNER) })).toBeChecked();
    await expect(page.getByRole('radio', { name: new RegExp(EVERYONE) })).not.toBeChecked();
    await expect(page.getByText('Промяната не е запазена.')).toHaveCount(0);
  });

  test('an unsaved selection is dropped when the page is left and visited again', async ({
    page,
  }) => {
    await page.goto('/admin/settings');
    await page.getByRole('radio', { name: new RegExp(EVERYONE) }).check();
    await expect(page.getByRole('button', { name: 'Запази' })).toBeEnabled();

    await leaveAndComeBack(page);

    await expect(page.getByRole('radio', { name: new RegExp(ONLY_OWNER) })).toBeChecked();
    await expect(page.getByRole('radio', { name: new RegExp(EVERYONE) })).not.toBeChecked();
    await expect(page.getByRole('button', { name: 'Запази' })).toBeDisabled();
  });
});
