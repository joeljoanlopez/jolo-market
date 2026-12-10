import type { CallOptions, Recipes, RecipeSnapshot } from '@/features/recipes/application/Recipes';
import type {
  AddToListResult,
  Ingredient,
  IngredientProduct,
  NewIngredient,
  Recipe,
  RecipeBook,
  RecipeRole,
  RecipeSummary,
  RecipeUser,
} from '@/features/recipes/domain/recipe';
import type { ListProduct } from '@/features/shopping-list/domain/shoppingList';
import { ConflictError, NotFoundError, ValidationError } from '@/shared/http/errors';

import { FakeShoppingLists, MARIA } from './FakeShoppingLists';

/** A stored recipe, as the API keeps it: the role and the owner-only fields are worked out per reader. */
export interface StoredRecipe {
  id: string;
  name: string;
  version: number;
  shareToken: string;
  owner: RecipeUser;
  recipients: RecipeUser[];
  ingredients: StoredIngredient[];
  linkedListIds: string[];
}

export type StoredIngredient =
  | { id: string; quantity: number; type: 'text'; text: string }
  | { id: string; quantity: number; type: 'product'; productId: string };

const supermarketNames: Record<string, string> = { mercadona: 'Mercadona', bonpreu: 'Bonpreu' };

/**
 * In-memory recipes that follow the API rules the SPA relies on (PD-135 to PD-139, PD-171): the
 * owner, the recipients and the users of a linked list reach a recipe (404 otherwise), owner-only
 * actions answer 404 to the rest, only a recipient by link can leave (409), every change bumps
 * `version` and the ETag is the version. It shares the user, the lists and the catalog of a
 * `FakeShoppingLists`, so "Añadir a la lista" adds real items to those lists.
 */
export class FakeRecipes implements Recipes {
  readonly recipes = new Map<string, StoredRecipe>();
  /** Every `getRecipe` call, with the ETag it sent. */
  readonly reads: { recipeId: string; etag: string | null }[] = [];
  /** When set, every change rejects with it (reads still work). */
  changeError: Error | null = null;
  /** When set, the recipe book and every recipe read reject with it. */
  readError: Error | null = null;
  private issued = 0;

  constructor(readonly lists: FakeShoppingLists = new FakeShoppingLists()) {}

  /** The user the calls are made as: the one of the lists fake. */
  get currentUser(): RecipeUser {
    return this.lists.currentUser;
  }

  set currentUser(user: RecipeUser) {
    this.lists.currentUser = user;
  }

  /** Adds a recipe owned by `owner` (MARIA by default) and returns it. */
  seed(overrides: Partial<StoredRecipe> = {}): StoredRecipe {
    this.issued++;
    const recipe: StoredRecipe = {
      id: `recipe-${String(this.issued)}`,
      name: 'Lentejas',
      version: 1,
      shareToken: `recipe-token-${String(this.issued)}`,
      owner: MARIA,
      recipients: [],
      ingredients: [],
      linkedListIds: [],
      ...overrides,
    };
    this.recipes.set(recipe.id, recipe);
    return recipe;
  }

  /** Renames a stored recipe as another user would (bumps the version). */
  renameAsSomeoneElse(recipeId: string, name: string): void {
    const recipe = this.recipes.get(recipeId);
    if (recipe === undefined) {
      throw new Error(`No recipe ${recipeId} in the fake.`);
    }
    recipe.name = name;
    recipe.version++;
  }

  listMyRecipes(): Promise<RecipeBook> {
    if (this.readError !== null) {
      return Promise.reject(this.readError);
    }
    const reachable = [...this.recipes.values()].filter((recipe) => this.roleIn(recipe) !== null);
    const byName = (a: RecipeSummary, b: RecipeSummary) =>
      a.name.localeCompare(b.name, 'es', { sensitivity: 'base' });
    return Promise.resolve({
      mine: reachable
        .filter((recipe) => this.roleIn(recipe) === 'owner')
        .map((recipe) => this.summary(recipe))
        .sort(byName),
      shared: reachable
        .filter((recipe) => this.roleIn(recipe) !== 'owner')
        .map((recipe) => this.summary(recipe))
        .sort(byName),
    });
  }

  createRecipe(name: string): Promise<string> {
    return this.change(() => {
      if (name.trim() === '' || name.trim().length > 80) {
        throw invalid();
      }
      return this.seed({ name: name.trim(), owner: this.currentUser }).id;
    });
  }

  joinRecipe(shareToken: string): Promise<string> {
    return this.change(() => {
      const recipe = [...this.recipes.values()].find(
        (candidate) => candidate.shareToken === shareToken,
      );
      if (recipe === undefined) {
        throw notFound();
      }
      if (!this.isOwner(recipe) && !this.isRecipient(recipe)) {
        recipe.recipients.push(this.currentUser);
        recipe.version++;
      }
      return recipe.id;
    });
  }

  getRecipe(
    recipeId: string,
    options: CallOptions & { etag?: string | null } = {},
  ): Promise<RecipeSnapshot> {
    const etag = options.etag ?? null;
    this.reads.push({ recipeId, etag });
    if (this.readError !== null) {
      return Promise.reject(this.readError);
    }
    const recipe = this.recipes.get(recipeId);
    const role = recipe === undefined ? null : this.roleIn(recipe);
    if (recipe === undefined || role === null) {
      return Promise.reject(notFound());
    }
    const current = `"${String(recipe.version)}"`;
    if (etag === current) {
      return Promise.resolve({ status: 'notModified' });
    }
    return Promise.resolve({ status: 'changed', recipe: this.view(recipe, role), etag: current });
  }

  renameRecipe(recipeId: string, name: string): Promise<void> {
    return this.editorChange(recipeId, (recipe) => {
      if (name.trim() === '' || name.trim().length > 80) {
        throw invalid();
      }
      recipe.name = name.trim();
    });
  }

  deleteRecipe(recipeId: string): Promise<void> {
    return this.ownerChange(recipeId, (recipe) => {
      this.recipes.delete(recipe.id);
    });
  }

  leaveRecipe(recipeId: string): Promise<void> {
    return this.editorChange(recipeId, (recipe) => {
      if (!this.isRecipient(recipe)) {
        throw new ConflictError({ type: 'about:blank', title: 'Conflict', status: 409 });
      }
      recipe.recipients = recipe.recipients.filter((user) => user.id !== this.currentUser.id);
    });
  }

  regenerateShareToken(recipeId: string): Promise<string> {
    return this.ownerChange(recipeId, (recipe) => {
      this.issued++;
      recipe.shareToken = `recipe-token-${String(this.issued)}`;
      return recipe.shareToken;
    });
  }

  removeRecipient(recipeId: string, userId: string): Promise<void> {
    return this.ownerChange(recipeId, (recipe) => {
      if (!recipe.recipients.some((user) => user.id === userId)) {
        throw notFound();
      }
      recipe.recipients = recipe.recipients.filter((user) => user.id !== userId);
    });
  }

  duplicateRecipe(recipeId: string): Promise<string> {
    return this.editorChange(recipeId, (recipe) => {
      recipe.version--; // The original does not change.
      return this.seed({
        name: recipe.name,
        owner: this.currentUser,
        ingredients: recipe.ingredients.map((ingredient) => ({ ...ingredient })),
      }).id;
    });
  }

  linkToList(recipeId: string, listId: string): Promise<void> {
    return this.ownerChange(recipeId, (recipe) => {
      if (!this.userLists().includes(listId)) {
        throw notFound();
      }
      if (!recipe.linkedListIds.includes(listId)) {
        recipe.linkedListIds.push(listId);
      }
    });
  }

  unlinkFromList(recipeId: string, listId: string): Promise<void> {
    return this.ownerChange(recipeId, (recipe) => {
      recipe.linkedListIds = recipe.linkedListIds.filter((id) => id !== listId);
    });
  }

  addIngredient(recipeId: string, ingredient: NewIngredient): Promise<string> {
    return this.editorChange(recipeId, (recipe) => {
      const quantity = ingredient.quantity ?? 1;
      if (ingredient.type === 'product') {
        const product = this.lists.products.get(ingredient.productId);
        if (product === undefined || !product.available) {
          throw invalid();
        }
        // PD-133: a product already in the recipe gets the quantity added.
        const existing = recipe.ingredients.find(
          (candidate) => candidate.type === 'product' && candidate.productId === product.id,
        );
        if (existing !== undefined) {
          if (existing.quantity + quantity > 99) {
            throw invalid();
          }
          existing.quantity += quantity;
          return existing.id;
        }
      } else if (ingredient.text.trim() === '' || ingredient.text.trim().length > 120) {
        throw invalid();
      }
      if (recipe.ingredients.length >= 50) {
        throw invalid();
      }
      this.issued++;
      const id = `ingredient-${String(this.issued)}`;
      recipe.ingredients.push(
        ingredient.type === 'text'
          ? { id, quantity, type: 'text', text: ingredient.text.trim() }
          : { id, quantity, type: 'product', productId: ingredient.productId },
      );
      return id;
    });
  }

  updateIngredientQuantity(
    recipeId: string,
    ingredientId: string,
    quantity: number,
  ): Promise<void> {
    return this.editorChange(recipeId, (recipe) => {
      const ingredient = recipe.ingredients.find((candidate) => candidate.id === ingredientId);
      if (ingredient === undefined) {
        throw notFound();
      }
      if (quantity < 1 || quantity > 99) {
        throw invalid();
      }
      ingredient.quantity = quantity;
    });
  }

  removeIngredient(recipeId: string, ingredientId: string): Promise<void> {
    return this.editorChange(recipeId, (recipe) => {
      if (!recipe.ingredients.some((ingredient) => ingredient.id === ingredientId)) {
        throw notFound();
      }
      recipe.ingredients = recipe.ingredients.filter(
        (ingredient) => ingredient.id !== ingredientId,
      );
    });
  }

  addToList(recipeId: string, listId: string): Promise<AddToListResult> {
    return this.change(() => {
      const recipe = this.recipes.get(recipeId);
      if (recipe === undefined || this.roleIn(recipe) === null) {
        throw notFound();
      }
      const list = this.lists.lists.get(listId);
      if (list === undefined || !this.userLists().includes(listId)) {
        throw notFound();
      }
      const result: AddToListResult = { added: 0, alreadyInList: 0, unavailable: 0 };
      // PD-135: skip what the list has unchecked (same product, or same text ignoring case) and
      // the unavailable products; checked items do not count.
      for (const ingredient of recipe.ingredients) {
        const unchecked = list.items.filter((item) => !item.checked);
        if (ingredient.type === 'product') {
          const product = this.lists.products.get(ingredient.productId);
          if (product === undefined || !product.available) {
            result.unavailable++;
            continue;
          }
          if (unchecked.some((item) => item.type === 'product' && item.product.id === product.id)) {
            result.alreadyInList++;
            continue;
          }
          this.issued++;
          list.items.push({
            id: `item-from-recipe-${String(this.issued)}`,
            position: list.items.length,
            quantity: ingredient.quantity,
            checked: false,
            type: 'product',
            product,
            section: product.section,
            sectionOverride: null,
          });
        } else {
          const text = ingredient.text.trim().toLowerCase();
          if (
            unchecked.some(
              (item) => item.type === 'text' && item.text.trim().toLowerCase() === text,
            )
          ) {
            result.alreadyInList++;
            continue;
          }
          this.issued++;
          list.items.push({
            id: `item-from-recipe-${String(this.issued)}`,
            position: list.items.length,
            quantity: ingredient.quantity,
            checked: false,
            type: 'text',
            text: ingredient.text,
            section: 'other',
            sectionOverride: null,
          });
        }
        result.added++;
      }
      if (result.added > 0) {
        list.version++;
      }
      return result;
    });
  }

  private summary(recipe: StoredRecipe): RecipeSummary {
    const mine = this.userLists();
    return {
      id: recipe.id,
      name: recipe.name,
      ingredientCount: recipe.ingredients.length,
      ownerUsername: recipe.owner.username,
      lists: recipe.linkedListIds
        .filter((listId) => mine.includes(listId))
        .map((listId) => ({ id: listId, name: this.lists.lists.get(listId)?.name ?? listId })),
    };
  }

  private view(recipe: StoredRecipe, role: RecipeRole): Recipe {
    const owner = role === 'owner';
    return {
      id: recipe.id,
      name: recipe.name,
      role,
      version: recipe.version,
      owner: recipe.owner,
      ingredients: recipe.ingredients.map((ingredient) => this.ingredientView(ingredient)),
      shareToken: owner ? recipe.shareToken : null,
      recipients: owner ? [...recipe.recipients] : [],
      linkedLists: owner
        ? recipe.linkedListIds.map((listId) => ({
            id: listId,
            name: this.lists.lists.get(listId)?.name ?? listId,
          }))
        : [],
    };
  }

  private ingredientView(ingredient: StoredIngredient): Ingredient {
    if (ingredient.type === 'text') {
      return { ...ingredient };
    }
    const product = this.lists.products.get(ingredient.productId);
    return {
      id: ingredient.id,
      quantity: ingredient.quantity,
      type: 'product',
      product: product === undefined ? unknownProduct(ingredient.productId) : productView(product),
    };
  }

  private roleIn(recipe: StoredRecipe): RecipeRole | null {
    if (this.isOwner(recipe)) {
      return 'owner';
    }
    if (this.isRecipient(recipe)) {
      return 'recipient';
    }
    const mine = this.userLists();
    return recipe.linkedListIds.some((listId) => mine.includes(listId)) ? 'list' : null;
  }

  private isOwner(recipe: StoredRecipe): boolean {
    return recipe.owner.id === this.currentUser.id;
  }

  private isRecipient(recipe: StoredRecipe): boolean {
    return recipe.recipients.some((user) => user.id === this.currentUser.id);
  }

  /** The ids of the lists the current user owns or has joined. */
  private userLists(): string[] {
    const user = this.currentUser.id;
    return [...this.lists.lists.values()]
      .filter((list) => list.owner.id === user || list.members.some((member) => member.id === user))
      .map((list) => list.id);
  }

  private editorChange<T>(recipeId: string, change: (recipe: StoredRecipe) => T): Promise<T> {
    return this.change(() => {
      const recipe = this.recipes.get(recipeId);
      if (recipe === undefined || this.roleIn(recipe) === null) {
        throw notFound();
      }
      const result = change(recipe);
      recipe.version++;
      return result;
    });
  }

  private ownerChange<T>(recipeId: string, change: (recipe: StoredRecipe) => T): Promise<T> {
    return this.editorChange(recipeId, (recipe) => {
      if (!this.isOwner(recipe)) {
        throw notFound();
      }
      return change(recipe);
    });
  }

  private change<T>(change: () => T): Promise<T> {
    if (this.changeError !== null) {
      return Promise.reject(this.changeError);
    }
    try {
      return Promise.resolve(change());
    } catch (error) {
      return Promise.reject(error instanceof Error ? error : new Error(String(error)));
    }
  }
}

function productView(product: ListProduct): IngredientProduct {
  return {
    id: product.id,
    name: product.name,
    brand: product.brand,
    supermarketId: product.supermarketId,
    supermarketName:
      product.supermarketId === null
        ? null
        : (supermarketNames[product.supermarketId] ?? product.supermarketId),
    priceCents: product.priceCents,
    imageUrl: product.imageUrl,
    available: product.available,
  };
}

function unknownProduct(id: string): IngredientProduct {
  return {
    id,
    name: null,
    brand: null,
    supermarketId: null,
    supermarketName: null,
    priceCents: null,
    imageUrl: null,
    available: false,
  };
}

function notFound(): NotFoundError {
  return new NotFoundError({ type: 'about:blank', title: 'Not Found', status: 404 });
}

function invalid(): ValidationError {
  return new ValidationError({ type: 'about:blank', title: 'Unprocessable Content', status: 422 });
}
