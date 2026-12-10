import { expect, test, type Browser, type Page } from '@playwright/test';

import { formatPrice } from '../src/features/catalog/domain/format';
import es from '../src/shared/i18n/locales/es.json' with { type: 'json' };
import { createActiveUser } from './support/users';

// E10.37, E23.28. The stack reads receipts with the OCR (no AI is configured, PD-113), so the
// Mercadona fixture always gives the same draft: its date, no total and six readable lines
// (E10.18). It expects no receipt memory for the e2e products: loading the e2e catalog clears it.
// User A is the e2e admin (the saved session); users B and C are created for this run.
test.setTimeout(240_000);

const receipts = es.receipts;
const lists = es.lists;
const PHOTO = '../backend/tests/Fixtures/Receipts/mercadona.jpg';
// Reading takes a few seconds and the receipts poll every 5 s (PD-190).
const READING = { timeout: 60_000 };

function line(page: Page, text: string) {
  return page
    .getByRole('list', { name: receipts.review.lines })
    .getByRole('listitem')
    .filter({ hasText: text });
}

function listToggle(page: Page, listName: string) {
  return page
    .getByRole('region', { name: receipts.lists.title })
    .getByRole('checkbox', { name: listName });
}

async function createList(page: Page, name: string): Promise<string> {
  await page.goto('/');
  await page.getByRole('button', { name: lists.create.open }).click();
  await page.getByLabel(lists.create.name, { exact: true }).fill(name);
  await page.getByRole('button', { name: lists.create.submit }).click();
  await expect(page).toHaveURL(/\/lists\/[^/]+$/);
  return new URL(page.url()).pathname;
}

async function newUser(browser: Browser, adminPage: Page) {
  // browser.newContext() inherits the project's storageState: start without A's cookie.
  const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
  const username = await createActiveUser(adminPage.request, context.request);
  return { context, page: await context.newPage(), username };
}

/** Uploads the photo from the receipts page on screen, which stays open (PD-193), and opens the draft. */
async function uploadAndOpenDraft(page: Page) {
  await page.getByRole('button', { name: receipts.upload.open, exact: true }).click();
  await page
    .getByLabel(receipts.upload.supermarket, { exact: true })
    .selectOption({ label: 'Mercadona' });
  await page.getByLabel(receipts.upload.photo, { exact: true }).setInputFiles(PHOTO);
  await page.getByRole('button', { name: receipts.upload.submit, exact: true }).click();
  await expect(page.getByLabel(receipts.upload.photo, { exact: true })).toHaveCount(0);

  // Newest upload first: this receipt is the first pending one.
  const newest = page
    .getByRole('list', { name: receipts.pending.title })
    .getByRole('listitem')
    .first();
  await expect(newest.getByText(receipts.pending.reading)).toBeVisible();
  await expect(newest.getByText(receipts.pending.draft)).toBeVisible(READING);
  await newest.getByRole('link', { name: /Mercadona/u }).click();
  await expect(page).toHaveURL(/\/receipts\/[^/?]+(\?list=[^/]+)?$/u);
  await expect(page.getByRole('list', { name: receipts.review.lines })).toBeVisible();
}

test('a receipt is uploaded, confirmed, linked to a list, shared by link and duplicated', async ({
  page,
  browser,
}) => {
  const run = String(Date.now() % 1_000_000);
  const listName = `Tickets e2e ${run}`;
  const listPath = await createList(page, listName);
  const listId = listPath.split('/').at(-1) ?? '';

  // 1. A opens "Tickets" from the navigation and uploads the Mercadona receipt (PD-182, PD-188).
  await page
    .getByRole('navigation', { name: es.nav.label })
    .getByRole('link', { name: es.nav.receipts })
    .click();
  await expect(page).toHaveURL('/receipts');
  await uploadAndOpenDraft(page);
  const receiptPath = new URL(page.url()).pathname;
  await expect(page.getByLabel(receipts.review.date, { exact: true })).toHaveValue('2026-11-09');

  // 2. Fix the total and a line, accept a suggestion, link a line through the search, and confirm.
  await page.getByLabel(receipts.review.total, { exact: true }).fill('42,18');
  await page.getByRole('button', { name: receipts.review.save, exact: true }).click();
  await expect(page.getByLabel(receipts.review.total, { exact: true })).toHaveValue('42,18');

  await line(page, 'FREGALL BLAU U').getByRole('button', { name: receipts.line.edit }).click();
  const editing = page.getByRole('form', { name: receipts.line.edit });
  await editing.getByLabel(receipts.line.text, { exact: true }).fill('FREGALL BLAU');
  await editing.getByRole('button', { name: receipts.line.save, exact: true }).click();
  await expect(line(page, 'FREGALL BLAU')).toBeVisible();
  await expect(line(page, 'FREGALL BLAU U')).toHaveCount(0);

  const chicken = line(page, 'POLLASTRE CERT E');
  await expect(chicken.getByText(receipts.line.suggested)).toBeVisible();
  await expect(chicken.getByText('Pollo certificado entero')).toBeVisible();
  await chicken.getByRole('button', { name: receipts.line.accept }).click();
  await expect(chicken.getByText(receipts.line.linked)).toBeVisible();

  const juice = line(page, 'SUC 008 TARONJA');
  await expect(juice.getByText(receipts.line.unlinked)).toBeVisible();
  await juice.getByRole('button', { name: receipts.line.change }).click();
  await page.getByLabel('Buscar en Mercadona', { exact: true }).fill('zumo');
  await page.getByRole('button', { name: 'Enlazar Zumo de naranja exprimida' }).click();
  await expect(juice.getByText('Zumo de naranja exprimida')).toBeVisible();
  await expect(juice.getByText(receipts.line.linked)).toBeVisible();

  await page.getByRole('button', { name: receipts.review.confirm, exact: true }).click();
  await expect(page.getByText(receipts.review.confirmedStatus, { exact: true })).toBeVisible();

  // 3. The personal spending counts it (PD-185).
  await page.getByRole('link', { name: receipts.review.back }).click();
  await expect(page).toHaveURL('/receipts');
  await expect(
    page.getByRole('list', { name: 'Gasto de noviembre 2026' }).getByText('Mercadona'),
  ).toBeVisible();

  // 4. A links it to the list: the list shows it and its spending (PD-183, PD-189).
  await page.goto(receiptPath);
  await listToggle(page, listName).check();
  await expect(listToggle(page, listName)).toBeChecked();
  await page.goto(listPath);
  await page
    .getByRole('complementary', { name: lists.page.panel })
    .getByRole('link', { name: lists.page.receipts })
    .click();
  await expect(page).toHaveURL(`/receipts?list=${listId}`);
  await expect(
    page.getByRole('heading', {
      level: 1,
      name: receipts.page.listTitle.replace('{{list}}', listName),
    }),
  ).toBeVisible();
  const november = page.getByRole('list', { name: 'Gasto de noviembre 2026' });
  await expect(november.getByText(formatPrice(4218))).toBeVisible();

  // 5. C joins the list, finds the receipt through its "Tickets" link, edits and duplicates it.
  const listLink = await (async () => {
    await page.goto(listPath);
    return page.getByLabel(lists.share.label, { exact: true }).inputValue();
  })();
  const c = await newUser(browser, page);
  await c.page.goto(listLink);
  await expect(c.page).toHaveURL(listPath);
  await c.page
    .getByRole('complementary', { name: lists.page.panel })
    .getByRole('link', { name: lists.page.receipts })
    .click();
  const confirmed = c.page.getByRole('list', { name: receipts.confirmed.title });
  await expect(confirmed).toContainText(`en ${listName}`);
  await confirmed.getByRole('link', { name: /Mercadona/u }).click();
  await expect(c.page).toHaveURL(`${receiptPath}?list=${listId}`);
  // Reached only through the list: no sharing, no "Dejar de seguir", no "Borrar" (PD-183, PD-184).
  await expect(c.page.getByLabel(receipts.share.label, { exact: true })).toHaveCount(0);
  await expect(c.page.getByRole('button', { name: receipts.actions.leave })).toHaveCount(0);
  await expect(c.page.getByRole('button', { name: receipts.actions.delete })).toHaveCount(0);
  await line(c.page, 'FREGALL BLAU').getByRole('button', { name: receipts.line.edit }).click();
  const cEditing = c.page.getByRole('form', { name: receipts.line.edit });
  await cEditing.getByLabel(receipts.line.text, { exact: true }).fill('FREGALL');
  await cEditing.getByRole('button', { name: receipts.line.save, exact: true }).click();
  await expect(line(c.page, 'FREGALL BLAU')).toHaveCount(0);

  await c.page.getByRole('button', { name: receipts.actions.duplicate }).click();
  await expect(c.page).not.toHaveURL(`${receiptPath}?list=${listId}`);
  await expect(c.page).toHaveURL(/\/receipts\/[^/?]+\?list=/u);
  // The copy is C's: C gets its share link and can delete it (PD-186).
  await expect(c.page.getByLabel(receipts.share.label, { exact: true })).toBeVisible();
  await expect(line(c.page, 'FREGALL')).toBeVisible();

  // 6. B opens A's share link and gets the receipt (PD-182).
  await page.goto(receiptPath);
  const link = await page.getByLabel(receipts.share.label, { exact: true }).inputValue();
  expect(link).toMatch(/\/receipts\/join\/[A-Za-z0-9_-]{22,}$/u);
  const b = await newUser(browser, page);
  await b.page.goto(link);
  await expect(b.page).toHaveURL(receiptPath);
  await expect(line(b.page, 'FREGALL')).toBeVisible();
  await expect(b.page.getByRole('button', { name: receipts.actions.leave })).toBeVisible();

  // 7. A unlinks it from the list: C loses it and gets the not-found state (PD-183, PD-15).
  await listToggle(page, listName).uncheck();
  await expect(listToggle(page, listName)).not.toBeChecked();
  await c.page.goto(receiptPath);
  await expect(
    c.page.getByRole('heading', { level: 1, name: receipts.notFound.title }),
  ).toBeVisible();

  // 8. A uploads from the list's receipts: it is linked to the list at once (PD-189), and the
  // lines confirmed before are linked by the memory.
  await page.goto(`/receipts?list=${listId}`);
  await uploadAndOpenDraft(page);
  await expect(page).toHaveURL(new RegExp(`\\?list=${listId}$`, 'u'));
  await expect(listToggle(page, listName)).toBeChecked();
  await expect(line(page, 'POLLASTRE CERT E').getByText(receipts.line.linked)).toBeVisible();
  await expect(line(page, 'SUC 008 TARONJA').getByText('Zumo de naranja exprimida')).toBeVisible();

  await b.context.close();
  await c.context.close();
});
