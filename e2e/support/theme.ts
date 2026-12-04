import { expect, type Page } from '@playwright/test';

export type Scheme = 'light' | 'dark';

/**
 * Emulates the OS colour scheme. The app theme stays "System" (no stored
 * choice), so next-themes follows `prefers-color-scheme`. Call BEFORE goto().
 */
export async function emulateScheme(page: Page, scheme: Scheme): Promise<void> {
  await page.emulateMedia({ colorScheme: scheme });
}

/** Guards against scanning the wrong theme: <html data-theme> must match. */
export async function expectTheme(page: Page, scheme: Scheme): Promise<void> {
  await expect(page.locator('html')).toHaveAttribute('data-theme', scheme);
}
