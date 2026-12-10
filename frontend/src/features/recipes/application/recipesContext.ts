import { createContext, useContext } from 'react';

import type { Recipes } from './Recipes';

/** Injects the Recipes adapter; the app provides the API client, tests a fake. */
export const RecipesContext = createContext<Recipes | null>(null);

export function useRecipes(): Recipes {
  const recipes = useContext(RecipesContext);
  if (recipes === null) {
    throw new Error('useRecipes() needs a RecipesContext provider.');
  }
  return recipes;
}
