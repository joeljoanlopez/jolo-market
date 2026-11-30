# E18 — Recipes in a list

**Goal:** the owner and the members of a shopping list keep a recipe book inside it: ideas of meals with their ingredients, each one free text or a catalog product. A recipe can be copied to the list items in one click, skipping what the list already has. Requested in [issue #73](https://github.com/joeljoanlopez/jolo-market/issues/73).

Related decisions: PD-15, PD-22, PD-42, PD-43, PD-44, PD-45, PD-63, PD-80, PD-81, PD-131, PD-132, PD-133, PD-134, PD-135.

## Acceptance criteria

- The owner and the members of a list can create, rename and delete recipes of that list; each has a name of 1 to 80 characters. Anyone else gets `404` (PD-131, PD-132, PD-15).
- The recipe book `/lists/:id/recipes` lists the recipes ordered by name, ignoring case and accents, and is reached from a "Recetas" link in the list page (PD-132, PD-134).
- A recipe has free-text ingredients (1 to 120 characters) and catalog product ingredients picked with search-as-you-type, each with a quantity from 1 to 99. They can be added, have their quantity changed and be removed (PD-133).
- Adding a product already in the recipe adds to its quantity; above 99 is refused. The 51st ingredient is refused (PD-132, PD-133).
- A product that is no longer available stays in the recipe, flagged as unavailable (PD-22, PD-133).
- Deleting a recipe asks for confirmation inline (PD-42, PD-134).
- "Añadir a la lista" adds the ingredients to the list items with their quantities, skipping those with an unchecked equal item in the list (same product, or same text ignoring case) and the unavailable products, and shows how many were added and skipped. Pressing it twice adds nothing the second time (PD-135).
- Deleting a list deletes its recipes (PD-131, PD-44).
- All new copy is Spanish in `es.json` (PD-8).

## Tasks

A new bounded context `Recipes` (like `Receipts`, E10) holds the recipes. It reaches the other contexts only through ports of its Application layer. The bulk add belongs to ShoppingList, which owns the items and the rule of which ones are already present; Recipes calls it through a port (a technical choice, no new decision).

### Domain (Recipes)

- [ ] E18.1 Add the `Recipe` aggregate with `RecipeName` (1–80 characters after trimming, PD-132) and `Ingredient` (free text 1–120 or `ProductId`, quantity 1–99, PD-133). Test through its public methods: named constructor, rename, add free-text and product ingredients, a repeated product adds to its quantity (above 99 → error), the 51st ingredient is refused, change quantity, remove an ingredient, unknown ingredient id → error.
- [ ] E18.2 Add the ports `RecipeRepository` (`save`, `remove`, `findById`, `findByList`, `removeByList`) and an in-memory fake, with the optimistic `version` check of the other aggregates (PD-43).

### Application (ShoppingList)

- [ ] E18.3 Add the use case `EditItems/AddIngredients` to ShoppingList: it receives a batch of ingredients (free text or product id, quantity), applies PD-135 in one saved change through `ListUpdater` and returns the counts `added`, `alreadyInList` and `unavailable`. Test with the in-memory fakes: a missing ingredient is added with its quantity; a product or an equal text (trimmed, case-insensitive) already unchecked is skipped; a checked equal item does not count as present; an unavailable product is skipped (PD-22); a non-member gets `ShoppingListNotFound`.

### Application (Recipes)

- [ ] E18.4 Add the ports `ListAccess` (ShoppingList's `CheckListAccessHandler`, as in PD-63), `RecipeProductCatalog` (Catalog's `GetProductsHandler`, for name, supermarket, price and availability) and `ListItems` (ShoppingList's `AddIngredients`), each with a fake.
- [ ] E18.5 Add the use cases `CreateRecipe`, `RenameRecipe` and `DeleteRecipe`, each with an explicit `actorId`, run through a `RecipeUpdater` that retries on a concurrent save like `ListUpdater` (PD-43). Test: owner and member can, a stranger gets `RecipeListNotFound`, a recipe of another list gets `RecipeNotFound`.
- [ ] E18.6 Add `AddIngredient`, `UpdateIngredient` (quantity) and `RemoveIngredient`. Adding a product checks through `RecipeProductCatalog` that it exists and is available (`ProductNotAvailable`, 422), like items (PD-45).
- [ ] E18.7 Add the queries `GetListRecipes` (id, name, ingredient count, ordered by name ignoring case and accents, PD-132) and `GetRecipe` (ingredients with product name, brand, supermarket, prices and `available` read fresh from the catalog, PD-22, PD-133).
- [ ] E18.8 Add `AddRecipeToList`: loads the recipe, calls `ListItems` and returns `{added, alreadyInList, unavailable}` (PD-135). Test: the recipe is not changed, a second call adds nothing, a stranger gets `404`.
- [ ] E18.9 Add `RemoveListRecipes` and handle the `ShoppingListDeleted` application event in the Recipes context, the way Receipts does (PD-131). Test that deleting a list deletes its recipes and leaves other lists' recipes.

### Infrastructure and API

- [ ] E18.10 Add `DbalRecipeRepository` (`UPDATE … WHERE version = :loaded`, ingredients rewritten in the same transaction) and its Doctrine migration with the tables `recipe` and `recipe_ingredient`, foreign keys `ON DELETE CASCADE`. Test against MySQL like the other DBAL repositories.
- [ ] E18.11 Add the adapters of the Recipes ports on the other contexts' application query and command handlers, and extend `deptrac.yaml` only with the new `Recipes` layers, with no exception for cross-context imports.
- [ ] E18.12 Add the endpoints, mapped to the use cases, with `404` for non-members and unknown ids (PD-15) and `422` for invalid input: `GET`/`POST /api/lists/{id}/recipes`, `GET`/`PATCH`/`DELETE /api/lists/{id}/recipes/{recipeId}`, `POST /api/lists/{id}/recipes/{recipeId}/ingredients`, `PATCH`/`DELETE …/ingredients/{ingredientId}` and `POST …/recipes/{recipeId}/add-to-list` → `200 {added, alreadyInList, unavailable}`. Cover each with a controller test.

### Frontend (domain and infrastructure)

- [ ] E18.13 Add the `features/recipes` feature with its domain types (recipe, ingredient, add-to-list result) and an HTTP client mapping the API DTOs, plus in-memory fakes for container tests (a fake that follows the PD-135 rule).

### Frontend (UI)

- [ ] E18.14 Show a "Recetas" link in the list page header that leads to `/lists/:id/recipes` (PD-134). Test it in `ListPageContainer`.
- [ ] E18.15 Add the recipe book page: the recipes ordered by name, the create form, the empty and error states, and a link to each recipe (PD-132, PD-134). Presentational components and a container, tested through the rendered component.
- [ ] E18.16 Add the recipe page: rename, the ingredient list with quantity change and removal, the form to add an ingredient as free text or as a product (reuse the search-as-you-type combobox of `ProductSuggestions`, PD-80, PD-81), the "no disponible" flag (PD-22), the 50-ingredient limit and the inline confirmation to delete the recipe (PD-42).
- [ ] E18.17 Add "Añadir a la lista" to the recipe page: it shows how many ingredients were added and how many were skipped, per reason (PD-135).
- [ ] E18.18 Add all the Spanish copy to `es.json`, with no hard-coded strings (PD-8).

### End to end

- [ ] E18.19 Add `frontend/e2e/recipes.spec.ts`: a user creates a recipe with a free-text and a product ingredient, adds it to the list and sees the items; adds it again and sees that nothing is added; a user who is not a member cannot open it (PD-131, PD-135).

### Docs

- [ ] E18.20 Update `docs/architecture.md` (the `Recipes` context in Bounded contexts and Domain model, the key flow, backend and frontend structure, the HTTP API table and the list-deletion event) and the README (the feature and the `curl` examples of the new endpoints). Ask the product owner whether any development command added deserves a `make` target (PD-61). Set E18 to `Done` in `docs/epics/README.md`.
