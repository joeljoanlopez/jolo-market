import { expect, test, type Browser, type Page } from '@playwright/test';

import es from '../src/shared/i18n/locales/es.json' with { type: 'json' };
import { createActiveUser } from './support/users';

// E18.25. User A is the e2e admin (the saved session); users B and C are created for this run.
// Runs against the known catalog of backend/tests/Fixtures/e2e/catalog.sql.
test.setTimeout(180_000);

const recipes = es.recipes;
const lists = es.lists;
// Polling runs every 5 s (PD-7, PD-174); leave room for one missed tick.
const POLL = { timeout: 12_000 };

function ingredient(page: Page, name: string) {
  return page
    .getByRole('list', { name: recipes.ingredients.title })
    .getByRole('listitem')
    .filter({ hasText: name });
}

function listItem(page: Page, name: string) {
  return page
    .getByRole('list', { name: lists.page.items })
    .getByRole('checkbox', { name, exact: true });
}

function addResult(page: Page) {
  return page.getByRole('status', { name: recipes.addToList.resultLabel });
}

async function createList(page: Page, name: string): Promise<string> {
  await page.goto('/');
  await page.getByRole('button', { name: lists.create.open }).click();
  await page.getByLabel(lists.create.name, { exact: true }).fill(name);
  await page.getByRole('button', { name: lists.create.submit }).click();
  await expect(page).toHaveURL(/\/lists\/[^/]+$/);
  return new URL(page.url()).pathname;
}

async function addToList(page: Page, listName: string) {
  const select = page.getByRole('combobox', { name: recipes.addToList.list });
  await expect(select.getByRole('option', { name: listName })).toBeAttached();
  await select.selectOption({ label: listName });
  await page.getByRole('button', { name: recipes.addToList.submit }).click();
}

async function newUser(browser: Browser, adminPage: Page) {
  // browser.newContext() inherits the project's storageState: start without A's cookie.
  const context = await browser.newContext({ storageState: { cookies: [], origins: [] } });
  const username = await createActiveUser(adminPage.request, context.request);
  return { context, page: await context.newPage(), username };
}

test('a recipe is filled in, added to a list twice, shared by link and through a list', async ({
  page,
  browser,
}) => {
  const run = String(Date.now() % 1_000_000);
  const listName = `Compra recetas ${run}`;
  const recipeName = `Lentejas ${run}`;

  // 1. A creates a list, then a recipe with a free-text and a product ingredient.
  const listPath = await createList(page, listName);
  await page.goto('/');
  await page
    .getByRole('navigation', { name: es.nav.label })
    .getByRole('link', { name: es.nav.recipes })
    .click();
  await expect(page).toHaveURL('/recipes');
  await page.getByRole('button', { name: recipes.create.open }).click();
  await page.getByLabel(recipes.create.name, { exact: true }).fill(recipeName);
  await page.getByRole('button', { name: recipes.create.submit }).click();
  await expect(page).toHaveURL(/\/recipes\/[^/]+$/);
  const recipePath = new URL(page.url()).pathname;
  await expect(page.getByRole('heading', { level: 1, name: recipeName })).toBeVisible();

  const field = page.getByRole('combobox', { name: recipes.add.text });
  await field.fill('sal');
  await page.getByLabel(lists.add.quantity, { exact: true }).fill('2');
  await page.getByRole('button', { name: lists.add.submit, exact: true }).click();
  await expect(ingredient(page, 'sal')).toBeVisible();
  await field.fill('Leche entera');
  await page
    .getByRole('listbox')
    .getByRole('option', { name: /Leche entera/u })
    .first()
    .click();
  await expect(ingredient(page, 'Leche entera')).toBeVisible();

  // 2. A adds it to the list and sees the items; adding again adds nothing (PD-135).
  await addToList(page, listName);
  await expect(addResult(page)).toContainText('2 ingredientes añadidos');
  await addResult(page).getByRole('link', { name: recipes.addToList.viewList }).click();
  await expect(page).toHaveURL(listPath);
  await expect(listItem(page, 'sal')).toBeVisible();
  await expect(listItem(page, 'Leche entera')).toBeVisible();
  await page.goto(recipePath);
  await addToList(page, listName);
  await expect(addResult(page)).toContainText('0 ingredientes añadidos');
  await expect(addResult(page)).toContainText('2 ya estaban en la lista');

  // 3. B opens the share link, edits the recipe and adds it to a list of their own (PD-136, PD-137).
  const link = await page.getByLabel(recipes.share.label, { exact: true }).inputValue();
  expect(link).toMatch(/\/recipes\/join\/[A-Za-z0-9_-]{22,}$/u);
  const b = await newUser(browser, page);
  const bListName = `Cena ${run}`;
  await createList(b.page, bListName);
  await b.page.goto(link);
  await expect(b.page).toHaveURL(recipePath);
  await expect(b.page.getByRole('heading', { level: 1, name: recipeName })).toBeVisible();
  await expect(b.page.getByLabel(recipes.share.label, { exact: true })).toHaveCount(0);
  await b.page.getByRole('combobox', { name: recipes.add.text }).fill('pimienta');
  await b.page.getByRole('button', { name: lists.add.submit, exact: true }).click();
  await expect(ingredient(b.page, 'pimienta')).toBeVisible();
  await addToList(b.page, bListName);
  await expect(addResult(b.page)).toContainText('3 ingredientes añadidos');
  // A sees B's edit while the recipe is open (PD-174).
  await expect(ingredient(page, 'pimienta')).toBeVisible(POLL);

  // 4. A shares the list with C and links the recipe to it: C gets the recipe (PD-139).
  await page.goto(listPath);
  const listLink = await page.getByLabel(lists.share.label, { exact: true }).inputValue();
  const c = await newUser(browser, page);
  await c.page.goto(listLink);
  await expect(c.page).toHaveURL(listPath);
  await page.goto(recipePath);
  await page
    .getByRole('region', { name: recipes.lists.title })
    .getByRole('checkbox', { name: listName })
    .check();
  await expect(
    page
      .getByRole('region', { name: recipes.lists.title })
      .getByRole('checkbox', { name: listName }),
  ).toBeChecked();

  await c.page.goto('/recipes');
  const shared = c.page.getByRole('list', { name: recipes.book.shared });
  await expect(shared.getByRole('link', { name: recipeName })).toBeVisible();
  await expect(shared).toContainText(`en ${listName}`);
  await shared.getByRole('link', { name: recipeName }).click();
  await expect(c.page.getByRole('heading', { level: 1, name: recipeName })).toBeVisible();
  // Reached only through the list: no "Dejar de seguir", but "Duplicar" (PD-139, PD-171).
  await expect(c.page.getByRole('button', { name: recipes.actions.leave })).toHaveCount(0);
  await expect(c.page.getByRole('button', { name: recipes.actions.duplicate })).toBeVisible();

  // 5. C leaves the list and loses the recipe; it is then out of reach (PD-139, PD-136).
  await c.page.goto(listPath);
  await c.page.getByRole('button', { name: lists.actions.leave }).click();
  await expect(c.page).toHaveURL('/');
  await c.page.goto('/recipes');
  await expect(c.page.getByRole('heading', { level: 1, name: recipes.book.title })).toBeVisible();
  await expect(c.page.getByRole('link', { name: recipeName })).toHaveCount(0);
  await c.page.goto(recipePath);
  await expect(
    c.page.getByRole('heading', { level: 1, name: recipes.notFound.title }),
  ).toBeVisible();

  await b.context.close();
  await c.context.close();
});

// PD-203. "Ver todos los resultados" of a recipe opens the search, which adds straight to it.
test('a user adds an ingredient to a recipe from every result of the search', async ({ page }) => {
  const recipeName = `Desayuno ${String(Date.now() % 1_000_000)}`;
  await page.goto('/recipes');
  await page.getByRole('button', { name: recipes.create.open }).click();
  await page.getByLabel(recipes.create.name, { exact: true }).fill(recipeName);
  await page.getByRole('button', { name: recipes.create.submit }).click();
  await expect(page).toHaveURL(/\/recipes\/[^/]+$/);
  const recipePath = new URL(page.url()).pathname;

  await page.getByRole('combobox', { name: recipes.add.text }).fill('yogur');
  await page.getByRole('link', { name: lists.suggestions.seeAll }).click();
  await expect(page).toHaveURL(`/search?q=yogur&recipe=${recipePath.split('/').at(-1) ?? ''}`);
  await page.getByRole('button', { name: `Añadir Yogur natural a ${recipeName}` }).click();
  await expect(page.getByText(`Añadido a «${recipeName}».`)).toBeVisible();

  await page.getByRole('link', { name: `Volver a ${recipeName}` }).click();
  await expect(page).toHaveURL(recipePath);
  await expect(ingredient(page, 'Yogur natural')).toBeVisible();
});
