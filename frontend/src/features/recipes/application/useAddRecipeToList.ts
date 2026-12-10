import { useMutation, useQueryClient } from '@tanstack/react-query';

import { shoppingListKeys } from '@/features/shopping-list/application/queryKeys';

import type { AddToListResult } from '../domain/recipe';
import { useRecipes } from './recipesContext';

export interface AddRecipeToList {
  /** Copies the ingredients to the list, skipping what it already has (PD-135). */
  add: (listId: string) => void;
  pending: boolean;
  /** The answer of the last add, with the list it went to. */
  result: (AddToListResult & { listId: string }) | null;
  failed: boolean;
}

/** "Añadir a la lista" of a recipe (PD-135, PD-138). The recipe does not change; the list does. */
export function useAddRecipeToList(recipeId: string): AddRecipeToList {
  const recipes = useRecipes();
  const queryClient = useQueryClient();
  const mutation = useMutation({
    mutationFn: async (listId: string) => ({
      ...(await recipes.addToList(recipeId, listId)),
      listId,
    }),
    onSuccess: () => queryClient.invalidateQueries({ queryKey: shoppingListKeys.all }),
  });

  return {
    add: (listId) => {
      mutation.mutate(listId);
    },
    pending: mutation.isPending,
    result: mutation.isSuccess ? mutation.data : null,
    failed: mutation.isError,
  };
}
