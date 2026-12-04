import { defineConfig, devices } from '@playwright/test';

// The stack must already be running (`docker compose up -d`): there is
// deliberately no `webServer` block. global-setup.ts fails fast if it is down.
export default defineConfig({
  testDir: './tests',
  globalSetup: './global-setup.ts',

  // One worker, no parallelism: all tests share the same dev database.
  fullyParallel: false,
  workers: 1,
  retries: 0,
  forbidOnly: !!process.env.CI,

  // The Next.js dev server compiles each page on first visit (webpack on a
  // Windows mount), so the timeouts are generous.
  timeout: 60_000,
  expect: { timeout: 15_000 },

  reporter: [['list'], ['html', { open: 'never' }]],

  use: {
    baseURL: 'http://localhost:8200',
    navigationTimeout: 30_000,
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
  },

  projects: [
    // Logs in once per role through the UI and saves e2e/.auth/<role>.json.
    { name: 'setup', testMatch: /auth\.setup\.ts/ },
    {
      name: 'chromium',
      use: { ...devices['Desktop Chrome'] },
      dependencies: ['setup'],
      testIgnore: /auth\.setup\.ts/,
    },
  ],
});
