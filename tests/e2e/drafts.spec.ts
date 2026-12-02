import { expect, test } from '@playwright/test';
import { deleteDrafts, login } from './helpers';

test('save a draft and resume it later', async ({ page }) => {
  deleteDrafts('demo_employee');
  await login(page, 'demo_employee');
  await page.goto('/onboarding');
  await page.getByLabel('Legal first name').fill('Draftina');
  await page.getByRole('button', { name: 'Save draft' }).click();
  await expect(page.locator('.hrflow-alert')).toContainText('Your draft has been saved');

  await page.goto('/hrflow/my-applications');
  await expect(page.locator('.hrflow-my-intro')).toContainText('You have a saved draft');
  await page.getByRole('link', { name: 'Continue your onboarding form' }).click();
  await expect(page.locator('.hrflow-alert')).toContainText('Your saved draft has been loaded');
  await expect(page.getByLabel('Legal first name')).toHaveValue('Draftina');
  deleteDrafts('demo_employee');
});
