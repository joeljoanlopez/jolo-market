import { describe, expect, it } from 'vitest';

import {
  canDecrease,
  canIncrease,
  hasRoomForIngredients,
  isValidIngredientText,
  isValidRecipeName,
  orderForList,
  recipeJoinPath,
  type Ingredient,
  type RecipeSummary,
} from './recipe';

function summary(name: string, listIds: string[] = []): RecipeSummary {
  return {
    id: `recipe-${name}`,
    name,
    ingredientCount: 0,
    ownerUsername: 'maria',
    lists: listIds.map((id) => ({ id, name: `Lista ${id}` })),
  };
}

const salt: Ingredient = { id: 'i1', quantity: 1, type: 'text', text: 'sal' };

describe('recipe', () => {
  it('accepts a recipe name of 1 to 80 characters after trimming (PD-132)', () => {
    expect(isValidRecipeName('  Lentejas ')).toBe(true);
    expect(isValidRecipeName('a'.repeat(80))).toBe(true);
    expect(isValidRecipeName('   ')).toBe(false);
    expect(isValidRecipeName('a'.repeat(81))).toBe(false);
  });

  it('accepts an ingredient text of 1 to 120 characters after trimming (PD-133)', () => {
    expect(isValidIngredientText(' sal ')).toBe(true);
    expect(isValidIngredientText('a'.repeat(120))).toBe(true);
    expect(isValidIngredientText('')).toBe(false);
    expect(isValidIngredientText('a'.repeat(121))).toBe(false);
  });

  it('allows the stepper between 1 and 99 only (PD-175)', () => {
    expect(canDecrease(1)).toBe(false);
    expect(canDecrease(2)).toBe(true);
    expect(canIncrease(98)).toBe(true);
    expect(canIncrease(99)).toBe(false);
  });

  it('has room for ingredients below 50 (PD-132)', () => {
    expect(hasRoomForIngredients(Array.from({ length: 49 }, () => salt))).toBe(true);
    expect(hasRoomForIngredients(Array.from({ length: 50 }, () => salt))).toBe(false);
  });

  it('builds the SPA route of a share link', () => {
    expect(recipeJoinPath('kq3')).toBe('/recipes/join/kq3');
  });

  it('puts the recipes linked to a list first, keeping the name order inside each part (PD-178)', () => {
    const recipes = [
      summary('Arroz'),
      summary('Lentejas', ['list-1']),
      summary('Sopa'),
      summary('Tortilla', ['list-2', 'list-1']),
    ];

    expect(orderForList(recipes, 'list-1').map((recipe) => recipe.name)).toEqual([
      'Lentejas',
      'Tortilla',
      'Arroz',
      'Sopa',
    ]);
  });

  it('keeps the order without a list', () => {
    const recipes = [summary('Arroz'), summary('Lentejas', ['list-1'])];

    expect(orderForList(recipes, null)).toEqual(recipes);
  });
});
