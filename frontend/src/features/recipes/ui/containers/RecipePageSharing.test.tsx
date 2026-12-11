import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria } from '@/test/FakeAuthGateway';
import { FakeRecipes } from '@/test/FakeRecipes';
import { JOAN } from '@/test/FakeShoppingLists';
import { FakeViewport } from '@/test/FakeViewport';
import { locationOf, renderApp } from '@/test/renderApp';

const copy = es.recipes;

function renderRecipe(recipes: FakeRecipes, recipeId: string) {
  return renderApp(`/recipes/${recipeId}`, {
    auth: FakeAuthGateway.loggedInAs(maria),
    lists: recipes.lists,
    recipes,
    viewport: new FakeViewport(true),
  });
}

/** A recipe of joan that maria reaches only as a member of one of his lists (PD-139). */
function seedThroughList(recipes: FakeRecipes) {
  const list = recipes.lists.seed({ name: 'Cena', owner: JOAN, members: [recipes.currentUser] });
  return recipes.seed({ name: 'Sopa', owner: JOAN, linkedListIds: [list.id] });
}

describe('RecipePageContainer: sharing (E18.20)', () => {
  it('gives the owner the full share link to copy (PD-136)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed();
    renderRecipe(recipes, recipe.id);
    const user = userEvent.setup();
    const link = `${window.location.origin}/recipes/join/${recipe.shareToken}`;

    expect(await screen.findByLabelText(copy.share.label)).toHaveValue(link);
    await user.click(screen.getByRole('button', { name: copy.share.copy }));

    expect(await screen.findByText(copy.share.copied)).toBeVisible();
    await expect(navigator.clipboard.readText()).resolves.toBe(link);
  });

  it('lets the owner see and remove recipients (PD-137)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ recipients: [JOAN] });
    renderRecipe(recipes, recipe.id);
    const user = userEvent.setup();

    const panel = await screen.findByRole('region', { name: copy.recipients.title });
    expect(panel).toHaveTextContent('joan');
    await user.click(within(panel).getByRole('button', { name: 'Quitar a joan' }));

    expect(await within(panel).findByText(copy.recipients.none)).toBeVisible();
    expect(recipe.recipients).toEqual([]);
  });

  it('asks before regenerating the link, then shows the new one; recipients stay (PD-137)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ recipients: [JOAN] });
    const oldToken = recipe.shareToken;
    renderRecipe(recipes, recipe.id);
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: copy.recipients.regenerate }));
    expect(screen.getByText(copy.recipients.confirmRegenerate)).toBeVisible();
    await user.click(screen.getByRole('button', { name: copy.recipients.confirm }));

    await waitFor(() => {
      expect(screen.getByLabelText(copy.share.label)).toHaveValue(
        `${window.location.origin}/recipes/join/${recipe.shareToken}`,
      );
    });
    expect(recipe.shareToken).not.toBe(oldToken);
    expect(recipe.recipients).toEqual([JOAN]);
  });

  it('asks before deleting the recipe, then goes back to the recipe book (PD-42, PD-137)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ name: 'Lentejas' });
    const router = renderRecipe(recipes, recipe.id);
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: copy.actions.delete }));
    expect(
      screen.getByText('¿Borrar «Lentejas»? Se borrará para todos y no se puede deshacer.'),
    ).toBeVisible();
    await user.click(screen.getByRole('button', { name: copy.actions.cancel }));
    expect(recipes.recipes.has(recipe.id)).toBe(true);

    await user.click(screen.getByRole('button', { name: copy.actions.delete }));
    await user.click(screen.getByRole('button', { name: copy.actions.confirm }));

    await waitFor(() => {
      expect(locationOf(router)).toBe('/recipes');
    });
    expect(recipes.recipes.has(recipe.id)).toBe(false);
  });

  it('gives a recipient no owner tools and lets them stop following (PD-137)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ owner: JOAN, recipients: [recipes.currentUser] });
    const router = renderRecipe(recipes, recipe.id);
    const user = userEvent.setup();

    await screen.findByText('Receta de joan');
    expect(screen.queryByLabelText(copy.share.label)).toBeNull();
    expect(screen.queryByRole('region', { name: copy.recipients.title })).toBeNull();
    expect(screen.queryByRole('button', { name: copy.actions.delete })).toBeNull();
    await user.click(screen.getByRole('button', { name: copy.actions.leave }));

    await waitFor(() => {
      expect(locationOf(router)).toBe('/recipes');
    });
    expect(recipe.recipients).toEqual([]);
  });

  it('does not offer to stop following a recipe reached only through a list (PD-139)', async () => {
    const recipes = new FakeRecipes();
    const recipe = seedThroughList(recipes);
    renderRecipe(recipes, recipe.id);

    await screen.findByText('Receta de joan');
    expect(screen.queryByRole('button', { name: copy.actions.leave })).toBeNull();
    expect(screen.queryByRole('button', { name: copy.actions.delete })).toBeNull();
    expect(screen.getByRole('button', { name: copy.actions.duplicate })).toBeVisible();
  });

  it.each([
    ['the owner', (recipes: FakeRecipes) => recipes.seed({ name: 'Sopa' })],
    [
      'a recipient',
      (recipes: FakeRecipes) =>
        recipes.seed({ name: 'Sopa', owner: JOAN, recipients: [recipes.currentUser] }),
    ],
    ['a list member', seedThroughList],
  ])('lets %s duplicate the recipe and opens the copy (PD-171, PD-179)', async (_who, seed) => {
    const recipes = new FakeRecipes();
    const recipe = seed(recipes);
    recipe.ingredients.push({ id: 'i1', quantity: 2, type: 'text', text: 'sal' });
    const router = renderRecipe(recipes, recipe.id);
    const user = userEvent.setup();

    await user.click(await screen.findByRole('button', { name: copy.actions.duplicate }));

    await waitFor(() => {
      expect(recipes.recipes.size).toBe(2);
    });
    const copyOfIt = [...recipes.recipes.values()].find((stored) => stored.id !== recipe.id);
    await waitFor(() => {
      expect(locationOf(router)).toBe(`/recipes/${copyOfIt?.id ?? 'none'}`);
    });
    expect(copyOfIt).toMatchObject({
      name: 'Sopa',
      owner: recipes.currentUser,
      recipients: [],
      linkedListIds: [],
      ingredients: [{ quantity: 2, type: 'text', text: 'sal' }],
    });
    expect(await screen.findByText('Receta de maria')).toBeVisible();
  });

  it('says when an action fails', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed();
    renderRecipe(recipes, recipe.id);
    const user = userEvent.setup();

    await screen.findByRole('button', { name: copy.actions.duplicate });
    recipes.changeError = new Error('offline');
    await user.click(screen.getByRole('button', { name: copy.actions.duplicate }));

    expect(await screen.findByText(copy.actions.errors.duplicate)).toBeVisible();
  });
});
