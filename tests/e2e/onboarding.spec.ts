import { expect, test } from '@playwright/test';
import { expectNoA11yViolations } from './a11y';
import { deleteDrafts, drush, login } from './helpers';

const USER = 'demo_employee';
const pdf = Buffer.from('%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Count 0/Kids[]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n');
const png = Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', 'base64');

function isoDate(daysFromToday: number): string {
  const d = new Date();
  d.setDate(d.getDate() + daysFromToday);
  return d.toISOString().slice(0, 10);
}

/**
 * USWDS renders radios/checkboxes as styled labels with the native input
 * moved off-screen, so interact through the label like a real user.
 */
async function choose(input) {
  const id = await input.getAttribute('id');
  await input.page().locator(`label[for="${id}"]`).click();
  await expect(input).toBeChecked();
}

async function upload(page, key: string, file) {
  const input = page.locator(`input[type="file"][name^="files[${key}]"]`);
  // core/file.js briefly disables other file inputs while an upload runs.
  await expect(input).toBeEnabled();
  const response = page.waitForResponse((r) => r.url().includes(`element_parents=elements/documents/${key}`));
  await input.setInputFiles(file);
  await response;
  await expect(page.locator(`[name="${key}[fids]"]`)).toHaveValue(/^\d+$/);
}

async function next(page) {
  await page.getByRole('button', { name: 'Save and continue' }).click();
}

async function expectStep(page, number: number, title: string) {
  const heading = page.locator('.usa-step-indicator__heading');
  await expect(heading).toContainText(`${number}`);
  await expect(heading).toContainText(title);
  // Wait until Drupal behaviors (AJAX, file auto-upload, HRFlow hints) have
  // attached on this page; acting earlier races on slow CI machines.
  await expect(page.locator('form.webform-submission-employee-onboarding-form[data-once~="hrflow-equipment"]')).toBeAttached();
}

test.describe('Employee onboarding wizard', () => {
  test.beforeAll(() => deleteDrafts(USER));

  test('completes all ten steps and receives a tracking number', async ({ page }) => {
    await login(page, USER);
    await page.goto('/onboarding');

    // Step 1: Personal information, with contractor conditional field.
    await expectStep(page, 1, 'Personal information');
    await expect(page.locator('.usa-step-indicator__segment')).toHaveCount(10);
    await expectNoA11yViolations(page, 'step 1');
    await page.getByLabel('Legal first name').fill('Morgan');
    await page.getByLabel('Legal last name').fill('Testcase');
    await page.getByLabel('Date of birth').fill('1991-06-15');
    const company = page.getByLabel('Contracting company');
    await expect(company).toBeHidden();
    await choose(page.getByLabel('Contractor'));
    await expect(company).toBeVisible();
    await choose(page.getByLabel('Employee', { exact: true }));
    await expect(company).toBeHidden();
    await choose(page.getByRole('group', { name: /authorized to work/ }).getByLabel('Yes'));
    await next(page);

    // Step 2: Contact information. Server-side phone validation.
    await expectStep(page, 2, 'Contact information');
    await page.getByLabel('Personal email address').fill('morgan.testcase@example.invalid');
    await page.getByLabel('Mobile phone').fill('555-01');
    await choose(page.getByLabel('Email', { exact: true }));
    await page.locator('[name="mailing_address[address]"]').fill('42 Example Avenue');
    await page.locator('[name="mailing_address[city]"]').fill('Springfield');
    await page.locator('[name="mailing_address[state_province]"]').selectOption('Illinois');
    await page.locator('[name="mailing_address[postal_code]"]').fill('62701');
    await page.getByLabel('Emergency contact full name').fill('Alex Testcase');
    await page.getByLabel('Relationship to you').fill('Sibling');
    await page.getByLabel('Emergency contact phone').fill('202-555-0142');
    await next(page);
    await expect(page.locator('.usa-alert--error')).toContainText('1 error has been found: Mobile phone');
    await expect(page.locator('.usa-error-message')).toContainText('10-digit phone number');
    await expectNoA11yViolations(page, 'step 2 with errors');
    await page.getByLabel('Mobile phone').fill('202-555-0199');
    await next(page);

    // Step 3: Employment, with AJAX dependent department -> division.
    await expectStep(page, 3, 'Employment information');
    const division = page.getByLabel('Division');
    const allDivisions = await division.locator('option').count();
    const divisionsLoaded = page.waitForResponse((r) => r.url().includes('ajax_form=1') && r.request().method() === 'POST');
    await page.getByLabel('Department').selectOption({ label: 'Information Technology' });
    await divisionsLoaded;
    await expect(page.locator('#hrflow-division-wrapper')).toContainText('Showing divisions in Information Technology');
    await expect(division.locator('option')).toHaveCount(4);
    expect(allDivisions).toBeGreaterThan(4);
    await division.selectOption({ label: 'Software Engineering' });
    await page.getByLabel('Job title').fill('Software Engineer');
    await choose(page.getByLabel('Full time'));
    await choose(page.getByLabel('Remote'));
    await page.getByLabel('Start date').fill(isoDate(30));
    await page.getByLabel('Annual salary (USD)').fill('98000');
    await expectNoA11yViolations(page, 'step 3');
    await next(page);

    // Step 4: Repeatable education and employment history.
    await expectStep(page, 4, 'Education and employment history');
    await page.getByLabel('Highest level of education completed').selectOption('bachelor');
    await page.locator('[name="education_records[items][0][institution]"]').fill('Example State University');
    await page.locator('[name="education_records[items][0][credential]"]').fill('B.S.');
    await page.locator('[name="education_records[items][0][graduation_year]"]').fill('2013');
    await page.locator('[name="employment_records[items][0][employer]"]').fill('Sample Corporation');
    await page.locator('[name="employment_records[items][0][start_year]"]').fill('2015');
    await page.locator('[name="employment_records[items][0][end_year]"]').fill('2024');
    await next(page);

    // Step 5: Dependents (conditional repeatable composite).
    await expectStep(page, 5, 'Dependents');
    const dependentsTable = page.locator('[name="dependents[items][0][first_name]"]');
    await expect(dependentsTable).toBeHidden();
    await choose(page.getByLabel('Yes'));
    await expect(dependentsTable).toBeVisible();
    await dependentsTable.fill('Jessie');
    await page.locator('[name="dependents[items][0][last_name]"]').fill('Testcase');
    await page.locator('[name="dependents[items][0][relationship]"]').selectOption('spouse');
    await next(page);

    // Step 6: Benefits with live server-side calculation.
    await expectStep(page, 6, 'Benefits enrollment');
    await choose(page.getByLabel(/^Family/));
    await choose(page.getByLabel(/Enroll in dental/));
    await choose(page.getByLabel(/Enroll in vision/));
    await page.getByLabel(/Flexible spending account/).fill('1200');
    await page.getByLabel(/Flexible spending account/).blur();
    // 450 family + 25 dental + 15 vision + 1200/12 FSA = 590.
    await expect(page.locator('.js-webform-computed, .webform-computed').first()).toContainText('$590.00');
    await expectNoA11yViolations(page, 'step 6');
    await next(page);

    // Step 7: Equipment over the threshold requires justification.
    await expectStep(page, 7, 'IT equipment requests');
    await choose(page.getByLabel(/Developer workstation laptop/));
    await choose(page.getByLabel(/Docking station/));
    await page.getByLabel(/external monitors/).fill('2');
    await choose(page.getByLabel(/Home office kit/));
    await page.getByLabel(/external monitors/).blur();
    // 2400 + 250 + 2 x 350 + 300 = 3650.
    await expect(page.locator('.js-webform-computed, .webform-computed').first()).toContainText('$3,650.00');
    await choose(page.getByRole('group', { name: /assistive technology/ }).getByLabel('No'));
    // Client-side: the script marks justification required, so the browser
    // blocks submission before any request is sent.
    const justification = page.getByLabel('Business justification');
    await expect(page.locator('#hrflow-justification-hint')).toContainText('business justification is required');
    await next(page);
    expect(await justification.evaluate((el: HTMLTextAreaElement) => el.validity.valueMissing)).toBe(true);
    await expectStep(page, 7, 'IT equipment requests');
    // Server-side: a justification that is present but too short is rejected.
    await justification.fill('Need it.');
    await next(page);
    await expect(page.locator('.usa-error-message')).toContainText('business justification of at least 20 characters');
    await page.getByLabel('Business justification').fill('Builds containers locally and needs a dual-monitor development setup.');
    await next(page);

    // Step 8: Private document uploads.
    await expectStep(page, 8, 'Document uploads');
    // Managed files upload via AJAX as soon as they are chosen; wait for each
    // element's own response so the form build ID is current for the next.
    await upload(page, 'resume', { name: 'resume.pdf', mimeType: 'application/pdf', buffer: pdf });
    await expect(page.locator('.form-item-resume')).toContainText(/resume(_\d+)?\.pdf/);
    await upload(page, 'identity_document', { name: 'id-sample.png', mimeType: 'image/png', buffer: png });
    await expect(page.locator('.form-item-identity-document')).toContainText(/id-sample(_\d+)?\.png/);
    await expectNoA11yViolations(page, 'step 8 with uploads');
    await next(page);

    // Step 9: Certification; signature must match legal name (server-side).
    await expectStep(page, 9, 'Certification');
    await choose(page.getByLabel(/Code of Conduct/));
    await choose(page.getByLabel(/Acceptable Use/));
    await choose(page.getByLabel(/Privacy Notice/));
    await choose(page.getByLabel(/true and complete/));
    await page.getByLabel('Electronic signature').fill('Morgan Wrongname');
    await page.getByRole('button', { name: 'Review and submit' }).click();
    await expect(page.locator('.usa-error-message')).toContainText('must match your legal first and last name');
    await page.getByLabel('Electronic signature').fill('morgan  testcase');
    await page.getByRole('button', { name: 'Review and submit' }).click();

    // Step 10: Review and submit.
    await expectStep(page, 10, 'Review and submit');
    await expect(page.locator('.webform-preview')).toContainText('Morgan');
    await expect(page.locator('.webform-preview')).toContainText('Information Technology');
    await expect(page.locator('.webform-preview')).toContainText('Software Engineering');
    await expectNoA11yViolations(page, 'review page');
    await page.getByRole('button', { name: 'Submit application' }).click();

    // Confirmation with a valid tracking number.
    await expect(page.getByRole('heading', { name: 'Application submitted' })).toBeVisible();
    const tracking = (await page.locator('.hrflow-tracking strong').textContent())!.trim();
    expect(tracking).toMatch(/^HRF-\d{4}-[0-9A-HJKMNP-TV-Z]{6}-[0-9A-HJKMNP-TV-Z]$/);
    await expectNoA11yViolations(page, 'confirmation');

    // Server-side stored values are authoritative.
    const row = drush(`sql:query "SELECT CONCAT(stage, '|', equipment_total, '|', benefits_monthly_total) FROM hrflow_application WHERE tracking_number = '${tracking}'"`);
    expect(row).toBe('hr_review|3650|590.00');

    // The applicant sees it on My applications and the detail page.
    await page.goto('/hrflow/my-applications');
    await expect(page.getByRole('link', { name: tracking })).toBeVisible();
    await page.getByRole('link', { name: tracking }).click();
    await expect(page.locator('.hrflow-application')).toContainText('HR review');
    await expect(page.locator('.hrflow-application')).toContainText('Finance approval');
    await expect(page.getByRole('link', { name: /Résumé: resume/ })).toBeVisible();

    // Notification email captured by Mailpit (DDEV).
    if (!process.env.HRFLOW_SKIP_MAIL) {
      const mailpit = process.env.HRFLOW_MAILPIT_URL ?? 'https://hrflow.ddev.site:8026';
      await expect.poll(async () => {
        const res = await page.request.get(`${mailpit}/api/v1/search?query=${encodeURIComponent(tracking)}`, { ignoreHTTPSErrors: true });
        const json = await res.json();
        return (json.messages ?? []).map((m) => m.Subject).join('\n');
      }, { timeout: 15_000 }).toContain(`Onboarding application ${tracking} received`);
    }
  });
});
