import { UnexpectedResponseError } from '@/shared/http/errors';
import type { HttpClient } from '@/shared/http/httpClient';

import type { Recipes } from '../application/Recipes';
import type {
  AddToListResult,
  Ingredient,
  IngredientProduct,
  Recipe,
  RecipeListRef,
  RecipeRole,
  RecipeSummary,
  RecipeUser,
} from '../domain/recipe';

/** Recipes API client (docs/architecture.md#http-api-draft, `/api/recipes` rows). */
export function createRecipesApi(http: HttpClient): Recipes {
  const recipePath = (recipeId: string, rest = '') =>
    `/api/recipes/${encodeURIComponent(recipeId)}${rest}`;
  const ingredientPath = (recipeId: string, ingredientId: string) =>
    recipePath(recipeId, `/ingredients/${encodeURIComponent(ingredientId)}`);
  const listPath = (recipeId: string, listId: string) =>
    recipePath(recipeId, `/lists/${encodeURIComponent(listId)}`);

  return {
    async listMyRecipes(options) {
      const json = object(await http.get('/api/recipes', options), 'recipe book');
      return {
        mine: list(json.mine, 'book.mine').map(toSummary),
        shared: list(json.shared, 'book.shared').map(toSummary),
      };
    },

    async createRecipe(name) {
      return idOf(await http.post('/api/recipes', { name }));
    },

    async joinRecipe(shareToken) {
      return idOf(await http.post(`/api/recipes/join/${encodeURIComponent(shareToken)}`));
    },

    async getRecipe(recipeId, { etag, signal } = {}) {
      const response = await http.getConditional(recipePath(recipeId), {
        etag: etag ?? null,
        ...(signal === undefined ? {} : { signal }),
      });
      return response.notModified
        ? { status: 'notModified' }
        : { status: 'changed', recipe: toRecipe(response.body), etag: response.etag };
    },

    async renameRecipe(recipeId, name) {
      await http.patch(recipePath(recipeId), { name });
    },

    async deleteRecipe(recipeId) {
      await http.delete(recipePath(recipeId));
    },

    async leaveRecipe(recipeId) {
      await http.post(recipePath(recipeId, '/leave'));
    },

    async regenerateShareToken(recipeId) {
      const json = object(await http.post(recipePath(recipeId, '/share-token')), 'share token');
      return string(json.shareToken, 'shareToken');
    },

    async removeRecipient(recipeId, userId) {
      await http.delete(recipePath(recipeId, `/recipients/${encodeURIComponent(userId)}`));
    },

    async duplicateRecipe(recipeId) {
      return idOf(await http.post(recipePath(recipeId, '/duplicate')));
    },

    async linkToList(recipeId, listId) {
      await http.put(listPath(recipeId, listId));
    },

    async unlinkFromList(recipeId, listId) {
      await http.delete(listPath(recipeId, listId));
    },

    async addIngredient(recipeId, ingredient) {
      return idOf(await http.post(recipePath(recipeId, '/ingredients'), ingredient));
    },

    async updateIngredientQuantity(recipeId, ingredientId, quantity) {
      await http.patch(ingredientPath(recipeId, ingredientId), { quantity });
    },

    async removeIngredient(recipeId, ingredientId) {
      await http.delete(ingredientPath(recipeId, ingredientId));
    },

    async addToList(recipeId, listId) {
      return toAddToListResult(await http.post(recipePath(recipeId, '/add-to-list'), { listId }));
    },
  };
}

type Json = Record<string, unknown>;

const roles: readonly RecipeRole[] = ['owner', 'recipient', 'list'];

function toSummary(value: unknown): RecipeSummary {
  const json = object(value, 'recipe summary');
  return {
    id: string(json.id, 'summary.id'),
    name: string(json.name, 'summary.name'),
    ingredientCount: integer(json.ingredientCount, 'summary.ingredientCount'),
    ownerUsername: string(json.ownerUsername, 'summary.ownerUsername'),
    lists: list(json.lists, 'summary.lists').map(toListRef),
  };
}

function toRecipe(body: unknown): Recipe {
  const json = object(body, 'recipe');
  return {
    id: string(json.id, 'recipe.id'),
    name: string(json.name, 'recipe.name'),
    role: role(json.role, 'recipe.role'),
    version: integer(json.version, 'recipe.version'),
    owner: toUser(json.owner),
    ingredients: list(json.ingredients, 'recipe.ingredients').map(toIngredient),
    shareToken: nullable(json.shareToken, (token) => string(token, 'recipe.shareToken')),
    recipients: list(json.recipients, 'recipe.recipients').map(toUser),
    linkedLists: list(json.linkedLists, 'recipe.linkedLists').map(toListRef),
  };
}

function toUser(value: unknown): RecipeUser {
  const json = object(value, 'user');
  return { id: string(json.id, 'user.id'), username: string(json.username, 'user.username') };
}

function toListRef(value: unknown): RecipeListRef {
  const json = object(value, 'list');
  return { id: string(json.id, 'list.id'), name: string(json.name, 'list.name') };
}

function toIngredient(value: unknown): Ingredient {
  const json = object(value, 'ingredient');
  const base = {
    id: string(json.id, 'ingredient.id'),
    quantity: integer(json.quantity, 'ingredient.quantity'),
  };
  switch (json.type) {
    case 'text':
      return { ...base, type: 'text', text: string(json.text, 'ingredient.text') };
    case 'product':
      return { ...base, type: 'product', product: toProduct(json.product) };
    default:
      throw unexpected('ingredient.type', json.type);
  }
}

function toProduct(value: unknown): IngredientProduct {
  const json = object(value, 'ingredient.product');
  const optionalString = (field: string) =>
    nullable(json[field], (text) => string(text, `product.${field}`));
  return {
    id: string(json.id, 'product.id'),
    name: optionalString('name'),
    brand: optionalString('brand'),
    supermarketId: optionalString('supermarketId'),
    supermarketName: optionalString('supermarketName'),
    priceCents: nullable(json.priceCents, (cents) => integer(cents, 'product.priceCents')),
    imageUrl: optionalString('imageUrl'),
    available: boolean(json.available, 'product.available'),
  };
}

function toAddToListResult(body: unknown): AddToListResult {
  const json = object(body, 'add to list');
  return {
    added: integer(json.added, 'added'),
    alreadyInList: integer(json.alreadyInList, 'alreadyInList'),
    unavailable: integer(json.unavailable, 'unavailable'),
  };
}

function idOf(body: unknown): string {
  return string(object(body, 'created').id, 'id');
}

function object(value: unknown, field: string): Json {
  if (typeof value !== 'object' || value === null || Array.isArray(value)) {
    throw unexpected(field, value);
  }
  return value as Json;
}

function list(value: unknown, field: string): unknown[] {
  if (!Array.isArray(value)) {
    throw unexpected(field, value);
  }
  return value;
}

function string(value: unknown, field: string): string {
  if (typeof value !== 'string') {
    throw unexpected(field, value);
  }
  return value;
}

function integer(value: unknown, field: string): number {
  if (!Number.isInteger(value)) {
    throw unexpected(field, value);
  }
  return value as number;
}

function boolean(value: unknown, field: string): boolean {
  if (typeof value !== 'boolean') {
    throw unexpected(field, value);
  }
  return value;
}

function role(value: unknown, field: string): RecipeRole {
  if (typeof value !== 'string' || !(roles as readonly string[]).includes(value)) {
    throw unexpected(field, value);
  }
  return value as RecipeRole;
}

function nullable<T>(value: unknown, map: (value: unknown) => T): T | null {
  return value === null ? null : map(value);
}

function unexpected(field: string, value: unknown): UnexpectedResponseError {
  const shown = value === undefined ? 'missing' : JSON.stringify(value);
  return new UnexpectedResponseError(`Unexpected recipe response: ${field} is ${shown}.`);
}
