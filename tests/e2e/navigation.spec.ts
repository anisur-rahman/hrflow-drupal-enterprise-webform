import { expect, test, type Page } from '@playwright/test';
import { expectNoA11yViolations } from './a11y';
import { login } from './helpers';

/** Top-level menu entries with their dropdown items, as the user sees them. */
async function menu(page: Page): Promise<Record<string, string[]>> {
  return page.locator('.usa-nav__primary > li').evaluateAll((lis) => Object.fromEntries(lis.map((li) => [
    li.querySelector('button, a')!.textContent!.trim(),
    [...li.querySelectorAll('.usa-nav__submenu a')].map((a) => a.textContent!.trim()),
  ])));
}

test.describe('Main navigation', () => {
  test('shows only links each role can open', async ({ page }) => {
    await page.goto('/');
    let nav = await menu(page);
    expect(Object.keys(nav)).toEqual(['Home', 'Help']);

    await login(page, 'demo_employee');
    await page.goto('/');
    nav = await menu(page);
    expect(nav['Applications']).toEqual(['Onboarding form', 'My applications', 'Track an application']);
    expect(nav).not.toHaveProperty('Dashboards');
    expect(nav).not.toHaveProperty('Reports');

    await login(page, 'demo_finance');
    await page.goto('/');
    nav = await menu(page);
    expect(nav['Dashboards']).toEqual(['Finance dashboard']);
    expect(nav['Reports']).not.toContain('Audit log');

    await login(page, 'demo_admin');
    await page.goto('/');
    nav = await menu(page);
    expect(nav['Dashboards']).toEqual(['HR dashboard', 'Manager dashboard', 'Finance dashboard', 'IT dashboard']);
    expect(nav['Reports']).toContain('Audit log');
    expect(nav['Help']).toContain('Developer guide');
  });

  test('developer guide is an accessible page for HRFlow administrators only', async ({ page }) => {
    await login(page, 'demo_hr');
    await page.goto('/');
    expect((await menu(page))['Help']).not.toContain('Developer guide');
    expect((await page.goto('/hrflow/developer-guide'))!.status()).toBe(403);

    await login(page, 'demo_admin');
    await page.goto('/hrflow/developer-guide');
    await expect(page.getByRole('heading', { level: 1, name: 'Developer guide' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Part 1 — Run the project' })).toBeVisible();
    // In-page table-of-contents links resolve to heading anchors.
    await page.locator('.hrflow-guide a[href="#part-5--troubleshooting-and-lessons-learned"]').first().click();
    await expect(page).toHaveURL(/#part-5--troubleshooting-and-lessons-learned$/);
    await expectNoA11yViolations(page, 'developer guide');

    await page.setViewportSize({ width: 320, height: 640 });
    await page.goto('/hrflow/developer-guide');
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
    await expectNoA11yViolations(page, 'developer guide at 320px');
  });

  test('dropdowns work with the keyboard and stay accessible when open', async ({ page }) => {
    await login(page, 'demo_hr');
    await page.goto('/hrflow/dashboard/hr');
    const dashboards = page.getByRole('button', { name: 'Dashboards' });
    // The parent of the current page is marked current.
    await expect(dashboards).toHaveClass(/usa-current/);
    await dashboards.focus();
    await page.keyboard.press('Enter');
    await expect(dashboards).toHaveAttribute('aria-expanded', 'true');
    await expect(page.getByRole('link', { name: 'HR dashboard' })).toBeVisible();
    await expectNoA11yViolations(page, 'open dropdown');
    await page.keyboard.press('Escape');
    await expect(dashboards).toHaveAttribute('aria-expanded', 'false');
    await expect(page.getByRole('link', { name: 'HR dashboard' })).toBeHidden();
  });

  test('mobile menu opens and expands sections', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    await page.getByRole('button', { name: 'Menu' }).click();
    await page.getByRole('button', { name: 'Help' }).click();
    await expect(page.getByRole('link', { name: 'Benefits guide' })).toBeVisible();
    await expectNoA11yViolations(page, 'mobile menu open');
  });
});
