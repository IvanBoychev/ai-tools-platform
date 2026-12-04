import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, type TestInfo } from '@playwright/test';

const BLOCKING = ['serious', 'critical'];

/** Runs axe on the current page; fails on serious and critical violations. */
export async function checkA11y(page: Page, testInfo: TestInfo): Promise<void> {
  const results = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
    .analyze();

  await testInfo.attach('axe-results.json', {
    body: JSON.stringify(results.violations, null, 2),
    contentType: 'application/json',
  });

  const blocking = results.violations.filter((v) => BLOCKING.includes(v.impact ?? ''));
  const report = blocking.map(
    (v) =>
      `[${v.impact}] ${v.id}: ${v.help}\n    ${v.helpUrl}\n` +
      v.nodes
        .slice(0, 5)
        .map((n) => `    - ${n.target.join(' ')}\n      ${n.failureSummary?.split('\n').join(' ')}`)
        .join('\n'),
  );
  expect(report, 'axe: serious/critical violations').toEqual([]);
}
