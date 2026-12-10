import { useMutation, useQueryClient } from '@tanstack/react-query';

import { ValidationError } from '@/shared/http/errors';

import {
  isValidIngredientText,
  isValidRecipeName,
  MAX_INGREDIENT_QUANTITY,
  MIN_INGREDIENT_QUANTITY,
  type NewIngredient,
} from '../domain/recipe';
import { recipeKeys } from './queryKeys';
import { useRecipes } from './recipesContext';

export type RecipeEditError = 'invalid' | 'failed';

type IngredientChange =
  | { kind: 'quantity'; ingredientId: string; quantity: number }
  | { kind: 'remove'; ingredientId: string };

export interface RecipeEditing {
  /** `onRenamed` runs once the API accepted the name (PD-176). */
  rename: (name: string, onRenamed: () => void) => void;
  renaming: boolean;
  renameError: RecipeEditError | null;
  /** Adds an ingredient at the end; `onAdded` runs once the API accepted it. */
  addIngredient: (ingredient: NewIngredient, onAdded: () => void) => void;
  adding: boolean;
  addError: RecipeEditError | null;
  changeQuantity: (ingredientId: string, quantity: number) => void;
  removeIngredient: (ingredientId: string) => void;
  /** A quantity change or removal is in flight; the stepper waits for it, so steps never get lost. */
  changing: boolean;
  /** The last quantity change or removal failed. */
  changeFailed: boolean;
}

/** Edits of an open recipe by anyone who reaches it (PD-137, PD-139). The recipe reloads after each one. */
export function useRecipeEditing(recipeId: string): RecipeEditing {
  const recipes = useRecipes();
  const queryClient = useQueryClient();
  const refresh = () =>
    Promise.all([
      queryClient.invalidateQueries({ queryKey: recipeKeys.detail(recipeId) }),
      queryClient.invalidateQueries({ queryKey: recipeKeys.book }),
    ]);

  const renaming = useMutation({
    mutationFn: async (name: string) => {
      if (!isValidRecipeName(name)) {
        throw new InvalidInput();
      }
      await recipes.renameRecipe(recipeId, name.trim());
    },
    onSettled: refresh,
  });

  const addition = useMutation({
    mutationFn: async (ingredient: NewIngredient) => {
      if (!isValidNewIngredient(ingredient)) {
        throw new InvalidInput();
      }
      return recipes.addIngredient(
        recipeId,
        ingredient.type === 'text' ? { ...ingredient, text: ingredient.text.trim() } : ingredient,
      );
    },
    onSettled: refresh,
  });

  const change = useMutation({
    mutationFn: (ingredientChange: IngredientChange): Promise<void> =>
      ingredientChange.kind === 'quantity'
        ? recipes.updateIngredientQuantity(
            recipeId,
            ingredientChange.ingredientId,
            ingredientChange.quantity,
          )
        : recipes.removeIngredient(recipeId, ingredientChange.ingredientId),
    onSettled: refresh,
  });

  return {
    rename: (name, onRenamed) => {
      renaming.mutate(name, { onSuccess: onRenamed });
    },
    renaming: renaming.isPending,
    renameError: renaming.isError ? editError(renaming.error) : null,
    addIngredient: (ingredient, onAdded) => {
      addition.mutate(ingredient, { onSuccess: onAdded });
    },
    adding: addition.isPending,
    addError: addition.isError ? editError(addition.error) : null,
    changeQuantity: (ingredientId, quantity) => {
      change.mutate({ kind: 'quantity', ingredientId, quantity });
    },
    removeIngredient: (ingredientId) => {
      change.mutate({ kind: 'remove', ingredientId });
    },
    changing: change.isPending,
    changeFailed: change.isError,
  };
}

class InvalidInput extends Error {}

function editError(error: Error): RecipeEditError {
  return error instanceof InvalidInput || error instanceof ValidationError ? 'invalid' : 'failed';
}

function isValidNewIngredient(ingredient: NewIngredient): boolean {
  const quantity = ingredient.quantity ?? MIN_INGREDIENT_QUANTITY;
  const validQuantity =
    Number.isInteger(quantity) &&
    quantity >= MIN_INGREDIENT_QUANTITY &&
    quantity <= MAX_INGREDIENT_QUANTITY;
  return validQuantity && (ingredient.type === 'product' || isValidIngredientText(ingredient.text));
}
