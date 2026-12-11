import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria } from '@/test/FakeAuthGateway';
import { FakeRecipes } from '@/test/FakeRecipes';
import { JOAN } from '@/test/FakeShoppingLists';
import { FakeViewport } from '@/test/FakeViewport';
import { renderApp } from '@/test/renderApp';

const copy = es.recipes.lists;

function renderRecipe(recipes: FakeRecipes, recipeId: string) {
  return renderApp(`/recipes/${recipeId}`, {
    auth: FakeAuthGateway.loggedInAs(maria),
    lists: recipes.lists,
    recipes,
    viewport: new FakeViewport(true),
  });
}

describe('RecipePageContainer: share with lists (E18.21)', () => {
  it('shows the owner every list they own or have joined, checked when linked (PD-139)', async () => {
    const recipes = new FakeRecipes();
    const own = recipes.lists.seed({ name: 'Compra semanal' });
    recipes.lists.seed({ name: 'Cena', owner: JOAN, members: [recipes.currentUser] });
    recipes.lists.seed({ name: 'De otro', owner: JOAN });
    const recipe = recipes.seed({ linkedListIds: [own.id] });
    renderRecipe(recipes, recipe.id);

    const panel = await screen.findByRole('region', { name: copy.title });
    expect(await within(panel).findByRole('checkbox', { name: 'Compra semanal' })).toBeChecked();
    expect(within(panel).getByRole('checkbox', { name: 'Cena' })).not.toBeChecked();
    expect(within(panel).queryByRole('checkbox', { name: 'De otro' })).toBeNull();
  });

  it('links and unlinks a list with its toggle (PD-139)', async () => {
    const recipes = new FakeRecipes();
    const list = recipes.lists.seed({ name: 'Compra semanal' });
    const recipe = recipes.seed();
    renderRecipe(recipes, recipe.id);
    const user = userEvent.setup();

    const panel = await screen.findByRole('region', { name: copy.title });
    await user.click(await within(panel).findByRole('checkbox', { name: 'Compra semanal' }));
    await waitFor(() => {
      expect(recipe.linkedListIds).toEqual([list.id]);
    });
    await waitFor(() => {
      expect(within(panel).getByRole('checkbox', { name: 'Compra semanal' })).toBeChecked();
    });

    await user.click(within(panel).getByRole('checkbox', { name: 'Compra semanal' }));
    await waitFor(() => {
      expect(recipe.linkedListIds).toEqual([]);
    });
  });

  it('shows the toggle changed at once, while the link is being saved', async () => {
    const recipes = new FakeRecipes();
    recipes.lists.seed({ name: 'Compra semanal' });
    const recipe = recipes.seed();
    let finish = () => {};
    const link = recipes.linkToList.bind(recipes);
    recipes.linkToList = (recipeId, listId) =>
      new Promise((resolve, reject) => {
        finish = () => {
          link(recipeId, listId).then(resolve, reject);
        };
      });
    renderRecipe(recipes, recipe.id);
    const user = userEvent.setup();

    const toggle = await screen.findByRole('checkbox', { name: 'Compra semanal' });
    await user.click(toggle);

    expect(toggle).toBeChecked();
    finish();
    await waitFor(() => {
      expect(recipe.linkedListIds).toHaveLength(1);
    });
    await waitFor(() => {
      expect(screen.getByRole('checkbox', { name: 'Compra semanal' })).toBeEnabled();
    });
    expect(screen.getByRole('checkbox', { name: 'Compra semanal' })).toBeChecked();
  });

  it('says when the owner has no list to share with', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed();
    renderRecipe(recipes, recipe.id);

    const panel = await screen.findByRole('region', { name: copy.title });
    expect(await within(panel).findByText(copy.none)).toBeVisible();
  });

  it('says when a link cannot be changed', async () => {
    const recipes = new FakeRecipes();
    recipes.lists.seed({ name: 'Compra semanal' });
    const recipe = recipes.seed();
    renderRecipe(recipes, recipe.id);
    const user = userEvent.setup();

    const toggle = await screen.findByRole('checkbox', { name: 'Compra semanal' });
    recipes.changeError = new Error('offline');
    await user.click(toggle);

    expect(await screen.findByText(copy.failed)).toBeVisible();
  });

  it('is only for the owner (PD-139)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ owner: JOAN, recipients: [recipes.currentUser] });
    renderRecipe(recipes, recipe.id);

    await screen.findByText('Receta de joan');
    expect(screen.queryByRole('region', { name: copy.title })).toBeNull();
  });
});
