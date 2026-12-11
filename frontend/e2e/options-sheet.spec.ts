import { expect, test, type Locator, type Page } from '@playwright/test';

import es from '../src/shared/i18n/locales/es.json' with { type: 'json' };
import { createActiveUser } from './support/users';

// E26.5 (PD-219 to PD-221). Tagged `@mobile`, so it runs in the phone project, where the side
// panels open from the header's "⋯" sheet; the desktop project runs it too, against the side
// panels on the right. The stack reads receipts with the OCR (no AI is configured, PD-113). It runs
// as a throw-away user, so its upload never becomes the newest receipt of another journey.
test.setTimeout(180_000);

const lists = es.lists;
const recipes = es.recipes;
const receipts = es.receipts;
const PHOTO = '../backend/tests/Fixtures/Receipts/mercadona.jpg';
// Reading takes a few seconds and the receipts poll every 5 s (PD-190).
const READING = { timeout: 60_000 };

function optionsSheet(page: Page) {
  return page.getByRole('dialog', { name: es.optionsSheet.label });
}

/** The side panel of the page: the "⋯" sheet on a phone, the panel on the right on a PC. */
async function openPanel(page: Page, isMobile: boolean, desktopPanel: string): Promise<Locator> {
  if (!isMobile) {
    await expect(page.getByRole('button', { name: es.optionsSheet.label })).toHaveCount(0);
    return page.getByRole('complementary', { name: desktopPanel });
  }
  await page.getByRole('button', { name: es.optionsSheet.label }).click();
  await expect(optionsSheet(page)).toBeVisible();
  return optionsSheet(page);
}

async function createList(page: Page, name: string): Promise<string> {
  await page.goto('/');
  await page.getByRole('button', { name: lists.create.open }).click();
  await page.getByLabel(lists.create.name, { exact: true }).fill(name);
  await page.getByRole('button', { name: lists.create.submit }).click();
  await expect(page).toHaveURL(/\/lists\/[^/]+$/);
  return new URL(page.url()).pathname;
}

test(
  'a user reaches the side panels of a recipe, a list and a receipt from the "⋯" sheet',
  { tag: '@mobile' },
  async ({ page: adminPage, browser, isMobile }) => {
    // browser.newContext() inherits the project's device and storageState: start without A's cookie.
    const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
    await createActiveUser(adminPage.request, context.request);
    const page = await context.newPage();
    const run = String(Date.now() % 1_000_000);
    const listName = `Opciones e2e ${run}`;
    const listPath = await createList(page, listName);
    const listId = listPath.split('/').at(-1) ?? '';

    // 1. A recipe with one ingredient, added to the list from its sheet (PD-180, PD-220).
    await page.goto('/recipes');
    await page.getByRole('button', { name: recipes.create.open }).click();
    await page.getByLabel(recipes.create.name, { exact: true }).fill(`Sopa ${run}`);
    await page.getByRole('button', { name: recipes.create.submit }).click();
    await expect(page).toHaveURL(/\/recipes\/[^/]+$/);
    await page.getByRole('combobox', { name: recipes.add.text }).fill('sal');
    await page.getByRole('button', { name: lists.add.submit, exact: true }).click();
    await expect(
      page.getByRole('list', { name: recipes.ingredients.title }).getByText('sal'),
    ).toBeVisible();

    const recipePanel = await openPanel(page, isMobile, recipes.page.panel);
    const select = recipePanel.getByRole('combobox', { name: recipes.addToList.list });
    await expect(select.getByRole('option', { name: listName })).toBeAttached();
    await select.selectOption({ label: listName });
    await recipePanel.getByRole('button', { name: recipes.addToList.submit }).click();
    const result = recipePanel.getByRole('status', { name: recipes.addToList.resultLabel });
    await expect(result).toContainText('1 ingrediente añadido');
    await result.getByRole('link', { name: recipes.addToList.viewList }).click();
    await expect(page).toHaveURL(listPath);
    await expect(optionsSheet(page)).toHaveCount(0);
    await expect(
      page.getByRole('list', { name: lists.page.items }).getByRole('checkbox', { name: 'sal' }),
    ).toBeVisible();

    // 2. The list's receipts, from its sheet (PD-189, PD-220).
    const listPanel = await openPanel(page, isMobile, lists.page.panel);
    await listPanel.getByRole('link', { name: lists.page.receipts }).click();
    await expect(page).toHaveURL(`/receipts?list=${listId}`);
    await expect(optionsSheet(page)).toHaveCount(0);

    // 3. A receipt, linked to the list from its sheet, which stays open (PD-220). It is uploaded
    // from all the receipts: an upload from `?list=` would be linked already (PD-189).
    await page.goto('/receipts');
    await page.getByRole('button', { name: receipts.upload.open, exact: true }).click();
    await page
      .getByLabel(receipts.upload.supermarket, { exact: true })
      .selectOption({ label: 'Mercadona' });
    await page.getByLabel(receipts.upload.photo, { exact: true }).setInputFiles(PHOTO);
    await page.getByRole('button', { name: receipts.upload.submit, exact: true }).click();
    const newest = page
      .getByRole('list', { name: receipts.pending.title })
      .getByRole('listitem')
      .first();
    await expect(newest.getByText(receipts.pending.draft)).toBeVisible(READING);
    await newest.getByRole('link', { name: /Mercadona/u }).click();
    await expect(page.getByRole('list', { name: receipts.review.lines })).toBeVisible();

    const receiptPanel = await openPanel(page, isMobile, receipts.review.panel);
    const toggle = receiptPanel
      .getByRole('region', { name: receipts.lists.title })
      .getByRole('checkbox', { name: listName });
    await toggle.click();
    await expect(toggle).toBeChecked();
    if (isMobile) {
      await expect(optionsSheet(page)).toBeVisible();
      await page.keyboard.press('Escape');
      await expect(optionsSheet(page)).toHaveCount(0);
      await expect(page.getByRole('button', { name: es.optionsSheet.label })).toBeFocused();
    }
    await context.close();
  },
);
