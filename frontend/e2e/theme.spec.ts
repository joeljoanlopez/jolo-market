import { expect, test, type Page } from '@playwright/test';

import es from '../src/shared/i18n/locales/es.json' with { type: 'json' };

function themeGroup(page: Page) {
  return page.getByRole('radiogroup', { name: es.theme.label });
}

/** Picks a theme in the user menu, opening the menu first when it is closed (PD-155). */
async function chooseTheme(page: Page, option: string) {
  if (!(await themeGroup(page).isVisible())) {
    await page.getByRole('banner').getByRole('button', { name: es.auth.userMenu.open }).click();
  }
  await themeGroup(page).getByLabel(option).check();
}

function html(page: Page) {
  return page.locator('html');
}

test('a user picks the dark theme, which survives a reload (PD-75, PD-76)', async ({ page }) => {
  await page.emulateMedia({ colorScheme: 'light' });
  await page.goto('/');
  await expect(html(page)).toHaveAttribute('data-theme', 'light');

  await chooseTheme(page, es.theme.options.dark);

  await expect(html(page)).toHaveAttribute('data-theme', 'dark');
  await page.reload();
  await expect(html(page)).toHaveAttribute('data-theme', 'dark');
  await page.getByRole('banner').getByRole('button', { name: es.auth.userMenu.open }).click();
  await expect(themeGroup(page).getByLabel(es.theme.options.dark)).toBeChecked();
});

test('the stored theme also applies to the login page (PD-75)', async ({ page, context }) => {
  await page.emulateMedia({ colorScheme: 'light' });
  await page.goto('/');
  await chooseTheme(page, es.theme.options.dark);

  // Drops this browser's session without logging out, so other tests keep theirs.
  await context.clearCookies();
  await page.goto('/login');

  await expect(page.getByRole('heading', { level: 1, name: es.auth.login.title })).toBeVisible();
  await expect(html(page)).toHaveAttribute('data-theme', 'dark');
});

test('with Sistema the app follows the system theme live (PD-74)', async ({ page }) => {
  await page.emulateMedia({ colorScheme: 'light' });
  await page.goto('/');
  await chooseTheme(page, es.theme.options.light);

  await page.emulateMedia({ colorScheme: 'dark' });
  await expect(html(page)).toHaveAttribute('data-theme', 'light');

  await chooseTheme(page, es.theme.options.system);
  await expect(html(page)).toHaveAttribute('data-theme', 'dark');

  await page.emulateMedia({ colorScheme: 'light' });
  await expect(html(page)).toHaveAttribute('data-theme', 'light');
});
