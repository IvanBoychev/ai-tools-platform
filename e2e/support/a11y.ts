import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, type TestInfo } from '@playwright/test';

const BLOCKING = ['serious', 'critical'];

/**
 * Heading order (h1 → h2 → h3, no skipped level). axe tags `heading-order` as a best practice and
 * rates it "moderate", so `checkA11y` neither runs nor blocks on it; this one runs just that rule and
 * fails on ANY violation (Carbon audit S7: /tools had h1 → h3).
 */
export async function checkHeadingOrder(page: Page): Promise<void> {
  const results = await new AxeBuilder({ page }).withRules(['heading-order']).analyze();
  const report = results.violations.flatMap((v) =>
    v.nodes.map((n) => `${v.id}: ${n.target.join(' ')}\n      ${n.failureSummary?.split('\n').join(' ')}`),
  );
  expect(report, 'axe: heading-order').toEqual([]);
}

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
