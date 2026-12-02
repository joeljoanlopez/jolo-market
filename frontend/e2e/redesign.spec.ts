import { expect, test, type Page } from '@playwright/test';

import { formatPrice } from '../src/features/catalog/domain/format';
import es from '../src/shared/i18n/locales/es.json' with { type: 'json' };
import { createActiveUser } from './support/users';

// E22.23 (PD-155, PD-159, PD-161). Tagged `@mobile`, so they also run in the phone project; the
// desktop project runs them too. Runs against the known catalog of
// backend/tests/Fixtures/e2e/catalog.sql.
test.setTimeout(90_000);

const lists = es.lists;

/** The navigation that is visible: the bottom bar on a phone, the top bar on a desktop. */
function mainNav(page: Page) {
  return page.getByRole('navigation', { name: es.nav.label });
}

function userMenuButton(page: Page) {
  return page.getByRole('banner').getByRole('button', { name: es.auth.userMenu.open });
}

function listItem(page: Page, name: string) {
  return page
    .getByRole('list', { name: lists.page.items })
    .getByRole('checkbox', { name, exact: true });
}

/** Creates a list from the home page and opens it. */
async function createList(page: Page, prefix: string) {
  const name = `${prefix} ${String(Date.now() % 1_000_000)}`;
  await page.goto('/');
  await page.getByRole('button', { name: lists.create.open }).click();
  await page.getByLabel(lists.create.name, { exact: true }).fill(name);
  await page.getByRole('button', { name: lists.create.submit }).click();
  await expect(page).toHaveURL(/\/lists\/[^/]+$/);
  await expect(page.getByRole('heading', { level: 1, name })).toBeVisible();
  return name;
}

/** The pending total: it is in the side panel on a desktop and in a bar that opens on a phone. */
async function expectPendingTotal(page: Page, cents: number) {
  const totals = page.getByRole('region', { name: lists.totals.title });
  await expect(totals).toContainText(formatPrice(cents).replace(/\s/gu, ' '));
}

test(
  'a user moves between Listas, Buscar and Perfil with the navigation',
  { tag: '@mobile' },
  async ({ page }) => {
    await page.goto('/');
    await expect(mainNav(page).getByRole('link', { name: es.nav.lists })).toHaveAttribute(
      'aria-current',
      'page',
    );

    await mainNav(page).getByRole('link', { name: es.nav.search }).click();
    await expect(page).toHaveURL('/search');
    await expect(mainNav(page).getByRole('link', { name: es.nav.search })).toHaveAttribute(
      'aria-current',
      'page',
    );

    await mainNav(page).getByRole('link', { name: es.nav.profile }).click();
    await expect(page).toHaveURL('/profile');
    await expect(
      page.getByRole('heading', { level: 1, name: es.auth.profile.title }),
    ).toBeVisible();
    await expect(mainNav(page).getByRole('link', { name: es.nav.profile })).toHaveAttribute(
      'aria-current',
      'page',
    );

    await mainNav(page).getByRole('link', { name: es.nav.lists }).click();
    await expect(page).toHaveURL('/');
  },
);

test(
  'a user opens the user menu, changes the theme and logs out',
  { tag: '@mobile' },
  async ({ browser, page }) => {
    // A throw-away user: logging out ends its session, and the shared one must stay valid.
    const context = await browser.newContext({
      storageState: { cookies: [], origins: [] },
    });
    await createActiveUser(page.request, context.request);
    const userPage = await context.newPage();
    await userPage.emulateMedia({ colorScheme: 'light' });
    await userPage.goto('/');
    await expect(userPage.getByRole('heading', { level: 1, name: es.home.title })).toBeVisible();

    await userMenuButton(userPage).click();
    await userPage
      .getByRole('radiogroup', { name: es.theme.label })
      .getByLabel(es.theme.options.dark)
      .check();
    await expect(userPage.locator('html')).toHaveAttribute('data-theme', 'dark');

    await userPage.getByRole('button', { name: es.auth.userMenu.logOut }).click();
    await expect(userPage).toHaveURL(/\/login/);
    await expect(
      userPage.getByRole('heading', { level: 1, name: es.auth.login.title }),
    ).toBeVisible();
    await expect(mainNav(userPage)).toHaveCount(0);

    await context.close();
  },
);

test(
  'a user creates a list, adds a product, checks it and sees the pending total drop',
  {
    tag: '@mobile',
  },
  async ({ page }) => {
    await createList(page, 'Móvil e2e');

    const field = page.getByRole('combobox', { name: lists.add.text });
    await field.fill('leche');
    await page
      .getByRole('listbox', { name: lists.suggestions.label })
      .getByRole('option')
      .filter({ has: page.getByText('Leche entera', { exact: true }) })
      .click();
    await expect(listItem(page, 'Leche entera')).toBeVisible();
    await expectPendingTotal(page, 89);

    await listItem(page, 'Leche entera').click();
    await expect(page.getByRole('button', { name: /^Comprado \(1\)$/u })).toBeVisible();
    await expectPendingTotal(page, 0);
  },
);

test(
  'a user changes the section of an item and removes it from the row menu',
  {
    tag: '@mobile',
  },
  async ({ page }) => {
    await createList(page, 'Menú e2e');
    await page.getByLabel(lists.add.text, { exact: true }).fill('servilletas');
    await page.getByRole('button', { name: lists.add.submit, exact: true }).click();
    await expect(listItem(page, 'servilletas')).toBeVisible();

    const menuButton = page.getByRole('button', {
      name: lists.item.menu.replace('{{name}}', 'servilletas'),
    });
    await menuButton.click();
    await page.getByRole('menuitem', { name: lists.item.changeSection }).click();
    await page.getByRole('menuitemradio', { name: lists.sections.household }).click();
    await expect(
      page.getByRole('heading', { level: 2, name: new RegExp(lists.sections.household, 'u') }),
    ).toBeVisible();

    // Escape closes the menu and gives the focus back to its button (PD-159).
    await menuButton.click();
    await page.keyboard.press('Escape');
    await expect(menuButton).toBeFocused();

    await menuButton.click();
    await page.getByRole('menuitem', { name: lists.item.removeFromList }).click();
    await expect(listItem(page, 'servilletas')).toHaveCount(0);
  },
);

test('a user searches a product and adds it to a list', { tag: '@mobile' }, async ({ page }) => {
  const listName = await createList(page, 'Búsqueda e2e');

  await mainNav(page).getByRole('link', { name: es.nav.search }).click();
  await page.getByRole('searchbox', { name: es.catalog.search.label }).fill('yogur');
  await page.keyboard.press('Enter');
  await expect(page).toHaveURL(/\/search\?q=yogur/);

  const results = page.getByRole('list', { name: es.catalog.search.results });
  await expect(results.getByRole('heading', { name: 'Yogur natural', exact: true })).toBeVisible();
  await results
    .getByRole('button', {
      name: lists.addToList.openLabel.replace('{{name}}', 'Yogur natural'),
    })
    .click();
  await page.getByLabel(lists.addToList.list, { exact: true }).selectOption({ label: listName });
  await page.getByRole('button', { name: lists.addToList.submit, exact: true }).click();
  await expect(page.getByText(lists.addToList.added.replace('{{name}}', listName))).toBeVisible();
});
