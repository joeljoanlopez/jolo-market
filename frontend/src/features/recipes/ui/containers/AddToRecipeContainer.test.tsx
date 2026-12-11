import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import { aProduct } from '@/features/catalog/ui/components/testProduct';
import { ServerError } from '@/shared/http/errors';
import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria } from '@/test/FakeAuthGateway';
import { FakeProductCatalog } from '@/test/FakeProductCatalog';
import { FakeRecipes } from '@/test/FakeRecipes';
import { JOAN, MILK } from '@/test/FakeShoppingLists';
import { locationOf, renderApp } from '@/test/renderApp';

const copy = es.recipes.search;

function renderSearch(recipes: FakeRecipes, path: string) {
  const catalog = new FakeProductCatalog();
  catalog.respond = () =>
    Promise.resolve({
      items: [aProduct({ id: MILK.id, name: 'Leche entera' })],
      page: 1,
      perPage: 20,
      total: 1,
      cheapestUnitPriceCents: {},
      approximate: false,
    });
  return renderApp(path, {
    auth: FakeAuthGateway.loggedInAs(maria),
    catalog,
    lists: recipes.lists,
    recipes,
  });
}

describe('Search results with a recipe (PD-203)', () => {
  it('adds a result straight to the recipe, with a quantity of 1', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ name: 'Lentejas' });
    renderSearch(recipes, `/search?q=leche&recipe=${recipe.id}`);

    await userEvent.click(
      await screen.findByRole('button', { name: 'Añadir Leche entera a Lentejas' }),
    );

    expect(await screen.findByText('Añadido a «Lentejas».')).toBeVisible();
    expect(recipe.ingredients).toMatchObject([
      { type: 'product', productId: MILK.id, quantity: 1 },
    ]);
  });

  it('keeps the "add to a list" picker next to it', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ name: 'Lentejas' });
    renderSearch(recipes, `/search?q=leche&recipe=${recipe.id}`);

    expect(
      await screen.findByRole('button', { name: 'Añadir Leche entera a Lentejas' }),
    ).toBeVisible();
    expect(screen.getByRole('button', { name: 'Añadir Leche entera a una lista' })).toBeVisible();
  });

  it('offers both the recipe and the list of the search, each with its way back', async () => {
    const recipes = new FakeRecipes();
    const list = recipes.lists.seed({ name: 'Compra' });
    const recipe = recipes.seed({ name: 'Lentejas' });
    renderSearch(recipes, `/search?q=leche&list=${list.id}&recipe=${recipe.id}`);

    expect(
      await screen.findByRole('button', { name: 'Añadir Leche entera a Lentejas' }),
    ).toBeVisible();
    expect(screen.getByRole('button', { name: 'Añadir Leche entera a Compra' })).toBeVisible();
    expect(await screen.findByRole('link', { name: 'Volver a Compra' })).toHaveAttribute(
      'href',
      `/lists/${list.id}`,
    );
    expect(screen.getByRole('link', { name: 'Volver a Lentejas' })).toHaveAttribute(
      'href',
      `/recipes/${recipe.id}?list=${list.id}`,
    );
  });

  it('goes back to the recipe', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ name: 'Lentejas' });
    const router = renderSearch(recipes, `/search?q=leche&recipe=${recipe.id}`);

    await userEvent.click(await screen.findByRole('link', { name: 'Volver a Lentejas' }));

    expect(locationOf(router)).toBe(`/recipes/${recipe.id}`);
  });

  it('says so when the product cannot be added', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ name: 'Lentejas' });
    renderSearch(recipes, `/search?q=leche&recipe=${recipe.id}`);
    const button = await screen.findByRole('button', { name: 'Añadir Leche entera a Lentejas' });
    recipes.changeError = new ServerError({
      type: 'about:blank',
      title: 'Internal Server Error',
      status: 500,
    });

    await userEvent.click(button);

    expect(await screen.findByText(copy.failed)).toBeVisible();
  });

  it('ignores a recipe the user cannot reach', async () => {
    const recipes = new FakeRecipes();
    const other = recipes.seed({ name: 'Ajena', owner: JOAN });
    renderSearch(recipes, `/search?q=leche&recipe=${other.id}`);

    expect(
      await screen.findByRole('button', { name: 'Añadir Leche entera a una lista' }),
    ).toBeVisible();
    expect(screen.queryByRole('button', { name: /Ajena/u })).toBeNull();
    expect(screen.queryByRole('link', { name: 'Volver a Ajena' })).toBeNull();
  });
});
