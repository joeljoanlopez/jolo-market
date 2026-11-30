# E21 — Carrefour in the catalog

**Goal:** a user (`USER`) compares Carrefour prices with Mercadona, Bonpreu i Esclat, Aldi, Lidl and La Sirena in search, filters and lists, because Carrefour is the sixth supermarket of the catalog ([issue #87](https://github.com/joeljoanlopez/jolo-market/issues/87)). Its data source is unknown, so the epic starts with a spike and the adapter waits for the product owner's acceptance.

Related decisions: PD-1, PD-20, PD-22, PD-23, PD-24, PD-25, PD-29, PD-53, PD-79, PD-91, PD-148, PD-149, PD-150, PD-151. Open questions: OQ-15.

## Acceptance criteria

- The product owner accepts a Carrefour data source before any adapter is written. If there is no viable source, the epic ends with the spike note (PD-148).
- `bin/console app:catalog:ingest --supermarket=carrefour` imports Carrefour products with a unit price (or "no unit price") and appends one `PriceSnapshot` per product seen, with the rules of E1 (PD-23, PD-25, PD-29).
- Search ranks Carrefour products together with the other chains by unit price, and the supermarket filter offers Carrefour.
- Carrefour shows with its blue badge and chip in the light and the dark theme, with AA contrast (PD-149).
- A Carrefour product can be added to a list and counts in the list's per-supermarket chips and totals (E13, E17).
- Each Carrefour product has a section (PD-91), or "Otros" when its category is not mapped.
- `carrefour` is in the default of `ENABLED_SUPERMARKETS`; an instance whose `.env` does not list it imports and shows nothing of Carrefour (PD-24, PD-150).
- In development, ingestion works offline with a dummy Carrefour source whose products overlap with the other chains (PD-53).
- No test makes a real network call.

## Tasks

### Spike

- [ ] E21.1 **Spike Carrefour**: find what `carrefour.es` (and any public Carrefour source) exposes in Spain: full catalog or only offers, prices, packaging and size formats, categories, images, price differences by region or postal code, `robots.txt`, terms of use and rate limits. Write the findings under "Spike notes".
  - Note: `carrefour.es` is not reachable from the Claude cloud environment, so the spike has to be run from a developer machine or the product owner's network. Raw responses stay out of the repository.
- [ ] E21.2 ❓ OQ-15: the product owner accepts or rejects the source and answers OQ-15. Record the answers as new PD-n and move OQ-15 out of Open questions. With no viable source, mark the remaining tasks as dropped and set the epic to `Done` with the spike note.

### Persistence

- [ ] E21.3 Add a migration that seeds `carrefour` / "Carrefour" in the `supermarket` table (PD-148). Test: after migrating, the supermarket exists and the other five rows are unchanged.

### Development environment

- [ ] E21.4 Add a dummy Carrefour source (`DummyCatalog`, PD-53) with 30 to 40 products in several categories, many comparable with the other chains' products at different prices, and every case the dummy chains have (kg, L, unit, packs, no unit price, approximate size with a reference price, one malformed product). Data depends only on the day, and one or two products are missing one day out of five. Wire it in `catalog.yaml` and update the dev tests (`DummyCatalogSourceTest`, `DevCatalogIngestionTest`, `BackfillCatalogConsoleCommandTest`).

### Domain and application

- [ ] E21.5 ❓ OQ-15: Add Carrefour rules to `SectionMapping` (`CHAIN_RULES['carrefour']`) from the categories found in the spike, by longest matching prefix (PD-91). A product with no or an unknown category is in "Otros". Check with `app:catalog:unmapped-categories`.
- [ ] E21.6 ❓ OQ-15: Add the Carrefour size formats found in the spike to the `PackagingParser` table-driven test, and make the parser pass them. Unparseable sizes still yield "no unit price".

### Infrastructure — source

- [ ] E21.7 ❓ OQ-15: Write `CarrefourCatalogSource` against fixtures recorded in `backend/tests/Fixtures/Carrefour/`, mapping them to `SourceProduct` (PD-23 skip of malformed products, PD-29 reference price for approximate sizes, PD-26 User-Agent unless the spike says otherwise) with the shared HTTP concerns of E1.19. No test reaches the network.
- [ ] E21.8 ❓ OQ-15: Wire the adapter in `catalog.yaml` (with its test-environment fake) and add `carrefour` to the default `ENABLED_SUPERMARKETS` in `backend/.env` and `backend/.env.test` (PD-150). Test: `CatalogConfigurationCheck` accepts `carrefour`, and `app:catalog:ingest --supermarket=carrefour` imports through the fake.

### Frontend

- [ ] E21.9 Add the `carrefour` color tokens in `index.css` (a bright blue, about `#0060b8`, with a white foreground and clearly lighter than Aldi's navy, and the AA dark-theme variant, PD-149), the `carrefour` and `carrefour-foreground` classes in `cn.ts`, and the `carrefour` badge in `SupermarketBadge`. Tests: the badge renders the Carrefour classes and `theme.test.ts` checks the AA contrast in both themes.
- [ ] E21.10 Test that the search `SupermarketFilter` and the list supermarket chips (E13) show a Carrefour option, with its total counting pending items only (E17), when the API returns `carrefour`.

### End to end

- [ ] E21.11 Add Carrefour products to `backend/tests/Fixtures/e2e/catalog.sql` and write a Playwright journey: search a product sold by Carrefour and another chain, see both ranked by unit price with the Carrefour badge, filter by Carrefour, add the Carrefour product to a list and see the Carrefour chip with its total.

### Docs

- [ ] E21.12 Update `docs/architecture.md` (supermarket slugs, seeds, `ENABLED_SUPERMARKETS`, source description) and the README (supermarket list, dummy catalog, `ENABLED_SUPERMARKETS` with a note that existing instances must add `carrefour`, PD-150). Keep the epic index status up to date.

## Spike notes

To be written by E21.1.
