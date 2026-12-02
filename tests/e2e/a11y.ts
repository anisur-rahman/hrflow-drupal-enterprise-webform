import AxeBuilder from '@axe-core/playwright';
import { expect, type Page } from '@playwright/test';

/** WCAG 2.0/2.1/2.2 A and AA rules (Section 508 maps to WCAG 2.0 AA). */
export const WCAG_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

/**
 * Fails the test on any axe-core violation, with a readable summary.
 */
export async function expectNoA11yViolations(page: Page, context: string): Promise<void> {
  // Drupal AJAX inserts content with a jQuery fade; measuring contrast
  // mid-animation gives false failures, so wait for animations to finish.
  // (Polled from Node: the site's strict CSP forbids in-page eval polling.)
  await expect.poll(() => page.evaluate(() => {
    const $ = (window as any).jQuery;
    return document.getAnimations().length === 0 && (!$ || $(':animated').length === 0);
  })).toBe(true);
  const results = await new AxeBuilder({ page }).withTags(WCAG_TAGS).analyze();
  const summary = results.violations.map((v) => `${v.id} (${v.impact}): ${v.help}\n    ${v.nodes.slice(0, 3).map((n) => n.target.join(' ')).join('\n    ')}`);
  expect(summary, `axe violations on ${context}`).toEqual([]);
}
