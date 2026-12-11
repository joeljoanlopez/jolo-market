import { expect, test } from '@playwright/test';

import es from '../src/shared/i18n/locales/es.json' with { type: 'json' };
import { createActiveUser } from './support/users';

// E25.21. compose.e2e.yaml points GitHub and both AIs at fake-services (PD-213), which starts with
// one closed issue opened "by hand". The worker may rewrite the new issue with the issue AI at any
// moment (PD-214), changing its title and label, so rows are found by their issue link, never by
// their title.
const copy = es.suggestions;

test('a user sends a suggestion that admins see with its author, next to the issues opened by hand', async ({
  page,
  browser,
}) => {
  // 1. A new USER opens "Sugerencias" from the user menu and sends a suggestion without a type.
  // browser.newContext() inherits the project's storageState: start without the admin's cookie.
  const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
  const username = await createActiveUser(page.request, context.request);
  const userPage = await context.newPage();
  await userPage.goto('/');
  await userPage.getByRole('button', { name: es.auth.userMenu.open }).click();
  await userPage.getByRole('link', { name: es.auth.userMenu.suggestions }).click();
  await expect(userPage).toHaveURL('/suggestions');
  await expect(userPage.getByRole('heading', { level: 1, name: copy.title })).toBeVisible();

  await userPage
    .getByRole('textbox', { name: copy.form.text })
    .fill(`Me gustaría poder ordenar las listas por pasillo (${username})`);
  await expect(userPage.getByRole('combobox', { name: copy.form.type })).toHaveValue('ai');
  await userPage.getByRole('button', { name: copy.form.submit }).click();
  await expect(userPage.getByRole('status')).toContainText(copy.form.sent);
  const issueUrl = await userPage
    .getByRole('link', { name: copy.form.seeIssue })
    .getAttribute('href');
  expect(issueUrl).toMatch(/\/issues\/\d+$/);

  // 2. It shows as "Activa" in "Mis sugerencias", with its issue link.
  const mine = userPage.getByRole('list', { name: copy.mine.title }).getByRole('listitem');
  await expect(mine).toHaveCount(1);
  await expect(mine).toContainText(copy.statuses.open);
  await expect(mine.getByRole('link')).toHaveAttribute('href', issueUrl ?? '');

  // 3. A USER does not reach the admin view (PD-15).
  await userPage.goto('/admin/suggestions');
  await expect(userPage.getByRole('heading', { level: 1, name: es.notFound.title })).toBeVisible();
  await context.close();

  // 4. The admin sees it under Activas with its author, from the administration navigation.
  await page.goto('/admin/users');
  await page
    .getByRole('navigation', { name: es.admin.nav.label })
    .getByRole('link', { name: es.admin.nav.suggestions })
    .click();
  await expect(page).toHaveURL('/admin/suggestions');
  const issues = page.getByRole('list', { name: copy.admin.list }).getByRole('listitem');
  const sent = issues.filter({ has: page.locator(`a[href="${issueUrl ?? ''}"]`) });
  await expect(sent).toContainText(copy.admin.author.replace('{{username}}', username));
  await expect(sent).toContainText(copy.statuses.open);

  // 5. Under Cerradas, the issue opened by hand on GitHub, without author.
  await page.getByRole('button', { name: copy.admin.states.closed }).click();
  const byHand = issues.filter({ hasText: 'Sugerencia abierta a mano en GitHub' });
  await expect(byHand).toContainText(copy.statuses.closed);
  await expect(byHand).not.toContainText(copy.admin.author.replace('{{username}}', ''));
  await expect(issues.filter({ has: page.locator(`a[href="${issueUrl ?? ''}"]`) })).toHaveCount(0);
});
