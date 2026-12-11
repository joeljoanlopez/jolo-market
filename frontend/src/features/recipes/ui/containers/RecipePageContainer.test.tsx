import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';

import { formatPrice } from '@/features/catalog/domain/format';
import type { Product } from '@/features/catalog/domain/product';
import { aProduct, asShown } from '@/features/catalog/ui/components/testProduct';
import { LIST_REFRESH_INTERVAL_MS } from '@/features/shopping-list/application/useShoppingList';
import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria } from '@/test/FakeAuthGateway';
import { FakeProductCatalog } from '@/test/FakeProductCatalog';
import { FakeRecipes, type StoredIngredient } from '@/test/FakeRecipes';
import { JOAN, MILK } from '@/test/FakeShoppingLists';
import { FakeViewport } from '@/test/FakeViewport';
import { locationOf, renderApp } from '@/test/renderApp';

const copy = es.recipes;

function renderRecipe(
  recipes: FakeRecipes,
  recipeId: string,
  catalog: FakeProductCatalog = new FakeProductCatalog(),
) {
  return renderApp(`/recipes/${recipeId}`, {
    auth: FakeAuthGateway.loggedInAs(maria),
    lists: recipes.lists,
    recipes,
    catalog,
  });
}

function text(id: string, value: string, quantity = 1): StoredIngredient {
  return { id, quantity, type: 'text', text: value };
}

async function ingredientList() {
  return screen.findByRole('list', { name: copy.ingredients.title });
}

async function rowOf(name: string): Promise<HTMLElement> {
  const list = await ingredientList();
  const row = within(list)
    .getAllByRole('listitem')
    .find((item) => item.textContent.includes(name));
  if (row === undefined) {
    throw new Error(`No ingredient ${name}`);
  }
  return row;
}

afterEach(() => {
  vi.useRealTimers();
});

describe('RecipePageContainer (/recipes/:id)', () => {
  it('shows the name, the owner and the ingredients with their quantities', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({
      name: 'Lentejas',
      ingredients: [
        text('i1', 'sal', 2),
        { id: 'i2', quantity: 1, type: 'product', productId: MILK.id },
      ],
    });
    renderRecipe(recipes, recipe.id);

    expect(await screen.findByRole('heading', { level: 1, name: 'Lentejas' })).toBeVisible();
    expect(screen.getByText('Receta de maria')).toBeVisible();
    const salt = await rowOf('sal');
    expect(salt).toHaveTextContent('2');
    const milk = await rowOf('Leche entera');
    expect(milk).toHaveTextContent('Hacendado · Mercadona');
    expect(asShown(milk.textContent)).toContain(asShown(formatPrice(125)));
  });

  it('flags a product that is no longer available, and names one the catalog forgot (PD-22)', async () => {
    const recipes = new FakeRecipes();
    recipes.lists.products.set('gone', { ...MILK, id: 'gone', name: 'Yogur', available: false });
    const recipe = recipes.seed({
      ingredients: [
        { id: 'i1', quantity: 1, type: 'product', productId: 'gone' },
        { id: 'i2', quantity: 1, type: 'product', productId: 'forgotten' },
      ],
    });
    renderRecipe(recipes, recipe.id);

    expect(await rowOf('Yogur')).toHaveTextContent(copy.ingredients.unavailable);
    expect(await rowOf(copy.ingredients.unknownProduct)).toHaveTextContent(
      copy.ingredients.unavailable,
    );
  });

  it('changes a quantity one step at a time with the stepper (PD-175)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ ingredients: [text('i1', 'sal', 1)] });
    renderRecipe(recipes, recipe.id);

    const row = await rowOf('sal');
    expect(within(row).getByRole('button', { name: 'Menos sal' })).toBeDisabled();
    await userEvent.click(within(row).getByRole('button', { name: 'Más sal' }));

    await waitFor(() => {
      expect(recipe.ingredients[0]?.quantity).toBe(2);
    });
    await waitFor(async () => {
      expect(within(await rowOf('sal')).getByRole('button', { name: 'Menos sal' })).toBeEnabled();
    });
    await userEvent.click(within(await rowOf('sal')).getByRole('button', { name: 'Menos sal' }));
    await waitFor(() => {
      expect(recipe.ingredients[0]?.quantity).toBe(1);
    });
  });

  it('cannot go above 99 (PD-133, PD-175)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ ingredients: [text('i1', 'sal', 99)] });
    renderRecipe(recipes, recipe.id);

    expect(within(await rowOf('sal')).getByRole('button', { name: 'Más sal' })).toBeDisabled();
  });

  it('removes an ingredient', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ ingredients: [text('i1', 'sal'), text('i2', 'agua')] });
    renderRecipe(recipes, recipe.id);

    await userEvent.click(within(await rowOf('sal')).getByRole('button', { name: 'Quitar sal' }));

    await waitFor(async () => {
      expect(within(await ingredientList()).getAllByRole('listitem')).toHaveLength(1);
    });
    expect(recipe.ingredients.map((ingredient) => ingredient.id)).toEqual(['i2']);
  });

  it('adds a free-text ingredient with a quantity', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed();
    renderRecipe(recipes, recipe.id);
    const user = userEvent.setup();

    await user.type(await screen.findByRole('combobox', { name: copy.add.text }), 'pimentón');
    await user.clear(screen.getByLabelText(es.lists.add.quantity));
    await user.type(screen.getByLabelText(es.lists.add.quantity), '3');
    await user.click(screen.getByRole('button', { name: es.lists.add.submit }));

    expect(await rowOf('pimentón')).toHaveTextContent('3');
    expect(screen.getByRole('combobox', { name: copy.add.text })).toHaveValue('');
  });

  it('adds a product from the suggestions (PD-133)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed();
    const milk: Product = aProduct({ id: MILK.id, name: 'Leche entera', brand: 'Hacendado' });
    const catalog = new FakeProductCatalog();
    catalog.respond = () =>
      Promise.resolve({
        items: [milk],
        page: 1,
        perPage: 20,
        total: 1,
        cheapestUnitPriceCents: {},
        approximate: false,
      });
    renderRecipe(recipes, recipe.id, catalog);
    const user = userEvent.setup();

    await user.type(await screen.findByRole('combobox', { name: copy.add.text }), 'leche');
    const listbox = await screen.findByRole('listbox');
    await user.click(await within(listbox).findByRole('option', { name: /Leche entera/u }));

    expect(await rowOf('Leche entera')).toBeVisible();
    expect(recipe.ingredients).toMatchObject([{ type: 'product', productId: MILK.id }]);
  });

  it('links its suggestions to every result, remembering the recipe (PD-203)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed();
    renderRecipe(recipes, recipe.id);

    await userEvent.type(await screen.findByRole('combobox', { name: copy.add.text }), ' leche ');

    expect(await screen.findByRole('link', { name: es.lists.suggestions.seeAll })).toHaveAttribute(
      'href',
      `/search?q=leche&recipe=${recipe.id}`,
    );
  });

  it('keeps the chosen list in the link to every result (PD-203)', async () => {
    const recipes = new FakeRecipes();
    const list = recipes.lists.seed({ name: 'Compra' });
    const recipe = recipes.seed();
    renderApp(`/recipes/${recipe.id}?list=${list.id}`, {
      auth: FakeAuthGateway.loggedInAs(maria),
      lists: recipes.lists,
      recipes,
    });

    await userEvent.type(await screen.findByRole('combobox', { name: copy.add.text }), 'leche');

    expect(await screen.findByRole('link', { name: es.lists.suggestions.seeAll })).toHaveAttribute(
      'href',
      `/search?q=leche&list=${list.id}&recipe=${recipe.id}`,
    );
  });

  it('says when an ingredient cannot be added', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed();
    renderRecipe(recipes, recipe.id);
    const user = userEvent.setup();

    await user.type(await screen.findByRole('combobox', { name: copy.add.text }), 'sal');
    recipes.changeError = new Error('offline');
    await user.click(screen.getByRole('button', { name: es.lists.add.submit }));

    expect(await screen.findByText(copy.add.failed)).toBeVisible();
    expect(screen.getByRole('combobox', { name: copy.add.text })).toHaveValue('sal');
  });

  it('replaces the add form with a notice at 50 ingredients (PD-132)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({
      ingredients: Array.from({ length: 50 }, (_, index) =>
        text(`i${String(index)}`, `x${String(index)}`),
      ),
    });
    renderRecipe(recipes, recipe.id);

    expect(await screen.findByText(copy.add.full)).toBeVisible();
    expect(screen.queryByRole('combobox', { name: copy.add.text })).toBeNull();
  });

  it('renames the recipe with an inline form (PD-176)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ name: 'Lentejas' });
    renderRecipe(recipes, recipe.id);
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: copy.rename.open }));
    const field = screen.getByRole('textbox', { name: copy.rename.name });
    expect(field).toHaveValue('Lentejas');
    expect(field).toHaveFocus();
    await user.clear(field);
    await user.type(field, 'Lentejas con chorizo');
    await user.click(screen.getByRole('button', { name: copy.rename.save }));

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Lentejas con chorizo' }),
    ).toBeVisible();
    expect(recipe.name).toBe('Lentejas con chorizo');
    expect(screen.queryByRole('textbox', { name: copy.rename.name })).toBeNull();
  });

  it('keeps the name when the rename is cancelled or invalid (PD-132)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ name: 'Lentejas' });
    renderRecipe(recipes, recipe.id);
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: copy.rename.open }));
    await user.clear(screen.getByRole('textbox', { name: copy.rename.name }));
    await user.click(screen.getByRole('button', { name: copy.rename.save }));
    expect(await screen.findByText(copy.rename.invalid)).toBeVisible();
    await user.click(screen.getByRole('button', { name: copy.rename.cancel }));

    expect(screen.getByRole('heading', { level: 1, name: 'Lentejas' })).toBeVisible();
    expect(recipe.name).toBe('Lentejas');
  });

  it('lets a recipient edit the recipe too (PD-137)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ owner: JOAN, recipients: [recipes.currentUser] });
    renderRecipe(recipes, recipe.id);

    expect(await screen.findByText('Receta de joan')).toBeVisible();
    expect(screen.getByRole('button', { name: copy.rename.open })).toBeVisible();
    expect(screen.getByRole('combobox', { name: copy.add.text })).toBeVisible();
  });

  it('shows the changes of others after the next poll, sending its ETag (PD-174)', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true });
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ name: 'Lentejas' });
    renderRecipe(recipes, recipe.id);
    await screen.findByRole('heading', { level: 1, name: 'Lentejas' });

    await act(() => vi.advanceTimersByTimeAsync(LIST_REFRESH_INTERVAL_MS));
    expect(recipes.reads.at(-1)).toEqual({ recipeId: recipe.id, etag: '"1"' });
    recipes.renameAsSomeoneElse(recipe.id, 'Lentejas de la abuela');
    await act(() => vi.advanceTimersByTimeAsync(LIST_REFRESH_INTERVAL_MS));

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Lentejas de la abuela' }),
    ).toBeVisible();
  });

  it('shows "recipe not found" to someone who cannot reach it (PD-136)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ owner: JOAN });
    renderRecipe(recipes, recipe.id);

    expect(
      await screen.findByRole('heading', { level: 1, name: copy.notFound.title }),
    ).toBeVisible();
    expect(screen.getByRole('link', { name: copy.notFound.back })).toHaveAttribute(
      'href',
      '/recipes',
    );
  });
});

describe('RecipePageContainer: options sheet on a phone (E26.3)', () => {
  function renderOn(recipes: FakeRecipes, recipeId: string, desktop: boolean) {
    return renderApp(`/recipes/${recipeId}`, {
      auth: FakeAuthGateway.loggedInAs(maria),
      lists: recipes.lists,
      recipes,
      viewport: new FakeViewport(desktop),
    });
  }

  const optionsButton = () => screen.findByRole('button', { name: es.optionsSheet.label });
  const sheet = () => screen.getByRole('dialog', { name: es.optionsSheet.label });

  it('keeps the side panel on a PC, without "⋯" (PD-219)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed();
    renderOn(recipes, recipe.id, true);

    const panel = await screen.findByRole('complementary', { name: copy.page.panel });
    expect(within(panel).getByRole('combobox', { name: copy.addToList.list })).toBeVisible();
    expect(within(panel).getByRole('button', { name: copy.actions.delete })).toBeVisible();
    expect(screen.queryByRole('button', { name: es.optionsSheet.label })).not.toBeInTheDocument();
  });

  it('opens the whole side panel from "⋯" next to "Renombrar", not after the ingredients (PD-219)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ ingredients: [text('i1', 'sal')] });
    renderOn(recipes, recipe.id, false);
    const user = userEvent.setup();

    await ingredientList();
    expect(screen.queryByRole('complementary', { name: copy.page.panel })).not.toBeInTheDocument();
    expect(screen.queryByRole('combobox', { name: copy.addToList.list })).not.toBeInTheDocument();
    await user.click(await optionsButton());

    expect(within(sheet()).getByRole('combobox', { name: copy.addToList.list })).toBeVisible();
    expect(within(sheet()).getByLabelText(copy.share.label)).toBeVisible();
    expect(within(sheet()).getByRole('region', { name: copy.recipients.title })).toBeVisible();
    expect(within(sheet()).getByRole('region', { name: copy.lists.title })).toBeVisible();
    expect(within(sheet()).getByRole('button', { name: copy.actions.duplicate })).toBeVisible();
    expect(within(sheet()).getByRole('button', { name: copy.actions.delete })).toBeVisible();
  });

  it('hides "⋯" while the recipe is being renamed (PD-223)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed();
    renderOn(recipes, recipe.id, false);
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: copy.rename.open }));
    expect(screen.queryByRole('button', { name: es.optionsSheet.label })).not.toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: copy.rename.cancel }));
    expect(await optionsButton()).toBeVisible();
  });

  it('adds the recipe to a chosen list and keeps the sheet open with "Ver la lista" (PD-180, PD-220)', async () => {
    const recipes = new FakeRecipes();
    const list = recipes.lists.seed({ name: 'Compra semanal' });
    const recipe = recipes.seed({ ingredients: [text('i1', 'sal')] });
    const router = renderOn(recipes, recipe.id, false);
    const user = userEvent.setup();

    await user.click(await optionsButton());
    const select = within(sheet()).getByRole('combobox', { name: copy.addToList.list });
    await within(select).findByRole('option', { name: 'Compra semanal' });
    await user.selectOptions(select, 'Compra semanal');
    await user.click(within(sheet()).getByRole('button', { name: copy.addToList.submit }));

    const result = await within(sheet()).findByRole('status', {
      name: copy.addToList.resultLabel,
    });
    expect(result).toHaveTextContent('1 ingrediente añadido a «Compra semanal»');
    await user.click(within(result).getByRole('link', { name: copy.addToList.viewList }));

    expect(locationOf(router)).toBe(`/lists/${list.id}`);
    expect(screen.queryByRole('dialog', { name: es.optionsSheet.label })).not.toBeInTheDocument();
  });

  it('closes the sheet when "Duplicar" opens the copy (PD-220)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed();
    const router = renderOn(recipes, recipe.id, false);
    const user = userEvent.setup();

    await user.click(await optionsButton());
    await user.click(within(sheet()).getByRole('button', { name: copy.actions.duplicate }));

    const copyOfIt = await waitFor(() => {
      const found = [...recipes.recipes.values()].find((stored) => stored.id !== recipe.id);
      expect(found).toBeDefined();
      return found;
    });
    await waitFor(() => {
      expect(locationOf(router)).toBe(`/recipes/${copyOfIt?.id ?? 'none'}`);
    });
    expect(screen.queryByRole('dialog', { name: es.optionsSheet.label })).not.toBeInTheDocument();
  });
});
