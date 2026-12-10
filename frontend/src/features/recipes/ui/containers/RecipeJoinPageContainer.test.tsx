import { screen, waitFor } from '@testing-library/react';
import { describe, expect, it } from 'vitest';

import es from '@/shared/i18n/locales/es.json';
import { FakeAuthGateway, maria } from '@/test/FakeAuthGateway';
import { FakeRecipes } from '@/test/FakeRecipes';
import { JOAN } from '@/test/FakeShoppingLists';
import { locationOf, renderApp } from '@/test/renderApp';

const copy = es.recipes.join;

function renderJoin(recipes: FakeRecipes, token: string) {
  return renderApp(`/recipes/join/${token}`, {
    auth: FakeAuthGateway.loggedInAs(maria),
    lists: recipes.lists,
    recipes,
  });
}

describe('RecipeJoinPageContainer (/recipes/join/:token)', () => {
  it('follows the recipe and opens it (PD-136)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ name: 'Sopa', owner: JOAN });
    const router = renderJoin(recipes, recipe.shareToken);

    expect(await screen.findByRole('heading', { level: 1, name: 'Sopa' })).toBeVisible();
    expect(locationOf(router)).toBe(`/recipes/${recipe.id}`);
    expect(recipe.recipients).toEqual([recipes.currentUser]);
  });

  it('opens my own recipe without following it (PD-136)', async () => {
    const recipes = new FakeRecipes();
    const recipe = recipes.seed({ name: 'Sopa' });
    const router = renderJoin(recipes, recipe.shareToken);

    await waitFor(() => {
      expect(locationOf(router)).toBe(`/recipes/${recipe.id}`);
    });
    expect(recipe.recipients).toEqual([]);
  });

  it('says the link does not work when the token is unknown or regenerated (PD-136)', async () => {
    renderJoin(new FakeRecipes(), 'revoked-token');

    expect(await screen.findByRole('heading', { level: 1, name: copy.invalidTitle })).toBeVisible();
    expect(screen.getByText(copy.invalid)).toBeVisible();
    expect(screen.getByRole('link', { name: copy.back })).toHaveAttribute('href', '/recipes');
  });
});
