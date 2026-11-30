# E20 — La Sirena in the catalog

**Goal:** a user (`USER`) compares La Sirena prices with Mercadona, Bonpreu i Esclat, Aldi and Lidl in search, filters and lists, because La Sirena is the fifth supermarket of the catalog ([issue #75](https://github.com/joeljoanlopez/jolo-market/issues/75)). Its data source is unknown, so the epic starts with a spike and the adapter waits for the product owner's acceptance.

Related decisions: PD-1, PD-20, PD-22, PD-23, PD-24, PD-25, PD-29, PD-53, PD-79, PD-91, PD-144, PD-145, PD-146, PD-147. Open questions: OQ-14.

## Acceptance criteria

- The product owner accepts a La Sirena data source before any adapter is written. If there is no viable source, the epic ends with the spike note (PD-144).
- `bin/console app:catalog:ingest --supermarket=lasirena` imports La Sirena products with a unit price (or "no unit price") and appends one `PriceSnapshot` per product seen, with the rules of E1 (PD-23, PD-25, PD-29).
- Search ranks La Sirena products together with the other chains by unit price, and the supermarket filter offers La Sirena.
- La Sirena shows with its red badge and chip in the light and the dark theme, with AA contrast (PD-145).
- A La Sirena product can be added to a list and counts in the list's per-supermarket chips and totals (E13, E17).
- Each La Sirena product has a section (PD-91), or "Otros" when its category is not mapped.
- `lasirena` is in the default of `ENABLED_SUPERMARKETS`; an instance whose `.env` does not list it imports and shows nothing of La Sirena (PD-24, PD-146).
- In development, ingestion works offline with a dummy La Sirena source whose products overlap with the other chains (PD-53).
- No test makes a real network call.

## Tasks

### Spike

- [ ] E20.1 **Spike La Sirena**: find what `lasirena.es` (and any public La Sirena source) exposes in Spain: full catalog or only offers, prices, packaging and size formats, categories, images, price differences by region or postal code, `robots.txt`, terms of use and rate limits. Write the findings under "Spike notes".
  - Note: `lasirena.es` is not reachable from the Claude cloud environment, so the spike has to be run from a developer machine or the product owner's network. Raw responses stay out of the repository.
- [ ] E20.2 ❓ OQ-14: the product owner accepts or rejects the source and answers OQ-14. Record the answers as new PD-n and move OQ-14 out of Open questions. With no viable source, mark the remaining tasks as dropped and set the epic to `Done` with the spike note.

### Persistence

- [ ] E20.3 Add a migration that seeds `lasirena` / "La Sirena" in the `supermarket` table (PD-144). Test: after migrating, the supermarket exists and the other four rows are unchanged.

### Development environment

- [ ] E20.4 Add a dummy La Sirena source (`DummyCatalog`, PD-53) with 30 to 40 products in several categories, many comparable with the other chains' products at different prices, and every case the dummy chains have (kg, L, unit, packs, no unit price, approximate size with a reference price, one malformed product). Data depends only on the day, and one or two products are missing one day out of five. Wire it in `catalog.yaml` and update the dev tests (`DummyCatalogSourceTest`, `DevCatalogIngestionTest`, `BackfillCatalogConsoleCommandTest`).

### Domain and application

- [ ] E20.5 ❓ OQ-14: Add La Sirena rules to `SectionMapping` (`CHAIN_RULES['lasirena']`) from the categories found in the spike, by longest matching prefix (PD-91). A product with no or an unknown category is in "Otros". Check with `app:catalog:unmapped-categories`.
- [ ] E20.6 ❓ OQ-14: Add the La Sirena size formats found in the spike to the `PackagingParser` table-driven test, and make the parser pass them. Unparseable sizes still yield "no unit price".

### Infrastructure — source

- [ ] E20.7 ❓ OQ-14: Write `La SirenaCatalogSource` against fixtures recorded in `backend/tests/Fixtures/La Sirena/`, mapping them to `SourceProduct` (PD-23 skip of malformed products, PD-29 reference price for approximate sizes, PD-26 User-Agent unless the spike says otherwise) with the shared HTTP concerns of E1.19. No test reaches the network.
- [ ] E20.8 ❓ OQ-14: Wire the adapter in `catalog.yaml` (with its test-environment fake) and add `lasirena` to the default `ENABLED_SUPERMARKETS` in `backend/.env` and `backend/.env.test` (PD-146). Test: `CatalogConfigurationCheck` accepts `lasirena`, and `app:catalog:ingest --supermarket=lasirena` imports through the fake.

### Frontend

- [ ] E20.9 Add the `lasirena` color tokens in `index.css` (red with a white foreground, and the AA dark-theme variant, PD-145), the `lasirena` and `lasirena-foreground` classes in `cn.ts`, and the `lasirena` badge in `SupermarketBadge`. Tests: the badge renders the La Sirena classes and `theme.test.ts` checks the AA contrast in both themes.
- [ ] E20.10 Test that the search `SupermarketFilter` and the list supermarket chips (E13) show a La Sirena option, with its total counting pending items only (E17), when the API returns `lasirena`.

### End to end

- [ ] E20.11 Add La Sirena products to `backend/tests/Fixtures/e2e/catalog.sql` and write a Playwright journey: search a product sold by La Sirena and another chain, see both ranked by unit price with the La Sirena badge, filter by La Sirena, add the La Sirena product to a list and see the La Sirena chip with its total.

### Docs

- [ ] E20.12 Update `docs/architecture.md` (supermarket slugs, seeds, `ENABLED_SUPERMARKETS`, source description) and the README (supermarket list, dummy catalog, `ENABLED_SUPERMARKETS` with a note that existing instances must add `lasirena`, PD-146). Keep the epic index status up to date.

## Spike notes

To be written by E20.1.
