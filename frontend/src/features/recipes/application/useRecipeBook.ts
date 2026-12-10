import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { NotFoundError, ValidationError } from '@/shared/http/errors';

import { isValidRecipeName, type RecipeBook } from '../domain/recipe';
import { recipeKeys } from './queryKeys';
import { useRecipes } from './recipesContext';

export type RecipeBookState =
  | { status: 'loading' }
  | { status: 'error'; retry: () => void }
  | { status: 'success'; book: RecipeBook };

/** The recipe book: the user's recipes and those shared with them (PD-132, PD-138). */
export function useRecipeBook(): RecipeBookState {
  const recipes = useRecipes();
  const query = useQuery({
    queryKey: recipeKeys.book,
    queryFn: ({ signal }) => recipes.listMyRecipes({ signal }),
  });

  if (query.isPending) {
    return { status: 'loading' };
  }
  if (query.isError) {
    return { status: 'error', retry: () => void query.refetch() };
  }
  return { status: 'success', book: query.data };
}

export type CreateRecipeError = 'invalid' | 'failed';

export interface CreateRecipe {
  /** Creates a recipe owned by the current user; `onCreated` gets its id. */
  create: (name: string, onCreated: (recipeId: string) => void) => void;
  pending: boolean;
  error: CreateRecipeError | null;
}

export function useCreateRecipe(): CreateRecipe {
  const recipes = useRecipes();
  const queryClient = useQueryClient();
  const mutation = useMutation({
    mutationFn: async (name: string) => {
      // Checked here too (PD-132), so an obviously wrong name never reaches the API.
      if (!isValidRecipeName(name)) {
        throw new InvalidRecipeName();
      }
      return recipes.createRecipe(name.trim());
    },
    onSuccess: () => queryClient.invalidateQueries({ queryKey: recipeKeys.book }),
  });

  return {
    create: (name, onCreated) => {
      mutation.mutate(name, { onSuccess: onCreated });
    },
    pending: mutation.isPending,
    error: mutation.isError
      ? mutation.error instanceof InvalidRecipeName || mutation.error instanceof ValidationError
        ? 'invalid'
        : 'failed'
      : null,
  };
}

class InvalidRecipeName extends Error {}

export type JoinRecipeState =
  | { status: 'joining' }
  /** Unknown, malformed or regenerated link (PD-136). */
  | { status: 'invalid' }
  | { status: 'error'; retry: () => void }
  | { status: 'joined'; recipeId: string };

/**
 * Follows the recipe of a secret link as soon as it renders. Following is idempotent, so it is a
 * query: it runs once per token, even when the page renders twice.
 */
export function useJoinRecipe(shareToken: string): JoinRecipeState {
  const recipes = useRecipes();
  const queryClient = useQueryClient();
  const query = useQuery({
    queryKey: [...recipeKeys.all, 'join', shareToken],
    queryFn: async () => {
      const recipeId = await recipes.joinRecipe(shareToken);
      await queryClient.invalidateQueries({ queryKey: recipeKeys.book });
      return recipeId;
    },
    staleTime: Infinity,
    gcTime: 0,
    retry: false,
  });

  if (query.isSuccess) {
    return { status: 'joined', recipeId: query.data };
  }
  if (query.error instanceof NotFoundError) {
    return { status: 'invalid' };
  }
  if (query.isError) {
    return { status: 'error', retry: () => void query.refetch() };
  }
  return { status: 'joining' };
}
