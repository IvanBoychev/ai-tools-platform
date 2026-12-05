import path from 'node:path';

export type RoleValue = 'owner' | 'backend' | 'frontend' | 'pm' | 'qa' | 'designer';

export type TestUser = {
  role: RoleValue;
  email: string;
  name: string;
  /** Role label as the API returns it (App\Enums\Role::label()). */
  label: string;
};

// The seeded local accounts (UserSeeder). Local development only.
export const USERS: TestUser[] = [
  { role: 'owner', email: 'ivan@admin.local', name: 'Иван Иванов', label: 'Owner' },
  { role: 'frontend', email: 'elena@frontend.local', name: 'Елена Петрова', label: 'Frontend' },
  { role: 'backend', email: 'petar@backend.local', name: 'Петър Георгиев', label: 'Backend' },
  { role: 'pm', email: 'maria@pm.local', name: 'Мария Димитрова', label: 'PM' },
  { role: 'qa', email: 'georgi@qa.local', name: 'Георги Николов', label: 'QA' },
  { role: 'designer', email: 'nikoleta@designer.local', name: 'Николета Стоянова', label: 'Designer' },
];

/**
 * The account for the 2FA flow tests (enable, recovery-code login, disable, policy `all`).
 * Not in USERS: it has no saved session and no 2FA at seed time, and the tests change both.
 */
export const TWOFA_USER: TestUser = {
  role: 'qa',
  email: 'twofa@qa.local',
  name: 'Тодор Тестов',
  label: 'QA',
};

/** The seeded owner: the only account with a confirmed 2FA at seed time. */
export const OWNER: TestUser = USERS[0];

// Same password for all seeded users; override only if the seeder ever changes.
export const PASSWORD = process.env.E2E_PASSWORD ?? 'password';

/**
 * Opens /login and waits until the guest session probe (GET /api/user → 401)
 * has finished. Since Day 4 the app also keeps „Вход“ disabled until that probe
 * is done, so the CSRF token is always fetched after it (no 419 + retry); the
 * wait stays so a test never starts typing into a page that is still settling.
 */
export async function gotoLogin(page: import('@playwright/test').Page): Promise<void> {
  await page.goto('/login');
  await page.waitForLoadState('networkidle');
}

/**
 * Opens /login and submits email + password (first step). For an account without 2FA the next
 * thing is the dashboard (or the 2FA setup); for one with 2FA it is the challenge.
 */
export async function submitCredentials(
  page: import('@playwright/test').Page,
  email: string,
): Promise<void> {
  await gotoLogin(page);
  await page.getByLabel('Имейл').fill(email);
  await page.getByLabel('Парола').fill(PASSWORD);
  await page.getByRole('button', { name: 'Вход' }).click();
}

/** A second owner session for the logout test (logging out ends the session on the server). */
export const OWNER_LOGOUT_FILE = path.join(__dirname, '..', '.auth', 'owner-logout.json');

/** Where the logged-in browser state (cookies) of a role is stored. */
export function authFile(role: RoleValue): string {
  return path.join(__dirname, '..', '.auth', `${role}.json`);
}
