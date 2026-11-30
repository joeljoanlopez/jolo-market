# E18 — Recipes

**Goal:** every user keeps a recipe book: ideas of meals with their ingredients, each one free text or a catalog product. A recipe belongs to its owner and is shared with a secret link, so others can follow it, edit it and duplicate it. Any recipe can be copied to the items of a list the user picks, skipping what the list already has. Requested in [issue #73](https://github.com/joeljoanlopez/jolo-market/issues/73).

Related decisions: PD-2, PD-15, PD-22, PD-36, PD-42, PD-43, PD-44, PD-45, PD-80, PD-81, PD-132, PD-133, PD-135, PD-136, PD-137, PD-138. PD-131 and PD-134 were replaced before implementation.

## Acceptance criteria

- A user creates, renames and deletes their own recipes; the name has 1 to 80 characters (PD-132, PD-136).
- `/recipes` shows "my recipes" and "shared with me" (with the owner's username), each ordered by name ignoring case and accents, and is reached from a "Recetas" entry of the main menu (PD-132, PD-138).
- A recipe has free-text ingredients (1 to 120 characters) and catalog product ingredients picked with search-as-you-type, each with a quantity from 1 to 99; they can be added, have their quantity changed and be removed (PD-133).
- Adding a product already in the recipe adds to its quantity; above 99 is refused. The 51st ingredient is refused (PD-132, PD-133).
- A product that is no longer available stays in the recipe, flagged as unavailable (PD-22, PD-133).
- The owner shares a recipe with a secret link. A logged-in user who opens it gets the recipe saved as shared in their recipe book; opening it again, or opening the link of their own recipe, changes nothing. An unknown or regenerated link answers `404` (PD-136, PD-2).
- The owner and the recipients see and edit the same recipe, name and ingredients (PD-137, PD-43).
- Only the owner deletes the recipe (it disappears for everyone, `404` for the others), regenerates the link (recipients stay) and removes recipients. Deleting asks for confirmation inline (PD-137, PD-138, PD-42).
- A recipient can stop following a recipe and can follow it again with the link; and can duplicate it into an independent recipe of their own, not shared (PD-137).
- Anyone who is neither owner nor recipient gets `404` for a recipe (PD-136, PD-15).
- "Añadir a la lista" asks which list, among the lists the user owns or has joined, and adds the ingredients with their quantities, skipping those with an unchecked equal item in that list (same product, or same text ignoring case) and the unavailable products. It shows how many were added and skipped. Pressing it twice adds nothing the second time (PD-135, PD-138).
- A list page has a shortcut that opens `/recipes?list=<listId>` with that list already chosen for adding (PD-138).
- A disabled user keeps their recipes (PD-36).
- All new copy is Spanish in `es.json` (PD-8).

## Tasks

A new bounded context `Recipes` (like `Receipts`, E10) holds the recipes. It reaches the other contexts only through ports of its Application layer. The bulk add belongs to ShoppingList, which owns the items and the rule of which ones are already present; Recipes calls it through a port (a technical choice, no new decision).

### Domain (Recipes)

- [ ] E18.1 Add the `Recipe` aggregate with `RecipeName` (1–80 characters after trimming, PD-132), `Ingredient` (free text 1–120 or `ProductId`, quantity 1–99, PD-133), `ownerId`, `shareToken` and `Recipient`s (userId + joinedAt, owner excluded), as `ShoppingList` does (PD-136). Test through its public methods: named constructor, rename, add free-text and product ingredients, a repeated product adds to its quantity (above 99 → error), the 51st ingredient is refused, change quantity, remove an ingredient, unknown ingredient id → error.
- [ ] E18.2 Add the sharing behavior: `join` is idempotent and a no-op for the owner, `leave` removes a recipient (the owner cannot, as `OwnerCannotLeave` in lists), `removeRecipient`, `regenerateShareToken` (recipients stay), and `duplicate` returning a new unshared recipe owned by the duplicator with the same ingredients (PD-137). Test each, including that a removed recipient can join again.
- [ ] E18.3 Add the ports `RecipeRepository` (`save` with the version check of PD-43, `remove`, `findById`, `findByShareToken`, `findByUser` owned or followed) and `ShareTokenGenerator`, with in-memory fakes.

### Application (ShoppingList)

- [ ] E18.4 Add the use case `EditItems/AddIngredients` to ShoppingList: it receives a batch of ingredients (free text or product id, quantity), applies PD-135 in one saved change through `ListUpdater` and returns the counts `added`, `alreadyInList` and `unavailable`. Test with the in-memory fakes: a missing ingredient is added with its quantity; a product or an equal text (trimmed, case-insensitive) already unchecked is skipped; a checked equal item does not count as present; an unavailable product is skipped (PD-22); a non-member gets `ShoppingListNotFound`.

### Application (Recipes)

- [ ] E18.5 Add the ports `ListItems` (ShoppingList's `AddIngredients`, which also checks that the actor owns or has joined the list), `RecipeProductCatalog` (Catalog's `GetProductsHandler`: name, supermarket, price, availability) and `RecipeUserDirectory` (Identity's `FindUsernamesHandler`), each with a fake.
- [ ] E18.6 Add the use cases `CreateRecipe`, `RenameRecipe`, `DeleteRecipe` (owner only), `JoinRecipe`, `LeaveRecipe`, `RemoveRecipient`, `RegenerateRecipeShareToken` and `DuplicateRecipe`, each with an explicit `actorId`, run through a `RecipeUpdater` that retries on a concurrent save like `ListUpdater` (PD-43). Test who can do what (PD-137, PD-138): an owner-only action by a recipient or a stranger gives `RecipeNotFound`, an unknown token gives `RecipeNotFound`.
- [ ] E18.7 Add `AddIngredient`, `UpdateIngredient` (quantity) and `RemoveIngredient` for the owner and the recipients. Adding a product checks through `RecipeProductCatalog` that it exists and is available (`ProductNotAvailable`, 422), like items (PD-45).
- [ ] E18.8 Add the queries `GetMyRecipes` (`mine` and `shared`, each with id, name, ingredient count, ordered by name ignoring case and accents, `shared` with the owner's username, PD-132) and `GetRecipe` (role, ingredients with product name, brand, supermarket, prices and `available` read fresh from the catalog, PD-22; `shareToken` and recipients only for the owner).
- [ ] E18.9 Add `AddRecipeToList`: loads the recipe (owner or recipient), calls `ListItems` with the chosen list and returns `{added, alreadyInList, unavailable}` (PD-135). Test: the recipe is not changed, a second call adds nothing, a list the actor does not own or has not joined gives `404`, a stranger to the recipe gives `404`.

### Infrastructure and API

- [ ] E18.10 Add `DbalRecipeRepository` (`UPDATE … WHERE version = :loaded`, recipients and ingredients rewritten in the same transaction), `RandomShareTokenGenerator` and the Doctrine migration with the tables `recipe`, `recipe_recipient` and `recipe_ingredient`, foreign keys `ON DELETE CASCADE`. Test against MySQL like the other DBAL repositories.
- [ ] E18.11 Add the adapters of the Recipes ports on the other contexts' application handlers, and extend `deptrac.yaml` only with the new `Recipes` layers, with no exception for cross-context imports.
- [ ] E18.12 Add the endpoints, mapped to the use cases, with `404` for strangers, unknown ids and owner-only actions by recipients (PD-15) and `422` for invalid input: `GET`/`POST /api/recipes`, `POST /api/recipes/join/{token}` → `200 {id}`, `GET`/`PATCH`/`DELETE /api/recipes/{id}`, `POST /api/recipes/{id}/share-token`, `DELETE /api/recipes/{id}/recipients/{userId}`, `POST /api/recipes/{id}/leave`, `POST /api/recipes/{id}/duplicate` → `201 {id}`, `POST /api/recipes/{id}/ingredients`, `PATCH`/`DELETE …/ingredients/{ingredientId}` and `POST /api/recipes/{id}/add-to-list` with `{listId}` → `200 {added, alreadyInList, unavailable}`. Cover each with a controller test.

### Frontend (domain and infrastructure)

- [ ] E18.13 Add the `features/recipes` feature with its domain types (recipe, ingredient, role, add-to-list result) and an HTTP client mapping the API DTOs, plus in-memory fakes for container tests (a fake that follows the PD-135 rule).

### Frontend (UI)

- [ ] E18.14 Add the "Recetas" entry to the main menu and the routes `/recipes`, `/recipes/:id` and `/recipes/join/:token` (PD-138). Test the menu entry and the route guard like the other logged-in routes.
- [ ] E18.15 Add the recipe book page: "my recipes" and "shared with me" (with the owner), the create form, the empty and error states, and a link to each recipe (PD-132, PD-138).
- [ ] E18.16 Add the recipe page: rename, the ingredient list with quantity change and removal, the form to add an ingredient as free text or as a product (reuse the search-as-you-type combobox of `ProductSuggestions`, PD-80, PD-81), the "no disponible" flag (PD-22) and the 50-ingredient limit.
- [ ] E18.17 Add the sharing UI to the recipe page: the owner sees the link with copy, regenerate and the recipients with a remove button; a recipient sees "Dejar de seguir"; both can "Duplicar"; the owner deletes with the inline confirmation (PD-42, PD-137). Add the join page `/recipes/join/:token` like the list one.
- [ ] E18.18 Add "Añadir a la lista" to the recipe page: a selector of the user's lists (from "My lists"), the add action and the result with how many ingredients were added and how many skipped, per reason (PD-135, PD-138). With `?list=<listId>` that list is already chosen; an unknown or inaccessible id is ignored, as in PD-82.
- [ ] E18.19 Add the shortcut in the list page that opens `/recipes?list=<listId>` (PD-138). Test it in `ListPageContainer`.
- [ ] E18.20 Add all the Spanish copy to `es.json`, with no hard-coded strings (PD-8).

### End to end

- [ ] E18.21 Add `frontend/e2e/recipes.spec.ts`: a user creates a recipe with a free-text and a product ingredient, adds it to a chosen list and sees the items; adds it again and nothing is added; a second user opens the share link, edits the recipe and adds it to their list; a user with no access cannot open it (PD-136, PD-137, PD-135).

### Docs

- [ ] E18.22 Update `docs/architecture.md` (the `Recipes` context in Bounded contexts and Domain model, the key flow, backend and frontend structure and the HTTP API table) and the README (the feature and the `curl` examples of the new endpoints). Ask the product owner whether any development command added deserves a `make` target (PD-61). Set E18 to `Done` in `docs/epics/README.md`.
