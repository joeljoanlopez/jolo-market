import { expect, test, type Page } from '@playwright/test';

import es from '../src/shared/i18n/locales/es.json' with { type: 'json' };

// E28.14. The end-to-end stack fakes the receipt AI (PD-240, PD-241): it fails the first reading of
// the Aldi photo, so the upload is read by the OCR, and answers a canned reading afterwards, which
// a re-read puts in place of the draft. The fake keeps the photos it has seen while its container
// lives, so on a second run against the same stack the upload may already get the canned reading:
// the journey checks what the re-read leaves, not what the upload read. No network is reached.
test.setTimeout(120_000);

const receipts = es.receipts;
const PHOTO = '../backend/tests/Fixtures/Receipts/aldi.jpg';
// Reading takes a few seconds and the receipt page polls every 5 s (PD-190, PD-237).
const READING = { timeout: 60_000 };
const CANNED_LINES = ['PAN DE MOLDE E2E', 'LECHE ENTERA E2E', 'DTO LECHE E2E'];

function lines(page: Page) {
  return page.getByRole('list', { name: receipts.review.lines });
}

test('a draft receipt is read again from its photo and gets the new reading', async ({ page }) => {
  // 1. Upload the Aldi receipt and open its draft.
  await page.goto('/receipts');
  await page.getByRole('button', { name: receipts.upload.open, exact: true }).click();
  await page
    .getByLabel(receipts.upload.supermarket, { exact: true })
    .selectOption({ label: 'Aldi' });
  await page.getByLabel(receipts.upload.photo, { exact: true }).setInputFiles(PHOTO);
  await page.getByRole('button', { name: receipts.upload.submit, exact: true }).click();
  await expect(page.getByLabel(receipts.upload.photo, { exact: true })).toHaveCount(0);
  // Newest upload first: this receipt is the first pending Aldi one; its page polls until it is read.
  await page
    .getByRole('list', { name: receipts.pending.title })
    .getByRole('listitem')
    .filter({ hasText: 'Aldi' })
    .first()
    .getByRole('link', { name: /Aldi/u })
    .click();
  await expect(page.getByRole('button', { name: receipts.review.confirm })).toBeVisible(READING);

  // 2. "Volver a leer" asks first, then the receipt is read again (PD-237, PD-239).
  const panel = page.getByRole('complementary', { name: receipts.review.panel });
  await panel.getByRole('button', { name: receipts.reread.action }).click();
  await expect(panel.getByText(receipts.reread.confirmText)).toBeVisible();
  await panel.getByRole('button', { name: receipts.reread.action }).click();
  await expect(page.getByText(receipts.review.reading)).toBeVisible();
  await expect(page.getByRole('button', { name: receipts.review.confirm })).toHaveCount(0);

  // 3. The canned reading replaces the draft: its lines, its date and its total (PD-234).
  for (const text of CANNED_LINES) {
    await expect(lines(page).getByRole('listitem').filter({ hasText: text })).toBeVisible(READING);
  }
  await expect(lines(page).getByRole('listitem')).toHaveCount(CANNED_LINES.length);
  await expect(page.getByLabel(receipts.review.date, { exact: true })).toHaveValue('2026-11-23');
  await expect(page.getByLabel(receipts.review.total, { exact: true })).toHaveValue('10,00');
  await expect(page.getByText(receipts.reread.failed)).toHaveCount(0);
});
