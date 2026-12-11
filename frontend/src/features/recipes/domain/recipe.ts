/** Docs: docs/architecture.md#http-api-draft (`/api/recipes`) and PD-132 to PD-139, PD-171, PD-175 to PD-181. */

/** How the current user reaches a recipe: its owner, a follower by link, or a member of a linked list. */
export type RecipeRole = 'owner' | 'recipient' | 'list';

export interface RecipeListRef {
  id: string;
  name: string;
}

/** A row of the recipe book. */
export interface RecipeSummary {
  id: string;
  name: string;
  ingredientCount: number;
  ownerUsername: string;
  /** The viewer's lists the recipe is linked to; for a shared one, those it arrives through (PD-139). */
  lists: RecipeListRef[];
}

/** "Mis recetas" and "Compartidas conmigo", each ordered by name ignoring case and accents (PD-132). */
export interface RecipeBook {
  mine: RecipeSummary[];
  shared: RecipeSummary[];
}

export interface RecipeUser {
  id: string;
  username: string;
}

/**
 * The product of a product ingredient, read fresh from the catalog. A product the catalog no
 * longer knows keeps only its id, with `available: false` (PD-22).
 */
export interface IngredientProduct {
  id: string;
  name: string | null;
  brand: string | null;
  supermarketId: string | null;
  supermarketName: string | null;
  priceCents: number | null;
  imageUrl: string | null;
  available: boolean;
}

interface IngredientBase {
  id: string;
  quantity: number;
}

export type TextIngredient = IngredientBase & { type: 'text'; text: string };
export type ProductIngredient = IngredientBase & { type: 'product'; product: IngredientProduct };
export type Ingredient = TextIngredient | ProductIngredient;

export interface Recipe {
  id: string;
  name: string;
  role: RecipeRole;
  version: number;
  owner: RecipeUser;
  /** In the order they were added. */
  ingredients: Ingredient[];
  /** Only the owner gets the link, the recipients and the linked lists (PD-137, PD-139). */
  shareToken: string | null;
  recipients: RecipeUser[];
  linkedLists: RecipeListRef[];
}

export type NewIngredient =
  | { type: 'text'; text: string; quantity?: number }
  | { type: 'product'; productId: string; quantity?: number };

/** What "Añadir a la lista" did with the ingredients (PD-135). */
export interface AddToListResult {
  added: number;
  alreadyInList: number;
  unavailable: number;
}

export const MAX_RECIPE_NAME_LENGTH = 80;
export const MAX_INGREDIENT_TEXT_LENGTH = 120;
export const MAX_INGREDIENTS = 50;
export const MIN_INGREDIENT_QUANTITY = 1;
export const MAX_INGREDIENT_QUANTITY = 99;

export function isValidRecipeName(name: string): boolean {
  return lengthBetween(name, MAX_RECIPE_NAME_LENGTH);
}

export function isValidIngredientText(text: string): boolean {
  return lengthBetween(text, MAX_INGREDIENT_TEXT_LENGTH);
}

/** The − button of the stepper works above 1 (PD-175). */
export function canDecrease(quantity: number): boolean {
  return quantity > MIN_INGREDIENT_QUANTITY;
}

/** The + button of the stepper works below 99 (PD-175). */
export function canIncrease(quantity: number): boolean {
  return quantity < MAX_INGREDIENT_QUANTITY;
}

/** A recipe takes at most 50 ingredients (PD-132). */
export function hasRoomForIngredients(ingredients: readonly Ingredient[]): boolean {
  return ingredients.length < MAX_INGREDIENTS;
}

/** The link the owner shares; the SPA route that follows the recipe (PD-136). */
export function recipeJoinPath(shareToken: string): string {
  return `/recipes/join/${shareToken}`;
}

/** "Ver todos los resultados" of a recipe: the search adds to it, and to the chosen list (PD-203). */
export function recipeSearchPath(text: string, recipeId: string, listId: string | null): string {
  const params = new URLSearchParams({ q: text });
  if (listId !== null) {
    params.set('list', listId);
  }
  params.set('recipe', recipeId);
  return `/search?${params.toString()}`;
}

/** With a list chosen, the recipes linked to it go first; each part keeps the name order (PD-178). */
export function orderForList(
  recipes: readonly RecipeSummary[],
  listId: string | null,
): RecipeSummary[] {
  if (listId === null) {
    return [...recipes];
  }
  const linked = (recipe: RecipeSummary) => recipe.lists.some((list) => list.id === listId);
  return [...recipes.filter(linked), ...recipes.filter((recipe) => !linked(recipe))];
}

function lengthBetween(text: string, max: number): boolean {
  const length = Array.from(text.trim()).length;
  return length >= 1 && length <= max;
}
