import {
  expect,
  test as base,
  type BrowserContext,
  type TestInfo,
} from '@playwright/test';

/**
 * Console-error guard: every test fails if any page of its browser context logs
 * a `console.error` or throws an uncaught error / unhandled rejection.
 *
 * Global ignore list. Add a pattern ONLY for dev-only noise that is not an app
 * bug, and say why next to it (and in e2e/README.md). It starts empty on purpose.
 */
const IGNORED: { pattern: RegExp; why: string }[] = [];

/**
 * A guest (no session) opening any page: the app asks GET /api/user whether it
 * is logged in (the session cookie is HttpOnly, so the browser cannot know) and
 * gets 401 by design. Chromium logs that as a console error. Anchored on the
 * exact URL, so a 401 from any other endpoint still fails.
 */
export const GUEST_SESSION_PROBE = /status of 401.*\/api\/user:\d/;

export type CollectedError = { kind: 'console' | 'pageerror'; text: string; where: string };

/** Starts collecting errors from every page of the context. Call `finish()` to assert. */
export function guardContext(
  context: BrowserContext,
  testInfo: TestInfo,
  expected: RegExp[] = [],
) {
  const errors: CollectedError[] = [];

  context.on('console', (message) => {
    if (message.type() !== 'error') {
      return;
    }
    const { url, lineNumber } = message.location();
    errors.push({
      kind: 'console',
      text: message.text(),
      // The failing resource for "Failed to load resource" messages, else the script.
      where: `${url}:${lineNumber} (page ${message.page()?.url() ?? '?'})`,
    });
  });

  // Uncaught exceptions and unhandled promise rejections in any page.
  context.on('weberror', (webError) => {
    errors.push({
      kind: 'pageerror',
      text: webError.error().stack ?? webError.error().message,
      where: webError.page()?.url() ?? '?',
    });
  });

  return {
    async finish(): Promise<void> {
      const unexpected = errors.filter((error) => {
        // Match against text AND location, so a pattern can name the URL.
        const haystack = `${error.text} ${error.where}`;
        return (
          !IGNORED.some(({ pattern }) => pattern.test(haystack)) &&
          !expected.some((pattern) => pattern.test(haystack))
        );
      });
      if (errors.length > 0) {
        await testInfo.attach('console-errors.json', {
          body: JSON.stringify(errors, null, 2),
          contentType: 'application/json',
        });
      }
      expect(
        unexpected.map((error) => `[${error.kind}] ${error.text}\n    at ${error.where}`),
        'console errors / page errors',
      ).toEqual([]);
    },
  };
}

type Options = {
  /**
   * Errors this test provokes on purpose (e.g. a 403 it expects). Chromium logs
   * every failed request as "Failed to load resource: ... status of N", so
   * anchor patterns on the status AND the URL.
   */
  expectedConsoleErrors: { patterns: RegExp[] };
};

/**
 * Usage: test.use({ expectedConsoleErrors: allowErrors(/status of 404.*\/api\/x:\d/) }).
 * An object, because Playwright reads a bare 2-element array in `use` as a
 * [value, options] tuple.
 */
export const allowErrors = (...patterns: RegExp[]) => ({ patterns });

export const test = base.extend<Options & { consoleGuard: void }>({
  expectedConsoleErrors: [{ patterns: [] }, { option: true }],

  consoleGuard: [
    async ({ context, expectedConsoleErrors }, use, testInfo) => {
      const guard = guardContext(context, testInfo, expectedConsoleErrors.patterns);
      await use();
      await guard.finish();
    },
    { auto: true },
  ],
});

export { expect };
