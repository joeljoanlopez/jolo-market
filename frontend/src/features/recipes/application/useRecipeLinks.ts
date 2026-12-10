import { useMutation, useQueryClient } from '@tanstack/react-query';

import { recipeKeys } from './queryKeys';
import { useRecipes } from './recipesContext';

export interface RecipeLinks {
  /** Owner: shares the recipe with the users of one of their lists (PD-139). */
  link: (listId: string) => void;
  unlink: (listId: string) => void;
  pending: boolean;
  failed: boolean;
}

/** The lists an owner shares a recipe with. The recipe and the recipe book reload after each change. */
export function useRecipeLinks(recipeId: string): RecipeLinks {
  const recipes = useRecipes();
  const queryClient = useQueryClient();
  const mutation = useMutation({
    mutationFn: ({ listId, linked }: { listId: string; linked: boolean }) =>
      linked ? recipes.linkToList(recipeId, listId) : recipes.unlinkFromList(recipeId, listId),
    onSettled: () =>
      Promise.all([
        queryClient.invalidateQueries({ queryKey: recipeKeys.detail(recipeId) }),
        queryClient.invalidateQueries({ queryKey: recipeKeys.book }),
      ]),
  });

  return {
    link: (listId) => {
      mutation.mutate({ listId, linked: true });
    },
    unlink: (listId) => {
      mutation.mutate({ listId, linked: false });
    },
    pending: mutation.isPending,
    failed: mutation.isError,
  };
}
