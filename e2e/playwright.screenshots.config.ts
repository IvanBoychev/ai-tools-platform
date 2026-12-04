import { defineConfig, devices } from '@playwright/test';

import base from './playwright.config';

// Separate config so screenshots never run in `npm test`:
//   npm run screenshots   → e2e/screenshots/{page}-{width}-{theme}.png (gitignored)
export default defineConfig({
  ...base,
  reporter: [['list']],
  use: { ...base.use, screenshot: 'off', trace: 'off' },
  projects: [
    { name: 'setup', testMatch: /auth\.setup\.ts/ },
    {
      name: 'screenshots',
      use: { ...devices['Desktop Chrome'] },
      dependencies: ['setup'],
      testMatch: /screenshots\.capture\.ts/,
    },
  ],
});
