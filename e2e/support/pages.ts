import type { Page } from '@playwright/test';

import { ApiClient } from './api';
import type { RoleValue } from './users';

/** The pages scanned by axe and photographed by the screenshots project. */
export type PageSpec = {
  key: string;
  /** Needs the id of the prepared tool. */
  path: (toolId: number) => string;
  /** h1 shown once the real content (not the loading view) is there. */
  heading: (toolName: string) => string;
  /** Logged in as the owner, except the login page (guest). */
  guest?: boolean;
};

export const PAGES: PageSpec[] = [
  { key: 'login', path: () => '/login', heading: () => 'Вход', guest: true },
  { key: 'dashboard', path: () => '/dashboard', heading: () => 'Здравей, Иван Иванов!' },
  { key: 'tools', path: () => '/tools', heading: () => 'Инструменти' },
  { key: 'tool-detail', path: (id) => `/tools/${id}`, heading: (name) => name },
  { key: 'tool-new', path: () => '/tools/new', heading: () => 'Нов инструмент' },
  { key: 'profile', path: () => '/profile', heading: () => 'Профил' },
  { key: 'security', path: () => '/profile/security', heading: () => 'Сигурност' },
  { key: 'users', path: () => '/users', heading: () => 'Потребители' },
  { key: 'admin-pending', path: () => '/admin', heading: () => 'Чакащи инструменти' },
  { key: 'admin-tools', path: () => '/admin/tools', heading: () => 'Всички инструменти' },
  { key: 'admin-audit', path: () => '/admin/audit', heading: () => 'Одит лог' },
  { key: 'admin-settings', path: () => '/admin/settings', heading: () => 'Настройки' },
];

/** Creates a tool for the detail page (as the owner). Returns id + name. */
export async function createPageTool(kind: string): Promise<{ id: number; name: string }> {
  const name = `E2E smoke ${kind} ${Date.now()}`;
  const api = await ApiClient.as('owner');
  const id = await api.createTool(name, 'Асистенти за код');
  await api.dispose();
  return { id, name };
}

export async function deletePageTool(id: number): Promise<void> {
  const api = await ApiClient.as('owner');
  await api.deleteTool(id);
  await api.dispose();
}

/**
 * Creates an APPROVED tool written by `author` (a non-owner creates it pending, the owner approves
 * it through the API). Ratings and comments tests use their own tool like this, so a re-seed or
 * another test cannot change the numbers they assert. Delete it with `deletePageTool` (the owner
 * may delete any tool; its ratings and comments go with it).
 */
export async function createApprovedTool(
  kind: string,
  author: RoleValue = 'frontend',
): Promise<{ id: number; name: string }> {
  const name = `E2E smoke ${kind} ${Date.now()}`;
  const authorApi = await ApiClient.as(author);
  const id = await authorApi.createTool(name, 'Асистенти за код');
  await authorApi.dispose();

  const owner = await ApiClient.as('owner');
  if (author !== 'owner') {
    await owner.approveTool(id);
  }
  await owner.dispose();
  return { id, name };
}

/** Opens a page and waits until its heading is visible. */
export async function openPage(
  page: Page,
  spec: PageSpec,
  tool: { id: number; name: string },
): Promise<void> {
  await page.goto(spec.path(tool.id));
  await page
    .getByRole('heading', { level: 1, name: spec.heading(tool.name) })
    .waitFor({ state: 'visible' });
  // Let hydration and the data requests finish. Without this, page.screenshot()
  // (which sets an inline caret-color on the focused field) can run mid-hydration
  // and cause a React hydration-mismatch console error on the autofocused login input.
  await page.waitForLoadState('networkidle');
}
