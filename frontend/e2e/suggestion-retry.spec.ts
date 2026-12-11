import { expect, test } from '@playwright/test';

import es from '../src/shared/i18n/locales/es.json' with { type: 'json' };
import { createActiveUser } from './support/users';

// E27.14. compose.e2e.yaml points GitHub and the issue AI at fake-services (PD-213) and makes the
// worker retry after 1, 2 and 4 seconds (PD-233). A suggestion with the marker #falla-la-ia makes
// the fake issue AI fail its first 4 calls: the first try and the 3 automatic retries fail
// (PD-224), and the retry by hand gets an answer (PD-226). "Mis sugerencias" reloads only every 30
// seconds (PD-232), so the journey reloads the page itself.
const copy = es.suggestions;
const REWRITTEN_TITLE = '[Feature]: Sugerencia reescrita por la IA de pruebas';

test('a suggestion whose issue AI failed is retried by its author and rewritten', async ({
  page,
  browser,
}) => {
  test.setTimeout(120_000);
  // browser.newContext() inherits the project's storageState: start without the admin's cookie.
  const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
  const username = await createActiveUser(page.request, context.request);
  const userPage = await context.newPage();

  // 1. The user sends a suggestion that the fake issue AI fails to rewrite.
  await userPage.goto('/suggestions');
  await userPage
    .getByRole('textbox', { name: copy.form.text })
    .fill(`La búsqueda no encuentra «café» sin tilde #falla-la-ia (${username})`);
  await userPage.getByRole('button', { name: copy.form.submit }).click();
  await expect(userPage.getByRole('status')).toContainText(copy.form.sent);
  const issueUrl = await userPage
    .getByRole('link', { name: copy.form.seeIssue })
    .getAttribute('href');
  const row = userPage
    .getByRole('list', { name: copy.mine.title })
    .getByRole('listitem')
    .filter({ has: userPage.locator(`a[href="${issueUrl ?? ''}"]`) });

  // 2. After the automatic retries it is failed: "Reintentar" shows.
  const retry = row.getByRole('button', { name: copy.rewrite.retry });
  await expect(async () => {
    await userPage.reload();
    await expect(retry).toBeVisible({ timeout: 2_000 });
  }).toPass({ timeout: 60_000 });

  // 3. Pressing it shows "Reescribiendo…" at once.
  await retry.click();
  await expect(row).toContainText(copy.rewrite.rewriting);
  await expect(retry).toBeHidden();

  // 4. This time the fake issue AI answers: the issue is rewritten from its template.
  await expect(async () => {
    await userPage.reload();
    await expect(row.getByRole('link')).toHaveText(REWRITTEN_TITLE, { timeout: 2_000 });
  }).toPass({ timeout: 60_000 });
  await expect(row).not.toContainText(copy.rewrite.rewriting);
  await expect(row.getByRole('button', { name: copy.rewrite.retry })).toHaveCount(0);
  await context.close();
});
