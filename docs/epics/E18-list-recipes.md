# E18 — Recipes

**Goal:** every user keeps a recipe book: ideas of meals with their ingredients, each one free text or a catalog product. A recipe belongs to its owner and is shared with a secret link, so others can follow it, edit it and duplicate it. Any recipe can be copied to the items of a list the user picks, skipping what the list already has. Requested in [issue #73](https://github.com/joeljoanlopez/jolo-market/issues/73).

Delivered in two pull requests (PD-169): phase A is the backend and the API (E18.1 to E18.15), phase B the frontend, the end-to-end journey and the remaining docs (E18.16 to E18.26).

Related decisions: PD-2, PD-15, PD-22, PD-36, PD-42, PD-43, PD-44, PD-45, PD-80, PD-81, PD-132, PD-133, PD-135, PD-136, PD-137, PD-138, PD-139, PD-169, PD-170, PD-171, PD-172, PD-173, PD-174, PD-175, PD-176, PD-177, PD-178, PD-179, PD-180, PD-181. PD-131 and PD-134 were replaced before implementation.

## Acceptance criteria

- A user creates, renames and deletes their own recipes; the name has 1 to 80 characters (PD-132, PD-136). "Nueva receta" reveals the create form and the new recipe opens (PD-181); renaming is an inline form (PD-176).
- `/recipes` shows "my recipes" and "shared with me" (with the owner's username and, for list access, the list), each ordered by name ignoring case and accents, and is reached from "Recetas", the second entry of the bottom and top bars (PD-132, PD-138, PD-172).
- A recipe has free-text ingredients (1 to 120 characters) and catalog product ingredients picked with search-as-you-type, each with a quantity from 1 to 99; they can be added, have their quantity changed with a − / + stepper and be removed (PD-133, PD-175). The product suggestions have no "Ver todos los resultados" (PD-177).
- Adding a product already in the recipe adds to its quantity; above 99 is refused. The 51st ingredient is refused (PD-132, PD-133).
- A product that is no longer available stays in the recipe, flagged as unavailable (PD-22, PD-133).
- The owner shares a recipe with a secret link. A logged-in user who opens it gets the recipe saved as shared in their recipe book; opening it again, or opening the link of their own recipe, changes nothing. An unknown or regenerated link answers `404` (PD-136, PD-2).
- The owner and the recipients see and edit the same recipe, name and ingredients (PD-137, PD-43).
- Only the owner deletes the recipe (it disappears for everyone, `404` for the others), regenerates the link (recipients stay) and removes recipients. Deleting asks for confirmation inline (PD-137, PD-138, PD-42).
- A recipient can stop following a recipe and can follow it again with the link. The owner, the recipients and the list members can duplicate it into an independent recipe of their own with the same name, not shared and not linked, which then opens (PD-137, PD-171, PD-179).
- The owner links a recipe to lists they own or have joined, and unlinks it. The owner and the members of a linked list see and edit it, duplicate it and add it to their lists, but cannot delete it, link it or regenerate its link. Someone who joins the list later gets it; someone who leaves or is removed loses it unless they follow it by link; a member cannot stop following a recipe reached only through a list (PD-139).
- Deleting a list unlinks its recipes without deleting them; so does the recipe's owner leaving the list or being removed from it (PD-139, PD-170).
- Anyone who is neither owner, recipient nor member of a linked list gets `404` for a recipe (PD-136, PD-139, PD-15).
- "Añadir a la lista" asks which list, among the lists the user owns or has joined, and adds the ingredients with their quantities, skipping those with an unchecked equal item in that list (same product, or same text ignoring case) and the unavailable products. No list is chosen by default. It shows how many were added and skipped, with a "Ver la lista" link. Pressing it twice adds nothing the second time (PD-135, PD-138, PD-180).
- An open recipe refreshes itself like an open list, with a `304` while it has not changed (PD-174).
- A list page has a "Recetas" shortcut in its side panel, next to the receipts entry, that opens `/recipes?list=<listId>`, with that list already chosen for adding and the recipes linked to it shown first inside each group (PD-138, PD-139, PD-173, PD-178).
- A disabled user keeps their recipes (PD-36).
- All new copy is Spanish in `es.json` (PD-8).

## Tasks

A new bounded context `Recipes` (like `Receipts`, E10) holds the recipes. It reaches the other contexts only through ports of its Application layer. The bulk add belongs to ShoppingList, which owns the items and the rule of which ones are already present; Recipes calls it through a port (a technical choice, no new decision).

### Domain (Recipes)

- [x] E18.1 Add the `Recipe` aggregate with `RecipeName` (1–80 characters after trimming, PD-132), `Ingredient` (free text 1–120 or `ProductId`, quantity 1–99, PD-133), `ownerId`, `shareToken` and `Recipient`s (userId + joinedAt, owner excluded), as `ShoppingList` does (PD-136). Test through its public methods: named constructor, rename, add free-text and product ingredients, a repeated product adds to its quantity (above 99 → error), the 51st ingredient is refused, change quantity, remove an ingredient, unknown ingredient id → error.
- [x] E18.2 Add the sharing behavior: `join` is idempotent and a no-op for the owner, `leave` removes a recipient (the owner cannot, as `OwnerCannotLeave` in lists), `removeRecipient`, `regenerateShareToken` (recipients stay), and `duplicate` returning a new unshared, unlinked recipe owned by the duplicator with the same name and ingredients (PD-137, PD-171). Test each, including that a removed recipient can join again.
- [x] E18.3 Add `linkToList` and `unlinkFromList` to `Recipe` (a set of list ids, idempotent, PD-139). Test them.
- [x] E18.4 Add the ports `RecipeRepository` (`save` with the version check of PD-43, `remove`, `findById`, `findByShareToken`, `findByUser` owned or followed, `findLinkedToLists`, `unlinkList`) and `ShareTokenGenerator`, with in-memory fakes.
  - Note: the port has no `unlinkList`. Unlinking a deleted list (E18.9) loads each recipe from `findLinkedToLists` and drops the link through `RecipeUpdater`, so the version moves and the PD-43 check applies like any other change.

### Application (ShoppingList)

- [x] E18.5 Add the use case `EditItems/AddIngredients` to ShoppingList: it receives a batch of ingredients (free text or product id, quantity), applies PD-135 in one saved change through `ListUpdater` and returns the counts `added`, `alreadyInList` and `unavailable`. Test with the in-memory fakes: a missing ingredient is added with its quantity; a product or an equal text (trimmed, case-insensitive) already unchecked is skipped; a checked equal item does not count as present; an unavailable product is skipped (PD-22); a non-member gets `ShoppingListNotFound`.

### Application (Recipes)

- [x] E18.6 Add the ports `ListItems` (ShoppingList's `AddIngredients`, which also checks that the actor owns or has joined the list), `RecipeProductCatalog` (Catalog's `GetProductsHandler`: name, supermarket, price, availability) and `RecipeUserDirectory` (Identity's `FindUsernamesHandler`), each with a fake.
- [x] E18.7 Add the port `UserLists` (ShoppingList's `GetMyListsHandler` and `CheckListAccessHandler`: the lists the actor owns or has joined, and whether they can access one), with a fake. Access to a recipe is owner, recipient or a linked list among those (PD-139).
- [x] E18.8 Add the use cases `CreateRecipe`, `RenameRecipe`, `DeleteRecipe` (owner only), `JoinRecipe`, `LeaveRecipe`, `RemoveRecipient`, `RegenerateRecipeShareToken` and `DuplicateRecipe`, each with an explicit `actorId`, run through a `RecipeUpdater` that retries on a concurrent save like `ListUpdater` (PD-43). Test who can do what (PD-137, PD-139): an owner-only action by a recipient, a list member or a stranger gives `RecipeNotFound`; `LeaveRecipe` by someone who has only list access is refused, an unknown token gives `RecipeNotFound`; the owner, a recipient and a list member can duplicate (PD-171).
  - Note: removing a recipient who does not follow the recipe is a `404` (`RecipientNotFound`), like an unknown member of a list; `LeaveRecipe` by someone who reaches the recipe only through a list, or by the owner, is a `409` (`NotARecipient`, `OwnerCannotLeaveRecipe`), like `OwnerCannotLeave` of lists.
- [x] E18.9 Add `LinkRecipeToList` and `UnlinkRecipeFromList` (owner only; the list must be one the owner owns or has joined, else `404`) and `RemoveLinksOfList`, called when `ShoppingListDeleted` is handled the way Receipts does (PD-139). Add `UnlinkOwnerRecipesFromList`, called when ShoppingList tells that a member left a list or was removed from it (a new `ShoppingListMemberLeft` event of `ShoppingListEvents`, published by `LeaveList` and `RemoveMember`): it unlinks the recipes that member owns from that list (PD-170). Test: a member gets access, a member who leaves loses it, a removed link keeps the recipe, the owner leaving or being removed unlinks only their recipes.
- [x] E18.10 Add `AddIngredient`, `UpdateIngredient` (quantity) and `RemoveIngredient` for the owner, the recipients and the members of a linked list. Adding a product checks through `RecipeProductCatalog` that it exists and is available (`ProductNotAvailable`, 422), like items (PD-45).
- [x] E18.11 Add the queries `GetMyRecipes` (`mine` and `shared`, each with id, name, ingredient count, ordered by name ignoring case and accents, `shared` with the owner's username and, for list access, the lists, PD-132, PD-139) and `GetRecipe` (role, version, ingredients with product name, brand, supermarket, prices and `available` read fresh from the catalog, PD-22; `shareToken`, recipients and linked lists only for the owner, who also gets the names of the lists).
- [x] E18.12 Add `AddRecipeToList`: loads the recipe (owner, recipient or list member), calls `ListItems` with the chosen list and returns `{added, alreadyInList, unavailable}` (PD-135). Test: the recipe is not changed, a second call adds nothing, a list the actor does not own or has not joined gives `404`, a stranger to the recipe gives `404`.

### Infrastructure and API

- [x] E18.13 Add `DbalRecipeRepository` (`UPDATE … WHERE version = :loaded`, recipients and ingredients rewritten in the same transaction), `RandomShareTokenGenerator` and the Doctrine migration with the tables `recipe`, `recipe_recipient`, `recipe_list` and `recipe_ingredient`, foreign keys `ON DELETE CASCADE`. Test against MySQL like the other DBAL repositories.
- [x] E18.14 Add the adapters of the Recipes ports on the other contexts' application handlers, and extend `deptrac.yaml` only with the new `Recipes` layers, with no exception for cross-context imports.
- [x] E18.15 Add the endpoints, mapped to the use cases, with `404` for strangers, unknown ids and owner-only actions by recipients (PD-15) and `422` for invalid input: `GET`/`POST /api/recipes`, `POST /api/recipes/join/{token}` → `200 {id}`, `GET` (with the version as ETag and `304` for `If-None-Match`, PD-174)/`PATCH`/`DELETE /api/recipes/{id}`, `POST /api/recipes/{id}/share-token`, `DELETE /api/recipes/{id}/recipients/{userId}`, `POST /api/recipes/{id}/leave`, `PUT`/`DELETE /api/recipes/{id}/lists/{listId}` (link and unlink, `204`), `POST /api/recipes/{id}/duplicate` → `201 {id}`, `POST /api/recipes/{id}/ingredients`, `PATCH`/`DELETE …/ingredients/{ingredientId}` and `POST /api/recipes/{id}/add-to-list` with `{listId}` → `200 {added, alreadyInList, unavailable}`. Cover each with a controller test.

### Frontend (domain and infrastructure)

- [x] E18.16 Add the `features/recipes` feature with its domain types (recipe, ingredient, role, add-to-list result) and an HTTP client mapping the API DTOs, plus in-memory fakes for container tests (a fake that follows the PD-135 rule).

### Frontend (UI)

- [x] E18.17 Add "Recetas" as the second entry of the bottom and top bars, with a chef-hat icon, marking `/recipes/*` (PD-172), and the routes `/recipes`, `/recipes/:id` and `/recipes/join/:token` (PD-138). Test the menu entry and the route guard like the other logged-in routes.
  - Note: each route is added with its page (E18.18 `/recipes`, E18.19 `/recipes/:id`, E18.20 `/recipes/join/:token`); until then the logged-in not-found page answers them, behind the same guard.
- [x] E18.18 Add the recipe book page: "my recipes" and "shared with me" (with the owner), the create form revealed by "Nueva receta" that opens the new recipe (PD-181), the empty and error states, and a link to each recipe (PD-132, PD-138).
- [x] E18.19 Add the recipe page: rename with an inline form (PD-176), the ingredient list with a − / + quantity stepper and removal (PD-175), the form to add an ingredient as free text or as a product (reuse the search-as-you-type combobox of `ProductSuggestions`, PD-80, PD-81, without "Ver todos los resultados", PD-177), the "no disponible" flag (PD-22) and the 50-ingredient limit. The page polls the recipe with its ETag like an open list (PD-174).
  - Note: the add-item form of a list and its state hook (`useAddItemForm`) are shared with the recipe page; a recipe passes no "see all" link (PD-177; later replaced by PD-203, which adds it) and its own field label. At 50 ingredients the form gives way to a notice (PD-132).
- [x] E18.20 Add the sharing UI to the recipe page: the owner sees the link with copy, regenerate and the recipients with a remove button; a recipient by link sees "Dejar de seguir" (not those with only list access); the owner, recipients and list members can "Duplicar", which opens the copy (PD-171, PD-179); the owner deletes with the inline confirmation (PD-42, PD-137). Add the join page `/recipes/join/:token` like the list one.
- [x] E18.21 Add "Compartir con listas" to the owner's recipe page: the lists they own or have joined, each with a link/unlink toggle (PD-139); the "shared with me" entries show the list through which the recipe arrives.
- [x] E18.22 Add "Añadir a la lista" to the recipe page: a selector of the user's lists (from "My lists"), with none chosen by default (PD-180), the add action and the result with how many ingredients were added and how many skipped, per reason, and a "Ver la lista" link (PD-135, PD-138, PD-180). With `?list=<listId>` that list is already chosen and the recipe book shows the recipes linked to it first inside each group (PD-139, PD-178); an unknown or inaccessible id is ignored, as in PD-82.
  - Note: the recipe book keeps `?list=` in the links to each recipe, so the recipe page opens with that list chosen.
- [x] E18.23 Add the "Recetas" shortcut to the side panel of the list page, next to the receipts entry, that opens `/recipes?list=<listId>` (PD-138, PD-173). Test it in `ListPageContainer`.
- [x] E18.24 Add all the Spanish copy to `es.json`, with no hard-coded strings (PD-8).

### End to end

- [x] E18.25 Add `frontend/e2e/recipes.spec.ts`: a user creates a recipe with a free-text and a product ingredient, adds it to a chosen list and sees the items; adds it again and nothing is added; a second user opens the share link, edits the recipe and adds it to their list; the owner links the recipe to a list and a member of it sees it and loses it after leaving the list; a user with no access cannot open it (PD-136, PD-137, PD-135).

### Docs

- [x] E18.26 Update `docs/architecture.md` (the `Recipes` context in Bounded contexts and Domain model, the key flow, backend and frontend structure and the HTTP API table) and the README (the feature and the `curl` examples of the new endpoints). Ask the product owner whether any development command added deserves a `make` target (PD-61). Set E18 to `Done` in `docs/epics/README.md`.
  - Note: phase A (PD-169) already documents the backend: the `Recipes` context, its domain model, the key flow, the backend structure, the HTTP API table, the persistence tables and the README's "Recipes API". Phase B adds the frontend structure, the feature in the README and the `Done` status.
  - Note: phase B adds no development command, so there is no new `make` target to ask about (PD-61).
