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

// Same password for all seeded users; override only if the seeder ever changes.
export const PASSWORD = process.env.E2E_PASSWORD ?? 'password';

/** Where the logged-in browser state (cookies) of a role is stored. */
export function authFile(role: RoleValue): string {
  return path.join(__dirname, '..', '.auth', `${role}.json`);
}
