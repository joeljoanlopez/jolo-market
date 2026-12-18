# E29 — Bought products first in list search

**Goal:** when the owner or a member of a shopping list types in its "Qué necesitas" field, the products already bought on that list's receipts come first, even when cheaper ones exist. Each carries a "Más comprado" or "Comprado recientemente" sticker, so the usual product is added without browsing the results. "Ver todos los resultados" keeps them in a "Ya comprado en esta lista" block. Requested in [issue #124](https://github.com/joeljoanlopez/jolo-market/issues/124).

Related decisions: PD-8, PD-15, PD-22, PD-33, PD-61, PD-80, PD-81, PD-82, PD-101, PD-103, PD-183, PD-243, PD-244, PD-245, PD-246. Open questions: none.

## Acceptance criteria

- A product counts as bought in a list only when it is linked to a line of a confirmed receipt linked to that list, dated within the last 6 months (Europe/Madrid). Drafts, receipts being read, unlinked lines, older receipts and receipts not linked to the list do not count (PD-243).
- A bought product goes first only when the usual search of the typed text finds it (bilingual, typo fallback, available only), and only when it matches the supermarket filter where there is one (PD-243).
- At most 3 bought products go first, ordered by the number of receipts that contain them, then the newest receipt date, then the search order. They go first even when cheaper products exist (PD-244).
- A bought product in 2 or more of those receipts shows "Más comprado". One in a single receipt shows "Comprado recientemente" (PD-244).
- Every owner and member of the list gets the same bought products. Anyone else gets `404` (PD-15, PD-243).
- In the "Qué necesitas" panel, the "Añadir «…» como texto" option stays first. Then come the bought products with their sticker, then the usual results without them, 10 products at most. With no bought product that fits, the panel is as before (PD-245).
- When the bought products cannot be read, the panel shows the usual results with no error (PD-245).
- A bought product is added from the panel by click or keyboard like any suggestion (PD-81, PD-245).
- On `/search?list=<listId>` with a list the user can access, page 1 shows "Ya comprado en esta lista" above the results with the bought products for the query and the chosen supermarket. They also keep their usual place, paging does not change, and they carry their sticker in both places. With no bought product there is no block (PD-246).
- `/search` without `list`, or with a list the user cannot access, does not change (PD-82, PD-246).
- All new copy is Spanish in `es.json` (PD-8).

## Tasks

The bought products come from the Receipts context, which knows which confirmed receipts are linked to a list and which product each line is linked to. It reaches Catalog's search only through its application query API, wrapped in a port of Receipts, as it already does with `ReceiptProductCatalog`. The frontend merges the bought products with the usual search (technical choices, no new decision).

### Catalog (application)

- [ ] E29.1 Let `SearchProductsQuery` take an optional list of product ids that restricts the search to those products, and pass it to `ProductSearchReadModel` and its Typesense adapter as a filter. Grouping, order, availability, the supermarket filter and the typo fallback are as without it (PD-22, PD-33, PD-101, PD-103). Test through `SearchProductsHandler` with the in-memory read model: only the given ids are returned, in the usual order, unavailable ones left out. Test the Typesense adapter against the test index: the filter is applied, and an empty list returns no product.

### Receipts (application)

- [ ] E29.2 Add the query `GetPurchasedProducts(actorId, listId, text, supermarket?)` (PD-243, PD-244). It answers `404` (`ReceiptListNotFound`) when the actor is neither owner nor member of the list (PD-15). It collects the products linked to lines of the confirmed receipts linked to the list whose date is within the last 6 months of the injected `Clock` (Europe/Madrid), counting each receipt once per product, with its newest receipt date. It asks a new port over Catalog's `SearchProductsHandler` which of them the text finds, and answers at most 3, ordered by receipt count, then newest date, then search order. Each carries the search result fields and a tag, `most_bought` for 2 or more receipts, else `recent`. Test with in-memory fakes: a draft, a receipt being read, an unlinked line, a receipt dated 6 months and a day ago, and a receipt not linked to the list do not count; a product in two lines of one receipt counts once; a product the text does not find is left out; the order and the tie on date; the limit of 3; the supermarket filter; a stranger gets `404`.

### Infrastructure and API

- [ ] E29.3 Add the DBAL read of the bought products of a list (confirmed receipts linked to it, the date range, product id, receipt count and newest date) and the adapter of the Catalog port, with no new exception in `deptrac.yaml`. Test the DBAL read against MySQL.
- [ ] E29.4 Add `GET /api/lists/{listId}/purchased-products?q=<text>&supermarket=<slug>` → `200 {items}`, each item with the product fields of `GET /api/products` plus `receiptCount`, `lastPurchasedOn` and `tag` (`most_bought` or `recent`). It answers `422` for a text under 2 characters, `404` for an unknown list or one the user is not in, and `502` when the search fails. Cover it with a controller test.

### Frontend (domain and infrastructure)

- [ ] E29.5 Add the purchase tag type and the client call `purchasedProducts(listId, text, supermarket?)` in `features/catalog` (`ProductCatalog`, `catalogApi`, the in-memory fake), mapping the DTO. Add a pure function in `features/shopping-list/domain` that builds the panel's product options from the bought products and the search page: the bought ones first, then the search results without them, 10 at most (PD-245). Test the deduplication, the limit and the case with no bought product.

### Frontend (UI)

- [ ] E29.6 Add a presentational `PurchaseTag` sticker ("Más comprado" or "Comprado recientemente", a `cva` variant per tag, theme tokens only). Show it next to the name of a tagged product in `ProductSuggestions` and in `ProductCard` (PD-244, PD-245, PD-246). Test that each tag shows its text and that an untagged product shows none.
- [ ] E29.7 Wire `ListPageContainer`: with the same text and debounce as the panel search, read the list's bought products, and show the options of E29.5 in `ProductSuggestions`. When that read fails, show the usual results with no error. Picking a bought product adds it like any suggestion (PD-81, PD-245). Test with the in-memory fakes: a bought product first with its sticker even when cheaper ones exist; 10 products in total with no duplicate; the failure fallback; adding a bought product by click and by keyboard.
- [ ] E29.8 Wire `SearchPageContainer`: when `list` names a list the user can access (PD-82), page 1 shows the "Ya comprado en esta lista" block above `ProductResultList` with the bought products for the query and the chosen supermarket, and every product of the page that is bought carries its sticker. Other pages, an empty answer, an inaccessible list and a failed read show no block. Each product of the block has "Añadir a la lista" like the results (PD-246). Test with the in-memory fakes.
- [ ] E29.9 Add the Spanish copy to `es.json`: "Más comprado", "Comprado recientemente" and "Ya comprado en esta lista", with no hard-coded strings (PD-8).

### End to end

- [ ] E29.10 Extend `frontend/e2e/lists.spec.ts` (or add `frontend/e2e/bought-products.spec.ts`): a user uploads a receipt from a list, links a line to a product that is not the cheapest for its name, and confirms it. Then they type that name in the list, see the product first with "Comprado recientemente", and add it. "Ver todos los resultados" then shows it in "Ya comprado en esta lista" with its sticker.

### Docs

- [ ] E29.11 Update `docs/architecture.md`: the new endpoint in the HTTP API, the Receipts query and its Catalog port, the product-id restriction of the search, a step in the key flow "Search and compare", and the frontend structure (the panel merge, `PurchaseTag`, the `/search?list=` block). Update the README: the feature in "What it does" and the `curl` example of the endpoint. The epic adds no development command, so no `make` target is needed (PD-61). Set E29 to `Done` in `docs/epics/README.md`.
