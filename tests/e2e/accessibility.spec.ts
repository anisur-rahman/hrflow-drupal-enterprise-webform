import { expect, test } from '@playwright/test';
import { expectNoA11yViolations } from './a11y';
import { login, trackingNumber } from './helpers';

const anonymousPages = ['/', '/user/login', '/hrflow/catalog', '/help', '/benefits-guide', '/accessibility', '/privacy'];
const rolePages: Record<string, string[]> = {
  demo_employee: ['/onboarding', '/hrflow/my-applications', '/hrflow/track', '/hrflow/departments'],
  demo_hr: ['/hrflow/dashboard/hr', '/hrflow/reports', '/hrflow/api-docs'],
  demo_manager: ['/hrflow/dashboard/manager'],
  demo_finance: ['/hrflow/dashboard/finance'],
  demo_it: ['/hrflow/dashboard/it'],
  demo_auditor: ['/hrflow/audit'],
};

test.describe('WCAG 2.2 AA (axe-core)', () => {
  for (const path of anonymousPages) {
    test(`anonymous ${path}`, async ({ page }) => {
      await page.goto(path);
      await expectNoA11yViolations(page, path);
    });
  }

  for (const [user, paths] of Object.entries(rolePages)) {
    test(`${user} pages`, async ({ page }) => {
      await login(page, user);
      for (const path of paths) {
        await page.goto(path);
        await expectNoA11yViolations(page, `${user} ${path}`);
      }
    });
  }

  test('application detail and decision form', async ({ page }) => {
    const tracking = trackingNumber("a.stage = 'hr_review'");
    await login(page, 'demo_hr');
    await page.goto(`/hrflow/applications/${tracking}`);
    await expectNoA11yViolations(page, 'application detail');
    await page.goto(`/hrflow/applications/${tracking}/decision`);
    await expectNoA11yViolations(page, 'decision form');
  });

  test('skip link is the first focusable element and moves focus to main', async ({ page }) => {
    await page.goto('/');
    await page.keyboard.press('Tab');
    const skip = page.getByRole('link', { name: 'Skip to main content' });
    await expect(skip).toBeFocused();
    await expect(skip).toBeVisible();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL(/#main-content$/);
  });

  test('reflows at 320 CSS pixels without horizontal scrolling (WCAG 1.4.10)', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await login(page, 'demo_employee');
    for (const path of ['/', '/onboarding', '/hrflow/my-applications']) {
      await page.goto(path);
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      expect(overflow, `horizontal overflow on ${path}`).toBeLessThanOrEqual(0);
      await expectNoA11yViolations(page, `${path} at 320px`);
    }
  });
});
