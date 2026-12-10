import type { AddToListResult, NewIngredient, Recipe, RecipeBook } from '../domain/recipe';

export interface CallOptions {
  signal?: AbortSignal;
}

/** The answer to a conditional read of a recipe (polling with ETag, PD-174). */
export type RecipeSnapshot =
  { status: 'notModified' } | { status: 'changed'; recipe: Recipe; etag: string | null };

/**
 * Port to the recipes API, implemented in infrastructure/. A recipe the user cannot reach, an
 * owner-only action by anyone else, an unknown or revoked share token and a list the user is not
 * in reject with `NotFoundError`; invalid input with `ValidationError`; leaving a recipe the user
 * does not follow by link with `ConflictError`.
 */
export interface Recipes {
  listMyRecipes(options?: CallOptions): Promise<RecipeBook>;
  /** Resolves with the id of the new recipe, owned by the current user. */
  createRecipe(name: string): Promise<string>;
  /** Follows a recipe through its secret link (idempotent) and resolves with its id. */
  joinRecipe(shareToken: string): Promise<string>;
  /** Sends `etag` as `If-None-Match`, so an unchanged recipe costs a `304`. */
  getRecipe(
    recipeId: string,
    options?: CallOptions & { etag?: string | null },
  ): Promise<RecipeSnapshot>;
  renameRecipe(recipeId: string, name: string): Promise<void>;
  /** Owner only: removes the recipe for everyone (PD-137). */
  deleteRecipe(recipeId: string): Promise<void>;
  /** Recipient by link only (PD-137, PD-139). */
  leaveRecipe(recipeId: string): Promise<void>;
  /** Owner only: the old link stops working, recipients stay. Resolves with the new token. */
  regenerateShareToken(recipeId: string): Promise<string>;
  removeRecipient(recipeId: string, userId: string): Promise<void>;
  /** Resolves with the id of the copy, owned by the current user (PD-171). */
  duplicateRecipe(recipeId: string): Promise<string>;
  /** Owner only, to a list they own or have joined (PD-139). Idempotent. */
  linkToList(recipeId: string, listId: string): Promise<void>;
  unlinkFromList(recipeId: string, listId: string): Promise<void>;
  /** Resolves with the ingredient id (a product already there gets the quantity added). */
  addIngredient(recipeId: string, ingredient: NewIngredient): Promise<string>;
  updateIngredientQuantity(recipeId: string, ingredientId: string, quantity: number): Promise<void>;
  removeIngredient(recipeId: string, ingredientId: string): Promise<void>;
  /** Copies the ingredients to a list the user owns or has joined (PD-135). */
  addToList(recipeId: string, listId: string): Promise<AddToListResult>;
}
