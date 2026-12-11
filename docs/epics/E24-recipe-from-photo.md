# E24 — Recipes from a photo

**Goal:** a user uploads the photo of a recipe they saw (in a book, a magazine…) and gets a recipe of their own with its name and ingredients, read by the instance's local AI. Each ingredient keeps the amount the recipe asks for, and the ingredients the user usually buys come out as that exact product (the same flour of Bonpreu, the same chocolate), with the number of packages needed. The recipe can then be turned into a new shopping list in one step. Requested in [issue #107](https://github.com/joeljoanlopez/jolo-market/issues/107).

Delivered in two pull requests (PD-202): phase A is the backend, the API and the backup (E24.1 to E24.16), phase B the frontend, the end-to-end journey and the remaining docs (E24.17 to E24.25).

Related decisions: PD-15, PD-22, PD-45, PD-68, PD-69, PD-101, PD-103, PD-112, PD-113, PD-132, PD-133, PD-135, PD-136, PD-137, PD-138, PD-139, PD-171, PD-174, PD-175, PD-180, PD-181, PD-185, PD-186, PD-195, PD-196, PD-197, PD-198, PD-199, PD-200, PD-201, PD-202. Open questions: none.

## Acceptance criteria

- When the AI is configured (`RECEIPT_AI_BASE_URL`), `/recipes` has a "Receta desde foto" button next to "Nueva receta"; when it is not, the button is not shown and the upload endpoint answers `404` (PD-195).
- Uploading one JPEG, PNG or WebP photo of up to 10 MB creates at once a recipe owned by the user, named "Receta de una foto", in status reading, and opens it; another file type or a bigger file is rejected with a message (PD-195, PD-197).
- While a recipe is being read, the recipe page and the recipe book refresh themselves; renaming, editing its ingredients, duplicating it and adding it to a list answer `409`; the owner can delete it (PD-197).
- When the reading ends, the recipe has the name read (or keeps the provisional one) and the ingredients read in the photo's order, at most 50, each with its recipe amount (PD-197, PD-196).
- When the reading fails, the recipe stays empty with its provisional name and its page shows "No se pudo leer la foto" while it has no ingredients (PD-197).
- A read ingredient that fits a product linked in the confirmed receipts the user can access becomes that product: the available one in the most receipts, then the one of the newest receipt; otherwise it stays free text (PD-199).
- The quantity to buy of a product ingredient read from the photo is the recipe amount divided by the product's packaging, rounded up, between 1 and 99; it is 1 when the amount is not understood, its unit does not match or the packaging is unknown (PD-200).
- Every ingredient of any recipe shows its recipe amount, which whoever can edit the recipe sets, changes and clears (0 to 40 characters); changing it does not change the quantity to buy (PD-196, PD-200).
- The recipe page shows the photo to everyone who can open the recipe; deleting the recipe deletes the photo; duplicating it copies the photo; `deploy/backup.sh` saves the recipe photos (PD-198).
- "Añadir a la lista" has a last option "Nueva lista" that creates a list owned by the user named as the recipe, adds the ingredients by the rule of PD-135 and opens it, for any recipe (PD-201).
- Anyone who cannot open the recipe gets `404` for it and its photo (PD-15, PD-136, PD-139).
- No test reaches the network: the AI reader is tested against recorded AI answers (PD-112).
- All new copy is Spanish in `es.json` (PD-8).

## Tasks

The photo reading lives in the `Recipes` context, with its own reader port, photo storage and Messenger message, like `Receipts` (E10, E23); it does not import Receipts code. The purchase history comes from Receipts and the product fit and packaging from Catalog, each through a port of the Recipes Application layer over the other context's application query API. New lists are created by ShoppingList through the existing `ListItems`-style port (a technical choice, no new decision).

### Spike

- [ ] E24.1 Spike (half a day): send 3–4 recipe photos (Spanish and Catalan books, one with two columns or a handwritten note if available) to the product owner's vision model through the OpenAI-compatible API with `response_format` `json_schema`. Write the JSON schema (`name`, `ingredients: [{text, amount}]`) and the prompt (keep the text and amount as printed, one ingredient per entry, ignore the steps), and record the model, timings, image size and the answers in a note under this task. The photos (without copyrighted pages beyond the ingredient list) and the answers become the recorded fixtures of E24.9 in `backend/tests/Fixtures/Recipes/ai/` (PD-112, PD-195).
  - Needs **3–4 recipe photos** from the product owner.

### Domain (Recipes)

- [ ] E24.2 Add an optional `RecipeAmount` to `Ingredient` (0–40 characters after trimming, empty means none, PD-196): `addFreeTextIngredient` and `addProductIngredient` take it, and a new `changeIngredientAmount` sets or clears it without touching the quantity. Adding a product already in the recipe keeps the existing amount. `duplicate` copies the amounts. Test through the public methods.
- [ ] E24.3 Add the photo status to `Recipe` (PD-197, PD-198): a `fromPhoto` named constructor (owner, share token, photo type, status `reading`, name "Receta de una foto" passed in by the application), and `finishReading(?name, ingredients)` and `failReading()` which end the reading (read name kept only when valid, at most the first 50 ingredients, texts cut to 120 and amounts to 40, empty ones dropped). While reading, `rename`, every ingredient change and `duplicate` throw `RecipeStillReading` (409). A recipe made with the existing constructor has no photo and is never reading. `duplicate` keeps the photo type so the application copies the file. Test each rule.
- [ ] E24.4 Add the port `RecipePhotoStorage` (`store`, `read`, `copy`, `delete`) with an in-memory fake, and extend the `RecipeRepository` fake with the new fields.
- [ ] E24.5 Add the domain service `PurchaseQuantity` (PD-200): parses a recipe amount (number with a decimal comma or dot followed by `g`/`gr`/`kg`, `ml`/`cl`/`l`/`litro(s)`, `u`/`ud`/`uds`/`unidad(es)`, or a bare number as units) into thousandths of kg, L or units, and divides it by a packaging in the same unit (thousandths, as Catalog's `Packaging`), rounding up and clamping to 1–99. Test with a table: `1,5 kg` / 1 kg → 2; `500 g` / 1 kg → 1; `3` / 12 units → 1; `750 ml` / 33 cl ×6 → 1; `una pizca`, `200 g` / 1 L and an unknown packaging → 1; `10 kg` / 50 g → 99.

### Application (Receipts and Catalog query APIs)

- [ ] E24.6 Add to Receipts the query `GetPurchasedProducts(userId)`: for the confirmed receipts the user can access (the same set as the personal spending, PD-185, each once), every linked product with the number of receipts it appears in and the newest receipt date. Test with the in-memory fakes: drafts and receipts being read do not count, a receipt shared by link or through a list counts, a product twice in one receipt counts once, a receipt the user has a copy of (PD-186) counts once.
- [ ] E24.7 Add to Catalog the query `FindMatchingProducts(text, productIds)`: which of the given products the catalog search of `text` finds (PD-101, PD-103), with each product's availability and packaging. Test against the search adapter used in the existing search tests (bilingual: "harina" finds "Farina de blat"; a non-matching product is left out).

### Application (Recipes)

- [ ] E24.8 Add the ports `PurchaseHistory` (over E24.6), `ProductMatcher` (over E24.7) and `RecipeReader` (photo → name and ingredients with text and amount, or a failure), each with a fake, and the application service `UsualProductPicker` (PD-199): the fitting available products, most receipts first, then newest date, then product id for a stable order. Test: never-bought text stays free text; two fitting products pick the one in more receipts; a tie picks the newest; an unavailable product is never picked.
- [ ] E24.9 Add the use case `CreateRecipeFromPhoto`: checks the photo (JPEG, PNG or WebP by content, up to 10 MB, else `422`, PD-197), answers `404` when the reader is not configured (PD-195), stores the photo, saves the recipe in status reading and dispatches a `ReadRecipePhoto` message. Add `ReadRecipePhotoHandler`: reads the photo through `RecipeReader`, picks the usual product of each ingredient (E24.8) for the owner, works out the quantity with `PurchaseQuantity` (E24.5) and calls `finishReading`, or `failReading` on a reader failure, through `RecipeUpdater` (PD-43). Test: a read ingredient becomes the usual product with its computed quantity; the 51st read ingredient is dropped; a failure leaves an empty recipe with the provisional name; a recipe deleted while reading is ignored.
- [ ] E24.10 Add `ChangeIngredientAmount` (whoever can edit, PD-196) and accept an optional `amount` in `AddIngredient`. Make every editing use case, `DuplicateRecipe` and `AddRecipeToList` answer `RecipeStillReading` (409) while reading (PD-197); `DuplicateRecipe` copies the photo through `RecipePhotoStorage` (PD-198), and `DeleteRecipe` deletes it.
- [ ] E24.11 Add `GetRecipePhoto` (anyone who can open the recipe, else `RecipeNotFound`, PD-198) and extend `GetRecipe` with `status` (`ready`, `reading`, `failed`), `hasPhoto` and each ingredient's `amount`, and `GetMyRecipes` with each summary's `status` and a top-level `canReadPhotos` (PD-195).
- [ ] E24.12 Add `AddRecipeToNewList` (PD-201): any user who can add the recipe to a list gets a new list they own, named as the recipe, created through a new ShoppingList port method over its `CreateList` handler, with the ingredients added by `ListItems` (PD-135); it answers the new list id and the counts. Test: the list is created and owned by the actor, the ingredients are added, unavailable products are skipped, a stranger gets `404`, a recipe being read gets `409` and no list is created.

### Infrastructure and API

- [ ] E24.13 Add the Doctrine migration (`recipe.status`, `recipe.photo_type`, `recipe_ingredient.amount`) and update `DbalRecipeRepository`; add `FilesystemRecipePhotoStorage` in a new `recipes` volume (`RECIPE_STORAGE_DIR`, default `/var/recipes`, mounted in `php` and `worker`) and the Messenger routing of `ReadRecipePhoto` to the async transport. Test the repository against MySQL and the storage on a temp dir.
- [ ] E24.14 Add `OpenAiCompatibleRecipeReader` on the `RECEIPT_AI_*` variables (PD-113): sends the photo as a JPEG data URL with the size chosen in E24.1, the schema and the prompt of E24.1, `temperature` 0, one attempt; a network error, a timeout, a non-2xx answer or JSON that does not match the schema is a failure. Add a `NullRecipeReader` used when `RECEIPT_AI_BASE_URL` is empty. Test against the recorded answers of E24.1 with a mocked HTTP client.
- [ ] E24.15 Add the adapters `ReceiptsPurchaseHistory` and `CatalogProductMatcher`, with no new exception in `deptrac.yaml`. Add the endpoints, mapped to the use cases, with `404` for strangers (PD-15): `POST /api/recipes/from-photo` (multipart `photo`) → `201 {id}` (`404` when the AI is not configured, `422` for an invalid photo); `GET /api/recipes/{id}/photo`; `amount` in `POST /api/recipes/{id}/ingredients` and in `PATCH …/ingredients/{ingredientId}`; `POST /api/recipes/{id}/add-to-new-list` → `201 {listId, added, alreadyInList, unavailable}`; `409` for a recipe being read; and the new fields of `GET /api/recipes` and `GET /api/recipes/{id}`. Cover each with a controller test.
- [ ] E24.16 Make `deploy/backup.sh` archive the `recipes` volume (`jolo-market-<UTC timestamp>-recipes.tar.gz`) next to the receipts one (PD-198), with its bats test, and document the restore in the README. Document phase A in `docs/architecture.md` (Recipes domain model, ports, key flow, HTTP API, persistence, runtime volume and `RECIPE_STORAGE_DIR`) and the README (the recipes API `curl` examples and the variable).

### Frontend (domain and infrastructure)

- [ ] E24.17 Extend `features/recipes` with the new fields (recipe `status`, `hasPhoto`, ingredient `amount`, book `canReadPhotos`) and the client calls (upload from photo, photo URL, change amount, add to a new list), with the in-memory fakes.

### Frontend (UI)

- [ ] E24.18 Add "Receta desde foto" to the recipe book, next to "Nueva receta", only when `canReadPhotos` (PD-195): a file picker that uploads the photo, shows the `422` message for a wrong type or size and opens the new recipe (PD-197). Recipes being read show "Leyendo foto…" in the book, which refreshes while one is being read.
- [ ] E24.19 Show the reading state on the recipe page: "Leyendo foto…" with the editing, duplicate and add-to-list actions disabled while reading, the page refreshing as in PD-174, and "No se pudo leer la foto" when the reading failed and the recipe has no ingredients (PD-197).
- [ ] E24.20 Show the photo on the recipe page when it has one (PD-198), with an accessible text, and open it at full size on click, like the receipt photo.
- [ ] E24.21 Show each ingredient's recipe amount and let it be set, changed and cleared inline (0–40 characters), and add an optional amount field to the add-ingredient form of the recipe page (PD-196). The quantity stepper does not change (PD-175).
- [ ] E24.22 Add "Nueva lista" as the last option of the list selector of "Añadir a la lista" (PD-201): it calls `add-to-new-list` and opens the new list.
  - Note: since E26 the recipe's side panel opens on a phone from the header's "⋯" sheet (PD-219). Opening the new list must also close that sheet (PD-220), through the `close` that `OptionsSheet` gives its content; test it on a phone. E26.3 left this out because "Nueva lista" did not exist yet.
- [ ] E24.23 Add all the Spanish copy to `es.json`, with no hard-coded strings (PD-8).

### End to end

- [ ] E24.24 Extend `frontend/e2e/recipes.spec.ts`, with the stack's AI pointed at a recorded stub (or the reader faked in the e2e environment, decided in E24.14): a user with a confirmed receipt that links a flour product uploads a recipe photo, sees the recipe being read and then its name and ingredients, the flour as that product with the computed quantity and the rest as free text; edits an amount; adds the recipe to a new list and sees the list with the items; a user with no access cannot open the recipe or its photo.

### Docs

- [ ] E24.25 Update `docs/architecture.md` (frontend structure of `features/recipes`) and the README (the feature). Ask the product owner whether any development command added deserves a `make` target (PD-61). Set E24 to `Done` in `docs/epics/README.md`.
