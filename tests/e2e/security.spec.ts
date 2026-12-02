import { expect, test } from '@playwright/test';
import { createApplication, drush, login } from './helpers';

test.describe('Security controls', () => {
  test('sends defense-in-depth headers', async ({ page }) => {
    const res = await page.goto('/');
    const h = res!.headers();
    expect(h['content-security-policy']).toContain("default-src 'self'");
    expect(h['content-security-policy']).toContain("frame-ancestors 'self'");
    expect(h['x-content-type-options']).toBe('nosniff');
    expect(h['referrer-policy']).toBe('strict-origin-when-cross-origin');
    expect(h['permissions-policy']).toContain('camera=()');
    expect(h['x-frame-options']).toBe('SAMEORIGIN');
  });

  test('protects pages and data by role', async ({ page }) => {
    // Anonymous users are sent to sign in; self-registration is disabled.
    await page.goto('/onboarding');
    await expect(page).toHaveURL(/\/user\/login/);
    expect((await page.goto('/user/register'))!.status()).toBe(403);

    const tracking = createApplication('demo_employee', 'Information Technology', false);
    await login(page, 'demo_hr');
    const detail = await page.goto(`/hrflow/applications/${tracking}`);
    expect(detail!.headers()['cache-control']).toContain('no-store');
    expect((await page.goto('/hrflow/audit'))!.status()).toBe(403);
    expect((await page.goto('/admin/config/hrflow/settings'))!.status()).toBe(403);

    // Another employee cannot see someone else's application.
    await login(page, 'employee05');
    expect((await page.goto(`/hrflow/applications/${tracking}`))!.status()).toBe(403);
  });

  test('releases private documents only through the audited, field-checked route', async ({ page }) => {
    const tracking = createApplication('demo_employee', 'Information Technology', false);
    const sid = drush(`sql:query "SELECT sid FROM hrflow_application WHERE tracking_number = '${tracking}'"`);
    const fid = drush(`sql:query "SELECT value FROM webform_submission_data WHERE sid = ${sid} AND name = 'resume'"`);
    const uri = drush(`sql:query "SELECT uri FROM file_managed WHERE fid = ${fid}"`);
    const direct = '/system/files/' + uri.replace('private://', '');
    const route = `/hrflow/applications/${tracking}/documents/${fid}`;

    // Files are not in the public file system.
    expect((await page.request.get('/sites/default/files/' + uri.replace('private://', ''), { failOnStatusCode: false })).status()).toBe(404);

    await login(page, 'demo_hr');
    expect((await page.request.get(direct, { failOnStatusCode: false })).status()).toBe(403);
    const ok = await page.request.get(route);
    expect(ok.status()).toBe(200);
    expect(ok.headers()['content-disposition']).toContain('attachment');

    // IT can open the application but the résumé is a restricted field.
    await login(page, 'demo_it');
    expect((await page.request.get(route, { failOnStatusCode: false })).status()).toBe(403);
    const audit = drush(`sql:query "SELECT GROUP_CONCAT(action) FROM hrflow_audit_log WHERE target_type = 'file' AND target_id = '${fid}'"`);
    expect(audit).toContain('document.downloaded');
    expect(audit).toContain('document.access_denied');
  });

  test('CSV export is filtered by row and field access', async ({ page }) => {
    await login(page, 'demo_hr');
    const hrCsv = await (await page.request.get('/hrflow/reports/applications.csv')).text();
    await login(page, 'demo_manager');
    const managerCsv = await (await page.request.get('/hrflow/reports/applications.csv')).text();
    const rows = (csv: string) => csv.trim().split('\n').length - 1;
    expect(rows(hrCsv)).toBeGreaterThan(rows(managerCsv));
    expect(hrCsv).not.toContain('[restricted]');
    expect(managerCsv).toContain('[restricted]');
    // Managers only get their own department.
    for (const line of managerCsv.trim().split('\n').slice(1)) {
      expect(line).toContain('Information Technology');
    }
  });
});
