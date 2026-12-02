import { expect, test, type Page } from '@playwright/test';
import { choose, createApplication, deleteDrafts, login, trackingNumber } from './helpers';

/**
 * Captures the documentation screenshots in docs/screenshots.
 * Run with: npm run screenshots
 */
const dir = 'docs/screenshots';

async function shot(page: Page, name: string, fullPage = true) {
  await page.evaluate(() => document.fonts.ready);
  await page.screenshot({ path: `${dir}/${name}.png`, fullPage });
}

test('documentation screenshots', async ({ page }) => {
  test.setTimeout(240_000);
  await page.goto('/');
  await shot(page, '01-home-anonymous');

  await login(page, 'demo_employee');
  await page.goto('/');
  await shot(page, '02-home-employee');

  deleteDrafts('demo_employee');
  await page.goto('/onboarding');
  await shot(page, '03-form-step-1-personal', false);
  await page.getByLabel('Legal first name').fill('Morgan');
  await page.getByLabel('Legal last name').fill('Example');
  await page.getByLabel('Date of birth').fill('1991-06-15');
  await choose(page, 'input[name="employment_category"][value="contractor"]');
  await expect(page.getByLabel('Contracting company')).toBeVisible();
  await shot(page, '04-form-conditional-contractor', false);
  await choose(page, 'input[name="employment_category"][value="employee"]');
  await choose(page, 'input[name="work_authorization"][value="yes"]');
  await page.getByRole('button', { name: 'Save and continue' }).click();
  // Step 2 with a phone number only the server-side rules reject.
  await page.getByLabel('Personal email address').fill('morgan.example@example.invalid');
  await page.getByLabel('Mobile phone').fill('555-01');
  await choose(page, 'input[name="preferred_contact_method"][value="email"]');
  await page.locator('[name="mailing_address[address]"]').fill('42 Example Avenue');
  await page.locator('[name="mailing_address[city]"]').fill('Springfield');
  await page.locator('[name="mailing_address[state_province]"]').selectOption('Illinois');
  await page.locator('[name="mailing_address[postal_code]"]').fill('6270');
  await page.getByLabel('Emergency contact full name').fill('Alex Example');
  await page.getByLabel('Relationship to you').fill('Sibling');
  await page.getByLabel('Emergency contact phone').fill('202-555-0142');
  await page.getByRole('button', { name: 'Save and continue' }).click();
  await expect(page.locator('.usa-alert--error')).toBeVisible();
  await shot(page, '05-form-validation-errors', false);
  deleteDrafts('demo_employee');

  const tracking = trackingNumber("a.stage = 'finance_review'");
  await page.goto('/hrflow/my-applications');
  await shot(page, '06-my-applications');

  await login(page, 'demo_hr');
  await page.goto('/hrflow/dashboard/hr');
  await shot(page, '07-dashboard-hr');
  await page.setViewportSize({ width: 1280, height: 420 });
  await page.getByRole('button', { name: 'Help' }).click();
  await shot(page, '26-navigation-dropdown', false);
  await page.setViewportSize({ width: 1280, height: 900 });
  await page.getByRole('button', { name: 'Help' }).click();
  await page.goto(`/hrflow/applications/${tracking}`);
  await shot(page, '08-application-detail-hr');
  const fresh = createApplication('demo_employee', 'Information Technology', true);
  await page.goto(`/hrflow/applications/${fresh}/decision`);
  await shot(page, '09-decision-form');
  await page.goto('/hrflow/reports');
  await shot(page, '10-reports');
  await page.goto('/hrflow/api-docs');
  await shot(page, '11-api-docs');

  await login(page, 'demo_manager');
  await page.goto('/hrflow/dashboard/manager');
  await shot(page, '12-dashboard-manager');
  await login(page, 'demo_finance');
  await page.goto('/hrflow/dashboard/finance');
  await shot(page, '13-dashboard-finance');
  await page.goto(`/hrflow/applications/${tracking}`);
  await shot(page, '14-application-detail-finance-redacted');
  await login(page, 'demo_it');
  await page.goto('/hrflow/dashboard/it');
  await shot(page, '15-dashboard-it');
  await login(page, 'demo_auditor');
  await page.goto('/hrflow/audit');
  await shot(page, '16-audit-log');

  await page.goto('/hrflow/catalog');
  await shot(page, '17-catalog');
  await page.setViewportSize({ width: 390, height: 844 });
  await login(page, 'demo_employee');
  await page.goto('/onboarding');
  await shot(page, '18-mobile-form', false);
  await page.getByRole('button', { name: 'Menu' }).click();
  await page.getByRole('button', { name: 'Applications' }).click();
  await shot(page, '27-navigation-mobile', false);
});

test('admin UI, sign-in and Mailpit screenshots', async ({ page }) => {
  await page.context().clearCookies();
  await page.goto('/user/login');
  await shot(page, '19-sign-in', false);

  // Site administrator (one-time link; no password needed).
  await login(page, 'admin');
  await page.goto('/admin');
  await shot(page, '20-admin-dashboard', false);
  await page.goto('/admin/structure/webform/manage/employee_onboarding');
  await shot(page, '21-admin-webform-builder', false);
  await page.goto('/admin/config/hrflow/settings');
  await shot(page, '22-admin-hrflow-settings', false);
  await page.goto('/admin/people');
  await shot(page, '23-admin-people-roles', false);
  await login(page, 'demo_admin');
  await page.goto('/hrflow/developer-guide');
  await shot(page, '28-developer-guide', false);

  // Mailpit (DDEV) inbox with workflow notifications.
  createApplication('demo_employee', 'Information Technology', false);
  const mailpit = process.env.HRFLOW_MAILPIT_URL ?? 'https://hrflow.ddev.site:8026';
  // Show only reviewer mail so locally edited addresses never end up in docs.
  await page.goto(`${mailpit}/search?q=${encodeURIComponent('to:demo.hr@example.invalid')}`);
  await expect(page.getByText('[HRFlow]').first()).toBeVisible();
  await shot(page, '24-mailpit-inbox', false);
  await page.getByText('[HRFlow]').first().click();
  await expect(page.getByText('This message contains no personal data').first()).toBeVisible();
  await shot(page, '25-mailpit-notification', false);
});
