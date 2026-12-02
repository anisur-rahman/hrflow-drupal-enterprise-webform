import { expect, test } from '@playwright/test';
import { createApplication, login } from './helpers';

test.describe('REST API', () => {
  test('applies record- and field-level access and records decisions', async ({ page }) => {
    const tracking = createApplication('demo_employee', 'Information Technology', false);
    const url = `/api/hrflow/v1/applications/${tracking}?_format=json`;

    // Anonymous: authentication required.
    expect((await page.request.get(url, { failOnStatusCode: false })).status()).toBe(401);

    // HR sees everything, including restricted PII.
    await login(page, 'demo_hr');
    const hr = await (await page.request.get(url)).json();
    expect(hr.tracking_number).toBe(tracking);
    expect(hr.stage).toBe('hr_review');
    expect(hr.data).toHaveProperty('date_of_birth');
    expect(hr.data).toHaveProperty('annual_salary');
    expect(hr.can_decide).toBe(true);
    const list = await (await page.request.get('/api/hrflow/v1/applications?_format=json&stage=hr_review&per_page=100')).json();
    expect(list.items.map((i) => i.tracking_number)).toContain(tracking);
    expect((await page.request.get('/api/hrflow/v1/applications?_format=json&per_page=500', { failOnStatusCode: false })).status()).toBe(400);

    // Cookie-authenticated writes require a CSRF token.
    const decisionUrl = `/api/hrflow/v1/applications/${tracking}/decisions?_format=json`;
    const noToken = await page.request.post(decisionUrl, { data: { decision: 'approve' }, failOnStatusCode: false });
    expect(noToken.status()).toBe(403);
    const token = await (await page.request.get('/session/token')).text();
    const approved = await page.request.post(decisionUrl, { data: { decision: 'approve' }, headers: { 'X-CSRF-Token': token } });
    expect(approved.status()).toBe(200);
    expect((await approved.json()).stage).toBe('manager_review');

    // A manager in another department gets 404 (no existence leak).
    await login(page, 'demo_manager_finance');
    expect((await page.request.get(url, { failOnStatusCode: false })).status()).toBe(404);

    // The department's manager sees it, minus restricted fields.
    await login(page, 'demo_manager');
    const manager = await (await page.request.get(url)).json();
    expect(manager.data).not.toHaveProperty('date_of_birth');
    expect(manager.data).not.toHaveProperty('annual_salary');
    expect(manager.data).not.toHaveProperty('dependents');
    expect(manager.benefits_monthly_total).toBeNull();
    expect(manager.can_decide).toBe(true);

    // IT may view but not decide at the manager stage.
    await login(page, 'demo_it');
    const itToken = await (await page.request.get('/session/token')).text();
    const itDecision = await page.request.post(decisionUrl, { data: { decision: 'approve' }, headers: { 'X-CSRF-Token': itToken }, failOnStatusCode: false });
    expect(itDecision.status()).toBe(403);

    // The OpenAPI description is published.
    const spec = await (await page.request.get('/api/hrflow/v1/openapi.json')).json();
    expect(spec.openapi).toBe('3.0.3');
  });
});
