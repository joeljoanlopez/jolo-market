import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria } from '@/test/FakeAuthGateway';
import { FakeRecipes } from '@/test/FakeRecipes';
import { JOAN } from '@/test/FakeShoppingLists';
import { locationOf, renderApp } from '@/test/renderApp';

const copy = es.recipes;

function renderBook(recipes: FakeRecipes, path = '/recipes') {
  return renderApp(path, {
    auth: FakeAuthGateway.loggedInAs(maria),
    lists: recipes.lists,
    recipes,
  });
}

describe('RecipeBookContainer (/recipes)', () => {
  it('shows my recipes and the ones shared with me, by name, each linking to its page', async () => {
    const recipes = new FakeRecipes();
    recipes.seed({
      name: 'Tortilla',
      ingredients: [{ id: 'i1', quantity: 1, type: 'text', text: 'huevos' }],
    });
    recipes.seed({ name: 'arroz al horno' });
    recipes.seed({ name: 'Sopa', owner: JOAN, recipients: [recipes.currentUser] });
    renderBook(recipes);

    const mine = await screen.findByRole('list', { name: copy.book.mine });
    const mineRows = within(mine).getAllByRole('listitem');
    expect(mineRows.map((row) => within(row).getByRole('link').textContent)).toEqual([
      'arroz al horno',
      'Tortilla',
    ]);
    expect(within(mine).getByRole('link', { name: 'Tortilla' })).toHaveAttribute(
      'href',
      '/recipes/recipe-1',
    );
    expect(mineRows[1]).toHaveTextContent('1 ingrediente');
    const shared = screen.getByRole('list', { name: copy.book.shared });
    expect(within(shared).getByRole('link', { name: 'Sopa' })).toHaveAttribute(
      'href',
      '/recipes/recipe-3',
    );
    expect(shared).toHaveTextContent('De joan');
  });

  it('shows the list through which a shared recipe arrives (PD-139)', async () => {
    const recipes = new FakeRecipes();
    const list = recipes.lists.seed({ name: 'Cena', owner: JOAN, members: [recipes.currentUser] });
    recipes.seed({ name: 'Sopa', owner: JOAN, linkedListIds: [list.id] });
    renderBook(recipes);

    const shared = await screen.findByRole('list', { name: copy.book.shared });
    expect(shared).toHaveTextContent('De joan · en Cena');
  });

  it('shows an empty state whose action opens the create form (PD-158, PD-181)', async () => {
    renderBook(new FakeRecipes());

    await userEvent.click(await screen.findByRole('button', { name: copy.book.emptyAction }));

    expect(screen.getByRole('heading', { name: copy.book.emptyTitle })).toBeInTheDocument();
    expect(screen.getByRole('textbox', { name: copy.create.name })).toHaveFocus();
  });

  it('reveals the create form with "Nueva receta" and opens the new recipe (PD-181)', async () => {
    const recipes = new FakeRecipes();
    recipes.seed({ name: 'Tortilla' });
    const router = renderBook(recipes);

    expect(screen.queryByRole('textbox', { name: copy.create.name })).not.toBeInTheDocument();
    await userEvent.click(await screen.findByRole('button', { name: copy.create.open }));
    await userEvent.type(screen.getByRole('textbox', { name: copy.create.name }), ' Lentejas ');
    await userEvent.click(screen.getByRole('button', { name: copy.create.submit }));

    await waitFor(() => {
      expect(locationOf(router)).toBe('/recipes/recipe-2');
    });
    expect(recipes.recipes.get('recipe-2')?.name).toBe('Lentejas');
  });

  it('closes the create form on cancel', async () => {
    renderBook(new FakeRecipes());

    await userEvent.click(await screen.findByRole('button', { name: copy.book.emptyAction }));
    await userEvent.click(screen.getByRole('button', { name: copy.create.cancel }));

    expect(screen.queryByRole('textbox', { name: copy.create.name })).not.toBeInTheDocument();
  });

  it('refuses an empty name without calling the API (PD-132)', async () => {
    const recipes = new FakeRecipes();
    renderBook(recipes);

    await userEvent.click(await screen.findByRole('button', { name: copy.book.emptyAction }));
    await userEvent.type(screen.getByRole('textbox', { name: copy.create.name }), '   ');
    await userEvent.click(screen.getByRole('button', { name: copy.create.submit }));

    expect(await screen.findByText(copy.create.invalid)).toBeInTheDocument();
    expect(recipes.recipes.size).toBe(0);
  });

  it('says when the recipe book cannot be loaded and retries', async () => {
    const recipes = new FakeRecipes();
    recipes.seed({ name: 'Tortilla' });
    recipes.readError = new Error('offline');
    renderBook(recipes);

    const retry = await screen.findByRole('button', { name: copy.book.retry });
    expect(screen.getByText(copy.book.loadFailed)).toBeInTheDocument();
    recipes.readError = null;
    await userEvent.click(retry);

    expect(await screen.findByRole('link', { name: 'Tortilla' })).toBeInTheDocument();
  });
});
