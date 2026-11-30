# E19 — Lidl in the catalog

**Goal:** a user (`USER`) compares Lidl prices with Mercadona, Bonpreu i Esclat and Aldi in search, filters and lists, because Lidl is the fourth supermarket of the catalog ([issue #76](https://github.com/joeljoanlopez/jolo-market/issues/76)). Lidl Spain has no grocery delivery shop, so the epic starts with a spike on its data source and the adapter waits for the product owner's acceptance.

Related decisions: PD-1, PD-20, PD-22, PD-23, PD-24, PD-25, PD-29, PD-53, PD-79, PD-91, PD-140, PD-141, PD-142, PD-143. Open questions: OQ-13.

## Acceptance criteria

- The product owner accepts a Lidl data source before any adapter is written. If there is no viable source, the epic ends with the spike note (PD-140).
- `bin/console app:catalog:ingest --supermarket=lidl` imports Lidl products with a unit price (or "no unit price") and appends one `PriceSnapshot` per product seen, with the rules of E1 (PD-23, PD-25, PD-29).
- Search ranks Lidl products together with the other chains by unit price, and the supermarket filter offers Lidl.
- Lidl shows with its yellow badge and chip in the light and the dark theme, with AA contrast (PD-141).
- A Lidl product can be added to a list and counts in the list's per-supermarket chips and totals (E13, E17).
- Each Lidl product has a section (PD-91), or "Otros" when its category is not mapped.
- `lidl` is in the default of `ENABLED_SUPERMARKETS`; an instance whose `.env` does not list it imports and shows nothing of Lidl (PD-24, PD-142).
- In development, ingestion works offline with a dummy Lidl source whose products overlap with the other chains (PD-53).
- No test makes a real network call.

## Tasks

### Spike

- [ ] E19.1 **Spike Lidl**: find what `lidl.es` (and any public Lidl source) exposes in Spain: full catalog or only weekly offers and non-food, prices, packaging and size formats, categories, images, price differences by region or postal code, `robots.txt`, terms of use and rate limits. Write the findings under "Spike notes".
  - Note: `lidl.es` is not reachable from the Claude cloud environment, so the spike has to be run from a developer machine or the product owner's network. Raw responses stay out of the repository.
- [ ] E19.2 ❓ OQ-13: the product owner accepts or rejects the source and answers OQ-13. Record the answers as new PD-n and move OQ-13 out of Open questions. With no viable source, mark the remaining tasks as dropped and set the epic to `Done` with the spike note.

### Persistence

- [ ] E19.3 Add a migration that seeds `lidl` / "Lidl" in the `supermarket` table (PD-140). Test: after migrating, the supermarket exists and the other three rows are unchanged.

### Development environment

- [ ] E19.4 Add a dummy Lidl source (`DummyCatalog`, PD-53) with 30 to 40 products in several categories, many comparable with the other chains' products at different prices, and every case the dummy chains have (kg, L, unit, packs, no unit price, approximate size with a reference price, one malformed product). Data depends only on the day, and one or two products are missing one day out of five. Wire it in `catalog.yaml` and update the dev tests (`DummyCatalogSourceTest`, `DevCatalogIngestionTest`, `BackfillCatalogConsoleCommandTest`).

### Domain and application

- [ ] E19.5 ❓ OQ-13: Add Lidl rules to `SectionMapping` (`CHAIN_RULES['lidl']`) from the categories found in the spike, by longest matching prefix (PD-91). A product with no or an unknown category is in "Otros". Check with `app:catalog:unmapped-categories`.
- [ ] E19.6 ❓ OQ-13: Add the Lidl size formats found in the spike to the `PackagingParser` table-driven test, and make the parser pass them. Unparseable sizes still yield "no unit price".

### Infrastructure — source

- [ ] E19.7 ❓ OQ-13: Write `LidlCatalogSource` against fixtures recorded in `backend/tests/Fixtures/Lidl/`, mapping them to `SourceProduct` (PD-23 skip of malformed products, PD-29 reference price for approximate sizes, PD-26 User-Agent unless the spike says otherwise) with the shared HTTP concerns of E1.19. No test reaches the network.
- [ ] E19.8 ❓ OQ-13: Wire the adapter in `catalog.yaml` (with its test-environment fake) and add `lidl` to the default `ENABLED_SUPERMARKETS` in `backend/.env` and `backend/.env.test` (PD-142). Test: `CatalogConfigurationCheck` accepts `lidl`, and `app:catalog:ingest --supermarket=lidl` imports through the fake.

### Frontend

- [ ] E19.9 Add the `lidl` color tokens in `index.css` (yellow with a dark foreground, and the AA dark-theme variant, PD-141), the `lidl` and `lidl-foreground` classes in `cn.ts`, and the `lidl` badge in `SupermarketBadge`. Tests: the badge renders the Lidl classes and `theme.test.ts` checks the AA contrast in both themes.
- [ ] E19.10 Test that the search `SupermarketFilter` and the list supermarket chips (E13) show a Lidl option, with its total counting pending items only (E17), when the API returns `lidl`.

### End to end

- [ ] E19.11 Add Lidl products to `backend/tests/Fixtures/e2e/catalog.sql` and write a Playwright journey: search a product sold by Lidl and another chain, see both ranked by unit price with the Lidl badge, filter by Lidl, add the Lidl product to a list and see the Lidl chip with its total.

### Docs

- [ ] E19.12 Update `docs/architecture.md` (supermarket slugs, seeds, `ENABLED_SUPERMARKETS`, source description) and the README (supermarket list, dummy catalog, `ENABLED_SUPERMARKETS` with a note that existing instances must add `lidl`, PD-142). Keep the epic index status up to date.

## Spike notes

To be written by E19.1.
