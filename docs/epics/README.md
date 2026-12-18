# Epics

Progress tracking for jolo-market. Each epic file lists its tasks as checkboxes. Tick a box only when the task meets the [Definition of done](../../AGENTS.md#6-definition-of-done).

| Epic | Goal | Depends on | Status |
| --- | --- | --- | --- |
| [E0 — Foundation](E0-foundation.md) | Repo skeleton, tooling, CI, Docker dev environment | — | Done |
| [E1 — Catalog ingestion](E1-catalog-ingestion.md) | Catalog domain + Mercadona, Bonpreu i Esclat and Aldi adapters | E0 | Done |
| [E2 — Search & comparison](E2-search-and-comparison.md) | Search products and rank by unit price | E1 | Done |
| [E3 — Identity & access](E3-identity-and-access.md) | Admin-created users, activation link, mandatory TOTP 2FA, login | E0 | Done |
| [E4 — Shared shopping lists](E4-shared-shopping-lists.md) | Owned lists, join through secret link, members, items, totals, polling | E3 (E2 for product items) | Done |
| [E5 — Price history](E5-price-history.md) | Expose and chart price evolution | E1 | Done |
| [E6 — Self-hosting](E6-self-hosting.md) | Production compose, backups, operator docs | E0–E4 | Done |
| [E7 — Auto-deploy](E7-auto-deploy.md) | Optional self-update of the server after a merge to `main` with a green CI | E0 | Done |
| [E8 — Offline development environment](E8-offline-dev-environment.md) | Dummy catalog sources, price history backfill and dummy users, so dev works without internet | E1, E3, E5 | Done |
| [E9 — Makefile](E9-makefile.md) | `make` targets for the development stack and its checks; agents ask about new targets | E0, E7 | Done |
| [E10 — Receipts and spending](E10-receipts-and-spending.md) | Upload receipt photos to a list, read them with a local AI or OCR, link lines to products and track monthly spending | E2, E4, E6 | Done |
| [E11 — Dark mode](E11-dark-mode.md) | Dark theme that follows the system by default, with a Sistema / Claro / Oscuro selector in the header, stored in the browser | E0 | Done |
| [E12 — Path-filtered CI](E12-path-filtered-ci.md) | On branches, CI runs only the jobs the changed files affect; docs-only pull requests run no tests | E0, E7 | Done |
| [E12 — Product search in lists](E12-product-search-in-lists.md) | The add-item field of a list suggests catalog products while typing, so products are added without leaving the list | E2, E4 | Done |
| [E13 — Filter a list by supermarket](E13-filter-list-by-supermarket.md) | Chips above a list's items show only the products of one supermarket with its estimated total, kept in the URL | E4, E12 | Done |
| [E14 — Group a list by section](E14-list-sections.md) | A list shows its pending items grouped by store section, in a fixed order; sections come from the catalog category and any member can change them | E4, E13 | Done |
| [E15 — Product images in lists](E15-list-product-images.md) | Product items of a list and the add-item suggestions show the catalog image (48 px, link to the product page in the list); a broken image falls back to the placeholder everywhere | E2, E4, E12 | Done |
| [E16 — Bilingual search with Typesense](E16-bilingual-search.md) | Search in Spanish or Catalan finds every supermarket's products through a Typesense index with a Spanish ↔ Catalan dictionary, and falls back to typo-tolerant matching | E2, E6 | Done |
| [E17 — Totals count pending items only](E17-pending-totals.md) | Checking an item as bought lowers its supermarket's total and chip total; the totals count only what is still to buy | E4, E13 | Done |
| [E18 — Recipes](E18-list-recipes.md) | Each user keeps a recipe book (name plus free-text or product ingredients), shares recipes with a secret link and copies one to the items of a list they pick, skipping what is already there | E3, E4, E12 | Done |
| [E19 — Lidl in the catalog](E19-lidl-catalog.md) | Add Lidl as the fourth supermarket so its prices are compared with the other chains; starts with a spike on its data source | E1, E2, E13 | Blocked (question) |
| [E20 — La Sirena in the catalog](E20-lasirena-catalog.md) | Add La Sirena as the fifth supermarket so its prices are compared with the other chains; starts with a spike on its data source | E1, E2, E13, E19 | Blocked (question) |
| [E21 — Carrefour in the catalog](E21-carrefour-catalog.md) | Add Carrefour as the sixth supermarket so its prices are compared with the other chains; starts with a spike on its data source | E1, E2, E13, E19, E20 | Blocked (question) |
| [E22 — UI redesign](E22-ui-redesign.md) | Bottom bar on phones and top bar on PCs, a user menu, two-column list and search, compact list rows with a row menu, progress cards on the home and a deeper visual style; delivered in five phases | E2, E4, E5, E10, E11, E14, E15 | Done |
| [E23 — Receipts belong to a user](E23-personal-receipts.md) | A receipt belongs to its uploader, who shares it with a secret link and links it to lists; recipients and list members see, edit, confirm and duplicate it; spending per user and per list | E10, E18, E22 | Done |
| [E24 — Recipes from a photo](E24-recipe-from-photo.md) | Upload the photo of a recipe and the local AI reads its name and ingredients with their amounts; ingredients the user usually buys become that product with the packages needed, and a recipe can be added to a new list | E10, E18, E23 | Not started |
| [E25 — Suggestions](E25-suggestions.md) | Users send suggestions (typed or dictated with Whisper) that open a GitHub issue written by the local AI from the matching template; each user follows their own, admins see every issue of the repository | E3, E22 | Done |
| [E26 — Options sheet on the phone](E26-mobile-options-sheet.md) | On a phone, a "⋯" button in the header of a list, a recipe and a receipt opens their side panel in a bottom sheet, so its actions are reached without scrolling to the end | E18, E22, E23 | Done |
| [E27 — Retry the issue rewrite](E27-retry-issue-rewrite.md) | The worker retries the issue AI 3 times when it fails, and the author or an admin can press "Reintentar" on a suggestion whose issue stayed plain | E25 | Done |
| [E28 — Re-read a receipt](E28-reread-receipt.md) | Whoever can edit a draft receipt presses "Volver a leer" and the worker reads its photo again with the AI → OCR reader, replacing the draft; when nothing is read the previous draft is kept and the page says so | E10, E23, E26 | Done |
| [E29 — Bought products first in list search](E29-bought-products-first.md) | In a list's search, up to 3 products bought on its confirmed receipts of the last 6 months come first with a "Más comprado" or "Comprado recientemente" sticker, and `/search?list=` shows them in a "Ya comprado en esta lista" block | E10, E12, E23 | Not started |

E2 can be built before E3. Its endpoints are put behind login in task E3.21.

Status values: `Not started` · `In progress` · `Blocked (question)` · `Done`.

## Conventions

- Task ids are `E<epic>.<n>` (for example `E1.4`), so commits and questions can reference them.
- `Spike` tasks are time-boxed research. Their output is a written note in the epic, not production code.
- `❓` marks a task blocked by an [open question](../architecture.md#open-questions). Ask before starting it.
