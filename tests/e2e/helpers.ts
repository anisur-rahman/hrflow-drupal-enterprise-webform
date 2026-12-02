import { execSync } from 'node:child_process';
import { expect, type Page } from '@playwright/test';

export const BASE_URL = process.env.HRFLOW_BASE_URL ?? 'https://hrflow.ddev.site';

/**
 * Runs a Drush command. Locally this goes through DDEV; CI can override the
 * prefix with HRFLOW_DRUSH (for example "vendor/bin/drush").
 */
export function drush(args: string): string {
  const prefix = process.env.HRFLOW_DRUSH ?? 'ddev drush';
  return execSync(`${prefix} ${args}`, { encoding: 'utf8', stdio: ['ignore', 'pipe', 'pipe'] }).trim();
}

/**
 * Signs in with a one-time login link. Demo passwords are random and never
 * stored, so tests never need credentials.
 */
export async function login(page: Page, user: string): Promise<void> {
  await page.context().clearCookies();
  const url = drush(`user:login --no-browser --uri=${BASE_URL} --name=${user}`);
  await page.goto(url);
  await expect(page.locator('body')).not.toContainText('You have tried to use a one-time login link that has either been used or is no longer valid');
}

/**
 * Tracking number of the first application matching an SQL WHERE clause.
 */
export function trackingNumber(where: string): string {
  return drush(`sql:query "SELECT a.tracking_number FROM hrflow_application a JOIN taxonomy_term_field_data t ON t.tid = a.department WHERE ${where} ORDER BY a.sid LIMIT 1"`);
}

/**
 * Removes the onboarding draft of a user so the wizard starts fresh.
 */
export function deleteDrafts(user: string): void {
  drush(`php:eval "\\$u = user_load_by_name('${user}'); \\$s = \\Drupal::entityTypeManager()->getStorage('webform_submission'); \\$ids = \\$s->getQuery()->accessCheck(FALSE)->condition('uid', \\$u->id())->condition('in_draft', 1)->execute(); \\$s->delete(\\$s->loadMultiple(\\$ids));"`);
}

/**
 * Creates a fresh synthetic application at HR review; returns its number.
 */
export function createApplication(user = 'demo_employee', department = 'Information Technology', finance = true): string {
  const out = drush(`hrflow:demo-application --user=${user} --department="${department}"${finance ? ' --finance' : ''}`);
  return out.split('\n').pop()!.trim();
}

/**
 * Applies a USWDS radio/checkbox by clicking its label.
 */
export async function choose(page: Page, inputSelector: string): Promise<void> {
  const id = await page.locator(inputSelector).getAttribute('id');
  await page.locator(`label[for="${id}"]`).click();
}
