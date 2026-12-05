import type { Browser, Page, TestInfo } from '@playwright/test';

import { ApiClient } from '../support/api';
import { allowErrors, expect, GUEST_SESSION_PROBE, guardContext, test } from '../support/fixtures';
import {
  confirmPasswordIfAsked,
  enableTwoFactorThroughUi,
  PASSWORD_REQUIRED,
} from '../support/two-factor-ui';
import { authFile, submitCredentials, TWOFA_USER, type RoleValue } from '../support/users';

const CATEGORY = 'Асистенти за код';
const GUEST = { cookies: [], origins: [] };

const mainNav = (page: Page) => page.getByRole('navigation', { name: 'Основно меню' });

/** The queue row (`li`) of a tool, found by its unique name. */
const queueRow = (page: Page, name: string) =>
  page.getByRole('listitem').filter({ hasText: name });

const banner = (page: Page) => page.getByRole('region', { name: 'Статус на одобрение' });

/** A tool made by the frontend role: pending, because only the owner's tools are approved at once. */
const createdIds: number[] = [];

async function createPendingTool(kind: string): Promise<{ id: number; name: string }> {
  const name = `E2E smoke admin ${kind} ${Date.now()}`;
  const author = await ApiClient.as('frontend');
  try {
    const id = await author.createTool(name, CATEGORY);
    createdIds.push(id);
    return { id, name };
  } finally {
    await author.dispose();
  }
}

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

/**
 * A second browser as another role (the author's view), with the same console-error guard as the
 * test's own page. Call `finish()` at the end of the test.
 */
async function openAs(browser: Browser, role: RoleValue, testInfo: TestInfo) {
  const context = await browser.newContext({
    storageState: authFile(role),
    baseURL: testInfo.project.use.baseURL,
  });
  const guard = guardContext(context, testInfo);
  const page = await context.newPage();
  return {
    page,
    async finish() {
      try {
        await guard.finish();
      } finally {
        await context.close();
      }
    },
  };
}

test.describe('admin: approval queue', () => {
  test.use({ storageState: authFile('owner') });

  test('approve: the tool leaves the queue, becomes visible to others, the badge counts down', async ({
    page,
  }) => {
    const { id, name } = await createPendingTool('approve');
    const qa = await ApiClient.as('qa');
    try {
      // Pending: hidden from everyone but its author and the owner (404, not 403).
      expect(await qa.toolHttpStatus(id)).toBe(404);

      await page.goto('/admin');
      await expect(page.getByRole('heading', { level: 1, name: 'Чакащи инструменти' })).toBeVisible();

      const row = queueRow(page, name);
      await expect(row).toBeVisible();
      await expect(row.getByRole('link', { name })).toHaveAttribute('href', `/tools/${id}`);
      await expect(row).toContainText('Елена Петрова');
      await expect(row).toContainText('Frontend');

      // The nav badge and the „Чакащи (N)“ link show the same number.
      const badge = page.getByTestId('nav-pending-count');
      await expect(badge).toBeVisible();
      const before = Number(await badge.textContent());
      await expect(
        page.getByRole('navigation', { name: 'Администрация' }).getByRole('link', { name: `Чакащи (${before})` }),
      ).toBeVisible();

      await row.getByRole('button', { name: `Одобри ${name}` }).click();
      await expect(page.getByText('Инструментът е одобрен')).toBeVisible();
      await expect(row).toHaveCount(0);

      if (before > 1) {
        await expect(badge).toHaveText(String(before - 1));
      } else {
        await expect(badge).toHaveCount(0);
      }

      expect(await qa.toolHttpStatus(id)).toBe(200);
    } finally {
      await qa.dispose();
    }
  });

  test('reject: a reason is required, the author sees it, the audit log records it', async ({
    page,
    browser,
  }, testInfo) => {
    const { id, name } = await createPendingTool('reject');
    const reason = 'Липсва описание как се използва.';

    await page.goto('/admin');
    const row = queueRow(page, name);
    await expect(row).toBeVisible();
    await row.getByRole('button', { name: `Откажи ${name}` }).click();

    const dialog = page.getByRole('dialog', { name: 'Отказ на инструмент' });
    await expect(dialog).toBeVisible();
    await expect(dialog.getByText('0 / 500')).toBeVisible();

    // The reason is required: nothing is sent without one.
    await dialog.getByRole('button', { name: 'Откажи инструмента' }).click();
    await expect(dialog.getByText('Въведи причина за отказа.')).toBeVisible();

    await dialog.getByLabel('Причина за отказа').fill(reason);
    await expect(dialog.getByText(`${reason.length} / 500`)).toBeVisible();
    await dialog.getByRole('button', { name: 'Откажи инструмента' }).click();

    await expect(page.getByText('Инструментът е отказан')).toBeVisible();
    await expect(dialog).toBeHidden();
    await expect(row).toHaveCount(0);

    // The author sees the reason on the tool page, and that editing sends it for review again.
    const author = await openAs(browser, 'frontend', testInfo);
    try {
      await author.page.goto(`/tools/${id}`);
      await expect(author.page.getByRole('heading', { level: 1, name })).toBeVisible();
      const authorBanner = banner(author.page);
      await expect(authorBanner).toContainText('Отказан – вижда се само от теб и администратора.');
      await expect(authorBanner).toContainText(`Причина: ${reason}`);
      await expect(authorBanner).toContainText(
        'Ако редактираш инструмента, той ще бъде изпратен за одобрение отново.',
      );
      await expect(authorBanner.getByRole('link', { name: 'Редактирай инструмента' })).toHaveAttribute(
        'href',
        `/tools/${id}/edit`,
      );
      // The author cannot review their own tool.
      await expect(authorBanner.getByRole('button')).toHaveCount(0);

      // The same rejection on the profile list: status tag.
      await author.page.goto('/profile');
      await expect(
        author.page.getByRole('link', { name: new RegExp(name) }).getByText('Отказан', { exact: true }),
      ).toBeVisible();
    } finally {
      await author.finish();
    }

    // The audit log: readable details from the whitelist, never raw JSON.
    await page.goto('/admin/audit?action=tool.');
    await expect(page.getByRole('heading', { level: 1, name: 'Одит лог' })).toBeVisible();
    const auditRow = page
      .getByRole('row')
      .filter({ hasText: name })
      .filter({ hasText: 'Отказан инструмент' });
    await expect(auditRow).toBeVisible();
    await expect(auditRow).toContainText('Иван Иванов');
    await expect(auditRow).toContainText(`Причина: ${reason}`);
    await expect(auditRow).toContainText('Статус: Чака одобрение → Отказан');
    await expect(auditRow).not.toContainText('{');
  });
});

test.describe('admin: approval queue, tool edited meanwhile', () => {
  test.use({
    storageState: authFile('owner'),
    // The refused approve is the point of this test.
    expectedConsoleErrors: allowErrors(/status of 409.*\/api\/admin\/tools\/\d+\/approve:\d/),
  });

  test('409: not approved unseen; the list reloads and the next try works', async ({ page }) => {
    const { id, name } = await createPendingTool('conflict');

    await page.goto('/admin');
    const row = queueRow(page, name);
    await expect(row).toBeVisible();

    // The owner's screen shows this version. `updated_at` has a precision of one second, so the
    // author's edit must land in a later second than the creation.
    await page.waitForTimeout(1100);
    const author = await ApiClient.as('frontend');
    try {
      await author.updateTool(id, name, CATEGORY, 'Описанието е променено, докато собственикът гледа.');
    } finally {
      await author.dispose();
    }

    await row.getByRole('button', { name: `Одобри ${name}` }).click();

    const notice = page.getByTestId('review-notice');
    await expect(notice).toContainText(`Инструментът „${name}“ е променен, докато го преглеждаше.`);
    // Nothing was approved: the tool is still in the queue (reloaded), with the new version.
    await expect(row).toBeVisible();
    // The list is reloading (busy) after the 409 and settled again: the next try sends the new version.
    await expect(page.locator('ul[aria-busy="false"]')).toBeVisible();

    const owner = await ApiClient.as('owner');
    try {
      await row.getByRole('button', { name: `Одобри ${name}` }).click();
      await expect(page.getByText('Инструментът е одобрен')).toBeVisible();
      await expect(row).toHaveCount(0);
      await expect(notice).toBeEmpty();
      expect(await owner.toolHttpStatus(id)).toBe(200);
    } finally {
      await owner.dispose();
    }
  });
});

test.describe('admin: all tools and the review on the tool page', () => {
  test.use({ storageState: authFile('owner') });

  test('the name links to the tool page, where the owner approves, takes down and approves again', async ({
    page,
  }) => {
    const { id, name } = await createPendingTool('detail');
    const reason = 'Не е подходящ за екипа.';

    // The list: filters in the URL, status tag, the name is the way to the tool.
    await page.goto(`/admin/tools?${new URLSearchParams({ status: 'pending', q: name })}`);
    await expect(page.getByRole('heading', { level: 1, name: 'Всички инструменти' })).toBeVisible();
    const tableRow = page.getByRole('row').filter({ hasText: name });
    await expect(tableRow).toBeVisible();
    await expect(tableRow).toContainText('Чака одобрение');
    await expect(tableRow).toContainText('Елена Петрова');
    await expect(tableRow).toContainText(CATEGORY);
    await expect(page.getByLabel('Статус')).toHaveValue('pending');

    await tableRow.getByRole('link', { name }).click();
    await expect(page).toHaveURL(new RegExp(`/tools/${id}$`));
    await expect(page.getByRole('heading', { level: 1, name })).toBeVisible();

    // The owner reading someone else's pending tool is not „ти“.
    const panel = banner(page);
    await expect(panel).toContainText('Чака одобрение – видим е само за автора и администратора.');
    await expect(panel).not.toContainText('от теб');

    // Approve here.
    await panel.getByRole('button', { name: `Одобри ${name}` }).click();
    await expect(page.getByText('Инструментът е одобрен')).toBeVisible();
    await expect(panel).toContainText('Одобрен – видим е за всички.');
    await expect(panel.getByRole('button', { name: `Одобри ${name}` })).toHaveCount(0);

    // Takedown (approved → rejected).
    await panel.getByRole('button', { name: `Откажи ${name}` }).click();
    const dialog = page.getByRole('dialog', { name: 'Отказ на инструмент' });
    await dialog.getByLabel('Причина за отказа').fill(reason);
    await dialog.getByRole('button', { name: 'Откажи инструмента' }).click();
    await expect(page.getByText('Инструментът е отказан')).toBeVisible();
    await expect(panel).toContainText('Отказан – видим е само за автора и администратора.');
    await expect(panel).toContainText(`Причина: ${reason}`);
    // The owner has no „edit sends it for review again“ hint: their own edits keep the status.
    await expect(panel).not.toContainText('Ако редактираш');

    // Rejected → approved again, and the list now shows the new status.
    await panel.getByRole('button', { name: `Одобри ${name}` }).click();
    await expect(panel).toContainText('Одобрен – видим е за всички.');

    await page.goto(`/admin/tools?${new URLSearchParams({ status: 'approved', q: name })}`);
    await expect(page.getByRole('row').filter({ hasText: name })).toContainText('Одобрен');
  });

  test('the pending banner tells the author „ти“ and the owner „автора“', async ({ page, browser }, testInfo) => {
    const { id, name } = await createPendingTool('copy');

    await page.goto(`/tools/${id}`);
    await expect(banner(page)).toContainText('видим е само за автора и администратора');

    const author = await openAs(browser, 'frontend', testInfo);
    try {
      await author.page.goto(`/tools/${id}`);
      await expect(author.page.getByRole('heading', { level: 1, name })).toBeVisible();
      await expect(banner(author.page)).toContainText(
        'Чака одобрение – вижда се само от теб и администратора.',
      );
      // The profile list shows the tag too.
      await author.page.goto('/profile');
      await expect(
        author.page.getByRole('link', { name: new RegExp(name) }).getByText('Чака одобрение'),
      ).toBeVisible();
    } finally {
      await author.finish();
    }
  });

  test('audit log filters live in the URL', async ({ page }) => {
    await page.goto('/admin/audit');
    await expect(page.getByRole('heading', { level: 1, name: 'Одит лог' })).toBeVisible();

    await page.getByLabel('Вид действие').selectOption({ label: 'Вход и 2FA' });
    await expect(page).toHaveURL(/\/admin\/audit\?action=auth\.$/);
    await expect(page.getByRole('row').filter({ hasText: 'Вход' }).first()).toBeVisible();
    await expect(page.getByRole('row').filter({ hasText: 'Добавен инструмент' })).toHaveCount(0);

    await page.getByRole('button', { name: 'Изчисти филтрите' }).click();
    await expect(page).toHaveURL(/\/admin\/audit$/);
  });

  test('settings: the options spell out what they do; saving needs a change', async ({ page }) => {
    await page.goto('/admin/settings');
    await expect(page.getByRole('heading', { level: 1, name: 'Настройки' })).toBeVisible();

    const group = page.getByRole('group', { name: 'Двуфакторна защита: кой е задължен' });
    await expect(group.getByRole('radio', { name: /Само собственикът/ })).toBeChecked();
    await expect(group.getByText(/пренасочен към настройката ѝ/)).toBeVisible();

    const save = page.getByRole('button', { name: 'Запази' });
    await expect(save).toBeDisabled();
    await group.getByRole('radio', { name: /Всички потребители/ }).check();
    await expect(save).toBeEnabled();
    // Not saved here: changing the policy locks accounts without 2FA out; the `policy` project owns that.
    await group.getByRole('radio', { name: /Само собственикът/ }).check();
    await expect(save).toBeDisabled();
  });
});

test.describe('admin: access', () => {
  test.describe('owner', () => {
    test.use({ storageState: authFile('owner') });

    test('sees „Администрация“ with the sub-navigation', async ({ page }) => {
      await page.goto('/dashboard');
      await mainNav(page).getByRole('link', { name: 'Администрация' }).click();
      await expect(page).toHaveURL(/\/admin$/);

      const sub = page.getByRole('navigation', { name: 'Администрация' });
      await expect(sub.getByRole('link', { name: /^Чакащи/ })).toHaveAttribute('aria-current', 'page');
      for (const [label, href] of [
        ['Инструменти', '/admin/tools'],
        ['Одит лог', '/admin/audit'],
        ['Настройки', '/admin/settings'],
      ] as const) {
        await expect(sub.getByRole('link', { name: label })).toHaveAttribute('href', href);
      }
    });
  });

  test.describe('qa', () => {
    test.use({
      storageState: authFile('qa'),
      // The 403 from the admin API is the point of the second test.
      expectedConsoleErrors: allowErrors(/status of 403.*\/api\/admin\/tools\?status=pending:\d/),
    });

    test('does not see „Администрация“ in the nav', async ({ page }) => {
      await page.goto('/dashboard');
      await expect(mainNav(page).getByRole('link', { name: 'Инструменти' })).toBeVisible();
      await expect(mainNav(page).getByRole('link', { name: 'Администрация' })).toHaveCount(0);
    });

    test('/admin shows the 403 view (the API decides)', async ({ page }) => {
      await page.goto('/admin');
      await expect(
        page.getByRole('heading', { level: 1, name: 'Нямаш достъп до тази страница.' }),
      ).toBeVisible();
      await expect(page.getByText('Администрацията е само за собственика.')).toBeVisible();
      await expect(page.getByRole('navigation', { name: 'Администрация' })).toHaveCount(0);
    });
  });
});

// ---------------------------------------------------------------------------------------------
// /users: the 2FA column and „Нулирай 2FA“. twofa@qa.local turns its 2FA on in its own browser
// (this test's page), the owner resets it from a second one.
// ---------------------------------------------------------------------------------------------
test.describe('admin: reset another user\'s 2FA (/users)', () => {
  test.use({
    storageState: GUEST,
    expectedConsoleErrors: allowErrors(GUEST_SESSION_PROBE, PASSWORD_REQUIRED),
  });

  async function resetTwoFaUser(): Promise<void> {
    const api = await ApiClient.as('owner');
    try {
      await api.resetTwoFactor(TWOFA_USER.email);
    } finally {
      await api.dispose();
    }
  }
  test.beforeAll(resetTwoFaUser);
  test.afterAll(resetTwoFaUser);

  test('the owner resets it through an alertdialog that focuses „Отказ“', async ({ page, browser }, testInfo) => {
    test.setTimeout(120_000);

    await test.step('the user turns 2FA on', async () => {
      await submitCredentials(page, TWOFA_USER.email);
      await expect(page).toHaveURL(/\/dashboard$/);
      await page.goto('/profile/security');
      await enableTwoFactorThroughUi(page);
      await expect(page.getByText('Включена', { exact: true })).toBeVisible();
    });

    const owner = await (async () => {
      const context = await browser.newContext({
        storageState: authFile('owner'),
        baseURL: testInfo.project.use.baseURL,
      });
      // A 423 on the reset (no recent password confirmation in this session) is handled by the app.
      const guard = guardContext(context, testInfo, [
        /status of 423.*\/api\/admin\/users\/\d+\/two-factor\/reset:\d/,
      ]);
      return { context, guard, page: await context.newPage() };
    })();

    try {
      const { page: ownerPage } = owner;
      await ownerPage.goto('/users');
      await expect(ownerPage.getByRole('heading', { level: 1, name: 'Потребители' })).toBeVisible();

      const row = ownerPage.getByRole('row').filter({ hasText: TWOFA_USER.email });
      await expect(row).toContainText('Включена');

      // Never for oneself.
      await expect(
        ownerPage.getByRole('row').filter({ hasText: 'ivan@admin.local' }).getByRole('button'),
      ).toHaveCount(0);

      await row.getByRole('button', { name: `Нулирай 2FA на ${TWOFA_USER.name}` }).click();
      const alert = ownerPage.getByRole('alertdialog');
      await expect(alert.getByRole('button', { name: 'Отказ' })).toBeFocused();
      await alert.getByRole('button', { name: 'Нулирай', exact: true }).click();

      await confirmPasswordIfAsked(ownerPage, ownerPage.getByText('Двуфакторната защита е нулирана'));
      await expect(row).toContainText('Изключена');
      await expect(row.getByRole('button')).toHaveCount(0);
    } finally {
      try {
        await owner.guard.finish();
      } finally {
        await owner.context.close();
      }
    }
  });
});
