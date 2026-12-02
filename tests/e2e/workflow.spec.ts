import { expect, test, type Page } from '@playwright/test';
import { choose, createApplication, drush, login } from './helpers';

/**
 * Finds the application on a dashboard. Queues are paged oldest-first, so a
 * long-lived local database may push it past page 1; use the tracking filter
 * of the "all applications" table instead.
 */
async function expectOnDashboard(page: Page, dashboard: string, tracking: string) {
  await page.goto(`/hrflow/dashboard/${dashboard}?tracking=${tracking}`);
  await expect(page.getByRole('region', { name: /All applications/ }).getByRole('link', { name: tracking })).toBeVisible();
}

async function decide(page: Page, tracking: string, decision: 'approve' | 'reject', comment = '') {
  await page.goto(`/hrflow/applications/${tracking}/decision`);
  await choose(page, `input[name="decision"][value="${decision}"]`);
  if (comment) {
    await page.getByLabel('Comment').fill(comment);
  }
  await page.getByRole('button', { name: 'Record decision' }).click();
}

test.describe('Multilevel approval workflow', () => {
  test('HR -> manager -> finance -> IT completes a finance-path application', async ({ page }) => {
    const tracking = createApplication('demo_employee', 'Information Technology', true);

    // The applicant cannot approve their own application.
    await login(page, 'demo_employee');
    const denied = await page.goto(`/hrflow/applications/${tracking}/decision`);
    expect(denied!.status()).toBe(403);

    // HR: appears in the HR queue; rejection needs a reason; then approve.
    await login(page, 'demo_hr');
    await expectOnDashboard(page, 'hr', tracking);
    await decide(page, tracking, 'reject', 'too short');
    await expect(page.locator('.usa-error-message')).toContainText('at least 10 characters');
    await decide(page, tracking, 'approve');
    await expect(page.locator('.hrflow-alert')).toContainText('now in Manager review');

    // A manager of another department can neither see nor decide.
    await login(page, 'demo_manager_finance');
    expect((await page.goto(`/hrflow/applications/${tracking}`))!.status()).toBe(403);
    expect((await page.goto(`/hrflow/applications/${tracking}/decision`))!.status()).toBe(403);

    // The IT department manager approves; equipment over $2,000 routes to Finance.
    await login(page, 'demo_manager');
    await expectOnDashboard(page, 'manager', tracking);
    await decide(page, tracking, 'approve');
    await expect(page.locator('.hrflow-alert')).toContainText('now in Finance review');

    await login(page, 'demo_finance');
    await expectOnDashboard(page, 'finance', tracking);
    await decide(page, tracking, 'approve');
    await expect(page.locator('.hrflow-alert')).toContainText('now in IT provisioning');

    await login(page, 'demo_it');
    await expectOnDashboard(page, 'it', tracking);
    await decide(page, tracking, 'approve', 'Laptop imaged and accounts created.');
    await expect(page.locator('.hrflow-alert')).toContainText('now in Completed');

    // The applicant sees the full history and can download a PDF.
    await login(page, 'demo_employee');
    await page.goto(`/hrflow/applications/${tracking}`);
    await expect(page.locator('.hrflow-application .hrflow-tag')).toHaveText('Completed');
    await expect(page.locator('.hrflow-application tbody tr')).toHaveCount(4);
    const pdf = await page.request.get(`/hrflow/applications/${tracking}/pdf`);
    expect(pdf.headers()['content-type']).toBe('application/pdf');
    expect((await pdf.body()).subarray(0, 5).toString()).toBe('%PDF-');

    // Every decision is in the tamper-evident audit log.
    const decisions = drush(`sql:query "SELECT COUNT(*) FROM hrflow_audit_log WHERE action = 'application.decision' AND tracking_number = '${tracking}'"`);
    expect(decisions).toBe('4');
    expect(drush('hrflow:audit-verify 2>&1')).toContain('Audit chain intact');
  });

  test('a rejected application shows the reason to the applicant', async ({ page }) => {
    const tracking = createApplication('demo_employee', 'Operations', false);
    await login(page, 'demo_hr');
    await decide(page, tracking, 'reject', 'Start date conflicts with the approved requisition.');
    await expect(page.locator('.hrflow-alert')).toContainText('now in Rejected');
    await login(page, 'demo_employee');
    await page.goto(`/hrflow/applications/${tracking}`);
    await expect(page.locator('.hrflow-application')).toContainText('Start date conflicts with the approved requisition.');
    await expect(page.locator('.hrflow-application .hrflow-tag')).toHaveText('Rejected');
    // Closed applications cannot be decided again.
    await login(page, 'demo_hr');
    expect((await page.goto(`/hrflow/applications/${tracking}/decision`))!.status()).toBe(403);
  });
});
