import { useMutation, useQueryClient } from '@tanstack/react-query';

import { recipeKeys } from './queryKeys';
import { useRecipes } from './recipesContext';

export interface RecipeLinks {
  /** Owner: shares the recipe with the users of one of their lists (PD-139). */
  link: (listId: string) => void;
  unlink: (listId: string) => void;
  /**
   * The linked list ids with the change being saved already applied, so a toggle shows the
   * user's choice at once instead of waiting for the reload.
   */
  shown: (linkedListIds: readonly string[]) => ReadonlySet<string>;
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
    shown: (linkedListIds) => {
      const ids = new Set(linkedListIds);
      if (mutation.isPending) {
        const { listId, linked } = mutation.variables;
        if (linked) {
          ids.add(listId);
        } else {
          ids.delete(listId);
        }
      }
      return ids;
    },
    pending: mutation.isPending,
    failed: mutation.isError,
  };
}
