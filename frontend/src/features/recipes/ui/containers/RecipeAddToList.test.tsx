import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria } from '@/test/FakeAuthGateway';
import { FakeRecipes } from '@/test/FakeRecipes';
import { JOAN, MILK } from '@/test/FakeShoppingLists';
import { FakeViewport } from '@/test/FakeViewport';
import { renderApp } from '@/test/renderApp';

const copy = es.recipes.addToList;

function renderAt(recipes: FakeRecipes, path: string) {
  return renderApp(path, {
    auth: FakeAuthGateway.loggedInAs(maria),
    lists: recipes.lists,
    recipes,
    viewport: new FakeViewport(true),
  });
}

function listSelect() {
  return screen.findByRole('combobox', { name: copy.list });
}

async function chooseList(name: string) {
  const select = await listSelect();
  await within(select).findByRole('option', { name });
  await userEvent.selectOptions(select, name);
}

function breadcrumbBack() {
  const breadcrumb = screen.getByRole('navigation', { name: es.recipes.page.breadcrumb });
  return within(breadcrumb).getByRole('link', { name: es.recipes.book.title });
}

describe('RecipePageContainer: add to a list (E18.22)', () => {
  it('starts without a list chosen and its button disabled (PD-180)', async () => {
    const recipes = new FakeRecipes();
    recipes.lists.seed({ name: 'Compra semanal' });
    const recipe = recipes.seed();
    renderAt(recipes, `/recipes/${recipe.id}`);

    const select = await listSelect();
    expect(select).toHaveValue('');
    expect(within(select).getByRole('option', { name: copy.choose })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: copy.submit })).toBeDisabled();
  });

  it('offers the lists the user owns or has joined', async () => {
    const recipes = new FakeRecipes();
    recipes.lists.seed({ name: 'Compra semanal' });
    recipes.lists.seed({ name: 'Cena', owner: JOAN, members: [recipes.currentUser] });
    recipes.lists.seed({ name: 'De otro', owner: JOAN });
    const recipe = recipes.seed();
    renderAt(recipes, `/recipes/${recipe.id}`);

    const select = await listSelect();
    await waitFor(() => {
      expect(
        within(select)
          .getAllByRole('option')
          .map((option) => option.textContent),
      ).toEqual([copy.choose, 'Compra semanal', 'Cena']);
    });
  });

  it('adds the ingredients, says how many were added and skipped per reason, and links to the list (PD-135, PD-180)', async () => {
    const recipes = new FakeRecipes();
    recipes.lists.products.set('gone', { ...MILK, id: 'gone', name: 'Yogur', available: false });
    const list = recipes.lists.seed({
      name: 'Compra semanal',
      items: [
        {
          id: 'item-salt',
          position: 0,
          quantity: 1,
          checked: false,
          type: 'text',
          text: 'Sal',
          section: 'other',
          sectionOverride: null,
        },
      ],
    });
    const recipe = recipes.seed({
      ingredients: [
        { id: 'i1', quantity: 1, type: 'text', text: 'sal' },
        { id: 'i2', quantity: 2, type: 'product', productId: MILK.id },
        { id: 'i3', quantity: 3, type: 'text', text: 'agua' },
        { id: 'i4', quantity: 1, type: 'product', productId: 'gone' },
      ],
    });
    renderAt(recipes, `/recipes/${recipe.id}`);
    const user = userEvent.setup();

    await chooseList('Compra semanal');
    await user.click(screen.getByRole('button', { name: copy.submit }));

    const result = await screen.findByRole('status', { name: copy.resultLabel });
    expect(result).toHaveTextContent('2 ingredientes añadidos a «Compra semanal»');
    expect(result).toHaveTextContent('1 ya estaba en la lista');
    expect(result).toHaveTextContent('1 no disponible');
    expect(within(result).getByRole('link', { name: copy.viewList })).toHaveAttribute(
      'href',
      `/lists/${list.id}`,
    );
    expect(list.items.map((item) => (item.type === 'text' ? item.text : item.product.id))).toEqual([
      'Sal',
      MILK.id,
      'agua',
    ]);
  });

  it('adds nothing the second time (PD-135)', async () => {
    const recipes = new FakeRecipes();
    const list = recipes.lists.seed({ name: 'Compra semanal' });
    const recipe = recipes.seed({
      ingredients: [{ id: 'i1', quantity: 1, type: 'text', text: 'sal' }],
    });
    renderAt(recipes, `/recipes/${recipe.id}`);
    const user = userEvent.setup();

    await chooseList('Compra semanal');
    await user.click(screen.getByRole('button', { name: copy.submit }));
    await screen.findByText(/1 ingrediente añadido/u);
    await user.click(screen.getByRole('button', { name: copy.submit }));

    const result = await screen.findByRole('status', { name: copy.resultLabel });
    await waitFor(() => {
      expect(result).toHaveTextContent('0 ingredientes añadidos');
    });
    expect(result).toHaveTextContent('1 ya estaba en la lista');
    expect(list.items).toHaveLength(1);
  });

  it('says when the ingredients could not be added', async () => {
    const recipes = new FakeRecipes();
    recipes.lists.seed({ name: 'Compra semanal' });
    const recipe = recipes.seed();
    renderAt(recipes, `/recipes/${recipe.id}`);
    const user = userEvent.setup();

    await chooseList('Compra semanal');
    recipes.changeError = new Error('offline');
    await user.click(screen.getByRole('button', { name: copy.submit }));

    expect(await screen.findByText(copy.failed)).toBeVisible();
  });

  it('chooses the list of ?list= (PD-138)', async () => {
    const recipes = new FakeRecipes();
    recipes.lists.seed({ name: 'Compra semanal' });
    const cena = recipes.lists.seed({ name: 'Cena' });
    const recipe = recipes.seed();
    renderAt(recipes, `/recipes/${recipe.id}?list=${cena.id}`);

    await waitFor(async () => {
      expect(await listSelect()).toHaveValue(cena.id);
    });
    expect(screen.getByRole('button', { name: copy.submit })).toBeEnabled();
    expect(breadcrumbBack()).toHaveAttribute('href', `/recipes?list=${cena.id}`);
  });

  it('ignores a ?list= the user cannot add to (PD-82)', async () => {
    const recipes = new FakeRecipes();
    recipes.lists.seed({ name: 'Compra semanal' });
    const foreign = recipes.lists.seed({ name: 'De otro', owner: JOAN });
    const recipe = recipes.seed();
    renderAt(recipes, `/recipes/${recipe.id}?list=${foreign.id}`);

    const select = await listSelect();
    await within(select).findByRole('option', { name: 'Compra semanal' });
    expect(select).toHaveValue('');
    expect(breadcrumbBack()).toHaveAttribute('href', '/recipes');
  });
});

describe('RecipeBookContainer: ?list= (E18.22)', () => {
  it('puts the recipes linked to the list first in each group and keeps the list in the links (PD-178)', async () => {
    const recipes = new FakeRecipes();
    const list = recipes.lists.seed({ name: 'Cena', owner: JOAN, members: [recipes.currentUser] });
    recipes.seed({ name: 'Arroz' });
    recipes.seed({ name: 'Tortilla', linkedListIds: [list.id] });
    recipes.seed({ name: 'Crema', owner: JOAN, recipients: [recipes.currentUser] });
    recipes.seed({ name: 'Sopa', owner: JOAN, linkedListIds: [list.id] });
    renderAt(recipes, `/recipes?list=${list.id}`);

    const mine = await screen.findByRole('list', { name: es.recipes.book.mine });
    await waitFor(() => {
      expect(
        within(mine)
          .getAllByRole('link')
          .map((link) => link.textContent),
      ).toEqual(['Tortilla', 'Arroz']);
    });
    const shared = screen.getByRole('list', { name: es.recipes.book.shared });
    expect(
      within(shared)
        .getAllByRole('link')
        .map((link) => link.textContent),
    ).toEqual(['Sopa', 'Crema']);
    expect(within(mine).getByRole('link', { name: 'Arroz' })).toHaveAttribute(
      'href',
      `/recipes/recipe-1?list=${list.id}`,
    );
  });

  it('ignores a ?list= the user cannot reach (PD-82)', async () => {
    const recipes = new FakeRecipes();
    const foreign = recipes.lists.seed({ name: 'De otro', owner: JOAN });
    recipes.seed({ name: 'Arroz' });
    renderAt(recipes, `/recipes?list=${foreign.id}`);

    expect(await screen.findByRole('link', { name: 'Arroz' })).toHaveAttribute(
      'href',
      '/recipes/recipe-1',
    );
  });
});
