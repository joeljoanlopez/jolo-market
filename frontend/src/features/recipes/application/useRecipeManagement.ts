import { useMutation, useQueryClient } from '@tanstack/react-query';

import { recipeKeys } from './queryKeys';
import { useRecipes } from './recipesContext';

export type RecipeAction = 'regenerateLink' | 'removeRecipient' | 'delete' | 'leave' | 'duplicate';

type RecipeCommand =
  | { action: 'regenerateLink' }
  | { action: 'removeRecipient'; userId: string }
  | { action: 'delete' }
  | { action: 'leave' }
  | { action: 'duplicate' };

export interface RecipeManagement {
  /** Owner: a new secret link; the old one stops working, recipients stay (PD-137). */
  regenerateLink: () => void;
  /** Owner. */
  removeRecipient: (userId: string) => void;
  /** Owner: removes the recipe for everyone (PD-137); `onDone` runs once it is gone. */
  deleteRecipe: (onDone: () => void) => void;
  /** Recipient by link (PD-137); `onDone` runs once the user stopped following it. */
  leaveRecipe: (onDone: () => void) => void;
  /** Anyone who reaches it (PD-171); `onDone` gets the id of the copy. */
  duplicate: (onDone: (copyId: string) => void) => void;
  pending: boolean;
  failedAction: RecipeAction | null;
}

/** Sharing and lifetime of a recipe: link, recipients, delete, leave and duplicate. One at a time. */
export function useRecipeManagement(recipeId: string): RecipeManagement {
  const recipes = useRecipes();
  const queryClient = useQueryClient();
  const key = recipeKeys.detail(recipeId);

  const mutation = useMutation({
    mutationFn: async (command: RecipeCommand): Promise<string | null> => {
      switch (command.action) {
        case 'regenerateLink':
          await recipes.regenerateShareToken(recipeId);
          return null;
        case 'removeRecipient':
          await recipes.removeRecipient(recipeId, command.userId);
          return null;
        case 'delete':
          await recipes.deleteRecipe(recipeId);
          return null;
        case 'leave':
          await recipes.leaveRecipe(recipeId);
          return null;
        case 'duplicate':
          return recipes.duplicateRecipe(recipeId);
      }
    },
    onSettled: (_result, _error, command) => {
      const reloads = [queryClient.invalidateQueries({ queryKey: recipeKeys.book })];
      // After a delete or a leave the recipe is gone for this user: reading it would be a 404.
      if (command.action !== 'delete' && command.action !== 'leave') {
        reloads.push(queryClient.invalidateQueries({ queryKey: key }));
      }
      return Promise.all(reloads);
    },
  });

  const run = (command: RecipeCommand, onDone?: (result: string | null) => void) => {
    mutation.mutate(command, {
      onSuccess: (result) => {
        onDone?.(result);
        if (command.action === 'delete' || command.action === 'leave') {
          queryClient.removeQueries({ queryKey: key });
        }
      },
    });
  };

  return {
    regenerateLink: () => {
      run({ action: 'regenerateLink' });
    },
    removeRecipient: (userId) => {
      run({ action: 'removeRecipient', userId });
    },
    deleteRecipe: (onDone) => {
      run({ action: 'delete' }, onDone);
    },
    leaveRecipe: (onDone) => {
      run({ action: 'leave' }, onDone);
    },
    duplicate: (onDone) => {
      run({ action: 'duplicate' }, (copyId) => {
        if (copyId !== null) {
          onDone(copyId);
        }
      });
    },
    pending: mutation.isPending,
    failedAction: mutation.isError ? mutation.variables.action : null,
  };
}
