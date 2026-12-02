import { expect, test, type Page } from '@playwright/test';

import { formatPrice } from '../src/features/catalog/domain/format';
import es from '../src/shared/i18n/locales/es.json' with { type: 'json' };

// E10.37. The stack reads receipts with the OCR (no AI is configured, PD-113), so the Mercadona
// fixture always gives the same draft: its date, no total and six readable lines (E10.18).
// It expects no receipt memory for the e2e products: loading the e2e catalog clears it.
test.setTimeout(180_000);

const receipts = es.receipts;
const PHOTO = '../backend/tests/Fixtures/Receipts/mercadona.jpg';
// Reading takes a few seconds and the list polls every 5 s (PD-7).
const READING = { timeout: 60_000 };

function line(page: Page, text: string) {
  return page
    .getByRole('list', { name: receipts.review.lines })
    .getByRole('listitem')
    .filter({ hasText: text });
}

async function uploadAndOpenDraft(page: Page) {
  await page
    .getByLabel(receipts.upload.supermarket, { exact: true })
    .selectOption({ label: 'Mercadona' });
  await page.getByLabel(receipts.upload.photo, { exact: true }).setInputFiles(PHOTO);
  await page.getByRole('button', { name: receipts.upload.submit, exact: true }).click();

  const pending = page.getByRole('list', { name: receipts.pending.title });
  await expect(pending.getByText(receipts.pending.reading)).toBeVisible();
  await expect(pending.getByText(receipts.pending.draft)).toBeVisible(READING);
  await pending.getByRole('link', { name: /Mercadona/ }).click();
  await expect(page.getByRole('list', { name: receipts.review.lines })).toBeVisible();
}

test('a member uploads a receipt, reviews and confirms it, sees the spending, and the next receipt is linked by the memory', async ({
  page,
}) => {
  // 1. In a new list, upload the Mercadona receipt.
  const listName = `Tiques e2e ${String(Date.now() % 1_000_000)}`;
  await page.goto('/');
  await page.getByRole('button', { name: es.lists.create.open }).click();
  await page.getByLabel(es.lists.create.name, { exact: true }).fill(listName);
  await page.getByRole('button', { name: es.lists.create.submit }).click();
  await expect(page).toHaveURL(/\/lists\/[^/]+$/);
  const listUrl = new URL(page.url()).pathname;

  // 2. "Leyendo…" becomes a draft.
  await uploadAndOpenDraft(page);
  await expect(page.getByLabel(receipts.review.date, { exact: true })).toHaveValue('2026-11-09');

  // 3. Fix the total and a line, accept a suggestion, link a line through the search, and confirm.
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

  // 4. The list shows the receipt and the spending of its month.
  await page.goto(listUrl);
  await expect(
    page
      .getByRole('list', { name: receipts.confirmed.title })
      .getByRole('link', { name: /Mercadona/ }),
  ).toBeVisible();
  const november = page.getByRole('list', { name: 'Gasto de noviembre 2026' });
  await expect(november.getByText('Mercadona')).toBeVisible();
  await expect(november.getByText(formatPrice(4218))).toBeVisible();

  // 5. The same photo again: the lines confirmed before are linked by the memory.
  await uploadAndOpenDraft(page);
  await expect(line(page, 'POLLASTRE CERT E').getByText(receipts.line.linked)).toBeVisible();
  await expect(line(page, 'SUC 008 TARONJA').getByText('Zumo de naranja exprimida')).toBeVisible();
  await expect(line(page, 'SUC 008 TARONJA').getByText(receipts.line.linked)).toBeVisible();
});
