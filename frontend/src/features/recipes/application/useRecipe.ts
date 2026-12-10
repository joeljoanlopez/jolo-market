import { useQuery, useQueryClient, type QueryClient } from '@tanstack/react-query';

import { LIST_REFRESH_INTERVAL_MS } from '@/features/shopping-list/application/useShoppingList';
import { NotFoundError, UnexpectedResponseError } from '@/shared/http/errors';

import type { Recipe } from '../domain/recipe';
import { recipeKeys } from './queryKeys';
import type { Recipes } from './Recipes';
import { useRecipes } from './recipesContext';

/** An open recipe refreshes itself like an open list (PD-174). */
export const RECIPE_REFRESH_INTERVAL_MS = LIST_REFRESH_INTERVAL_MS;

/** What the cache holds for an open recipe: the recipe and the ETag to revalidate it with. */
export interface CachedRecipe {
  recipe: Recipe;
  etag: string | null;
}

export type RecipeState =
  | { status: 'loading' }
  /** Deleted, left, unlinked, or never reachable: the API never says which (PD-136). */
  | { status: 'notFound' }
  | { status: 'error'; retry: () => void }
  | { status: 'success'; recipe: Recipe };

/**
 * An open recipe. It polls every RECIPE_REFRESH_INTERVAL_MS while the page is visible, sending
 * the ETag it holds, so an unchanged recipe costs a `304` and keeps the same data.
 */
export function useRecipe(recipeId: string): RecipeState {
  const recipes = useRecipes();
  const queryClient = useQueryClient();
  const query = useQuery({
    queryKey: recipeKeys.detail(recipeId),
    queryFn: ({ signal }) => fetchRecipe(recipes, queryClient, recipeId, signal),
    refetchInterval: RECIPE_REFRESH_INTERVAL_MS,
    refetchIntervalInBackground: false,
    retry: (failures, error) => !(error instanceof NotFoundError) && failures < 3,
  });

  if (query.error instanceof NotFoundError) {
    return { status: 'notFound' };
  }
  if (query.data !== undefined) {
    // A failed poll keeps the recipe on screen; the next one tries again.
    return { status: 'success', recipe: query.data.recipe };
  }
  if (query.isError) {
    return { status: 'error', retry: () => void query.refetch() };
  }
  return { status: 'loading' };
}

async function fetchRecipe(
  recipes: Recipes,
  queryClient: QueryClient,
  recipeId: string,
  signal: AbortSignal,
): Promise<CachedRecipe> {
  const held = queryClient.getQueryData<CachedRecipe>(recipeKeys.detail(recipeId));
  const snapshot = await recipes.getRecipe(recipeId, { etag: held?.etag ?? null, signal });
  if (snapshot.status === 'changed') {
    return { recipe: snapshot.recipe, etag: snapshot.etag };
  }
  if (held === undefined) {
    throw new UnexpectedResponseError(
      `Recipe ${recipeId} answered 304 to a request without an ETag.`,
    );
  }
  return held;
}
