# Architecture

This document is the technical source of truth. If the code and this document disagree, raise it as a question. Do not silently pick one.

## Contents

1. [Product decisions](#product-decisions)
2. [Stack](#stack)
3. [Architecture style](#architecture-style)
4. [Bounded contexts](#bounded-contexts)
5. [Domain model](#domain-model)
6. [Backend structure](#backend-structure)
7. [Frontend structure](#frontend-structure)
8. [Key flows](#key-flows)
9. [HTTP API (draft)](#http-api-draft)
10. [Persistence](#persistence)
11. [Testing strategy](#testing-strategy)
12. [Runtime and deployment](#runtime-and-deployment)
13. [Open questions](#open-questions)

---

## Product decisions

Decisions confirmed by the product owner. Changing any of them requires asking first.

| ID | Decision |
| --- | --- |
| PD-1 | MVP supermarkets: **Mercadona, Bonpreu i Esclat, Aldi**. Each chain is a separate adapter; more chains come later. |
| PD-2 | **User accounts with login.** A shopping list has an **owner** and **members**. It is shared through a **secret link** (unguessable token). Opening the link **requires being logged in** and makes the user a member, so the list appears in their "My lists". The owner sees the members, can remove them and can **regenerate the link** (the old one stops working). *(Supersedes the original "no accounts" decision.)* |
| PD-3 | Comparison is **search + unit price**: a search returns products from every chain, ranked by price per kg / L / unit. There is **no cross-chain product matching** (no EAN grouping). |
| PD-4 | A list item is either **free text** ("leche") or a **concrete product** of a supermarket. Product items show price and contribute to an **estimated total per supermarket**. |
| PD-5 | **One postal code per instance**, set in `.env`. Ingestion fetches prices for that location only. |
| PD-6 | **Price history is stored**: each ingestion run writes dated price snapshots. |
| PD-7 | Collaboration uses **polling** (~5 s) while a list is open. No WebSockets or Mercure. |
| PD-8 | UI language is **Spanish**, with all copy in translation files (i18n ready). Code, comments and technical docs are **English**. |
| PD-9 | The instance is **closed**: the whole app (search included) requires login. There is no self sign-up. *(Supersedes the original "open instance" decision.)* |
| PD-10 | It is a **web app** (SPA). No native mobile app for now. |
| PD-11 | Environment files: the **backend follows the Symfony convention**. `backend/.env` (and `.env.test`) is committed with non-secret defaults. Real values and secrets go in `backend/.env.local`, which is ignored. The **root `.env`** used by Docker Compose is ignored, and a committed `.env.example` documents it. |
| PD-12 | **Users are created by an admin** of the platform. Users log in with a **username** (no email is stored or sent). Creating a user generates a **one-time activation link** that expires. The admin passes it to the user by any channel, and the user sets their password through it on first access. |
| PD-13 | **TOTP two-factor authentication is mandatory for every user.** It is configured on first access, right after setting the password, and nobody can use the app without it. |
| PD-14 | Roles: `ADMIN` (manages users and can also use the app) and `USER`. **First admin (setup):** while the platform has **no users**, the SPA redirects to `/setup`. Using it requires a **one-time setup code** that the backend prints in the container logs at startup, so whoever reaches the URL first cannot take over the instance. After entering the code and a username, the normal activation flow follows (password + TOTP). Once a user exists, `/setup` and its endpoints answer `404` forever. |
| PD-15 | Admin areas are **hidden in the frontend** for non-admins: no links, menu entries or buttons are rendered. If a non-admin still reaches an admin route or endpoint, the API answers `404` and the SPA shows the not-found page. The real protection is the backend; hiding is UX only. |
| PD-16 | Backend runtime: **PHP 8.5** and **MySQL 9.7 LTS** (newest stable PHP branch and newest MySQL LTS when E0 started). *(Supersedes the original PHP 8.4 and MySQL 8.4 LTS choice.)* |
| PD-17 | `GET /api/health` is **public**. It answers `200 {"status":"ok"}` when the database answers, and `503 {"status":"unavailable"}` when it does not. No internal details are exposed. |
| PD-18 | API errors map a small **domain error hierarchy** in `Shared\Domain\Exception` to HTTP: `NotFound` → `404`, `InvalidArgument` → `422`, `Conflict` → `409`. Symfony HTTP errors keep their status (unknown route `404`, wrong method `405`). Any other exception is a `500` with a generic title and **no internal details**, in every environment. Only domain errors include their message as `detail`. |
| PD-19 | `Money` is **never negative**: amounts and multipliers below zero are rejected. A signed amount (price differences, discounts) needs its own decision. |
| PD-20 | Each supermarket has its own color token, **inspired by its brand** so the chain is recognisable at a glance: Mercadona green, Bonpreu i Esclat orange, Aldi navy. The rest of the UI uses a neutral palette with one primary color. |
| PD-21 | The unit price (price ÷ normalized quantity) is rounded to whole cents **half-up**: 2.6533 €/L → 2.65 €/L, 2.655 €/L → 2.66 €/L. It is computed with integers only. |
| PD-22 | Products that disappear from their supermarket's catalog are marked **unavailable**. Search returns **only available products**. A shopping list that already contains one keeps showing it, flagged as unavailable and **not counted in the totals**. It becomes available again when its supermarket returns it. *(Answers OQ-6.)* |
| PD-23 | During ingestion, a **malformed product** (blank name, negative price, invalid image URL…) is **skipped**: it is not imported, a warning is logged and it is counted in the run (`products_skipped`). The rest of the catalog is imported. |
| PD-24 | Which supermarkets are enabled is decided **only by `ENABLED_SUPERMARKETS`** in `.env` (comma-separated slugs). The `supermarket` table stores id and name only, with no `enabled` column. |
| PD-25 | Products not seen in a run are marked unavailable **only when the run succeeds**. A run that fails half-way or returns **zero products** is recorded as **failed**: what it imported before failing is kept (with its snapshots), and every other product keeps its previous state. |
| PD-26 | Requests to supermarkets identify the project (except Bonpreu i Esclat, PD-32): User-Agent `jolo-market/1.0 (+https://github.com/joeljoanlopez/jolo-market)` by default, overridable per instance with `CATALOG_HTTP_USER_AGENT` (operators may add their own contact). |
| PD-27 | Catalogs are ingested **daily at 05:00 Europe/Madrid** by default. `INGESTION_SCHEDULE` (cron expression, evaluated in Europe/Madrid) changes it per instance. *(Answers OQ-1.)* |
| PD-28 | **Mercadona** is ingested from the internal JSON API of `tienda.mercadona.es`, accepted for **private, self-hosted use** (one instance, one run a day, identifying User-Agent) even though its `robots.txt` disallows `/api`. The operator takes that risk. *(Partly answers OQ-5.)* |
| PD-29 | When a product's size is **approximate** (loose fruit and vegetables) and the source gives its own price per kg, L or unit, that **reference price is the unit price**. Otherwise the unit price is always computed by us. Adapters pass a reference price only for approximate sizes. |
| PD-30 | *(Replaced by PD-31 for Aldi and PD-32 for Bonpreu i Esclat.)* The Bonpreu i Esclat and Aldi adapters were deferred: Bonpreu's WAF blocks an identifying User-Agent and Aldi seemed to publish no food prices. |
| PD-31 | **Aldi** is ingested from the public category pages of `www.aldi.es` (allowed by its `robots.txt`), which embed their products and prices in `__NEXT_DATA__`. Prices are the **peninsula** ones (`/can/` and `/bal/` are disallowed), and they are used for every postal code, Baleares and Canarias included, so the postal code is not used. Canned food is sized by its **drained weight** (`peso esc.`), the only size Aldi gives. Products without a published price (mostly loose fresh produce) are stored without one. Aldi is in the default `ENABLED_SUPERMARKETS`. *(Replaces the Aldi part of PD-30, whose spike sample was wrong: on 2026-11-09, 2 480 of 2 666 products had a price. Peninsula prices for every postal code and drained weight as the size confirmed by the product owner on 2026-11-09.)* |
| PD-32 | **Bonpreu i Esclat** is ingested from the internal JSON API of `www.compraonline.bonpreuesclat.cat` (Ocado Smart Platform), with a **browser User-Agent**: its WAF rejects any other client. This overrides PD-26 for Bonpreu only, and like PD-28 it is accepted for **private, self-hosted use** even though `robots.txt` disallows `/api/`. The operator takes that risk. The WAF challenges the seventh API request within about five minutes, and only a browser running its JavaScript can pass a challenge, so the adapter **waits 90 seconds between API requests** instead of trying to pass it, and after a challenge waits six minutes and retries, up to twice (a run takes about an hour and a half). The online store has one price region (Catalunya): every postal code gets the same price, so the postal code is not used. Bonpreu is in the default `ENABLED_SUPERMARKETS`. *(Replaces the Bonpreu part of PD-30; with PD-28 and PD-31, OQ-5 is closed. One price for every postal code confirmed by the product owner on 2026-11-09.)* |
| PD-33 | Search has **one filter in the MVP: supermarket** (brand and category later). Results are **grouped by unit price unit** (kg, L, unit): the unit with the most results for the query comes first, and each group is ordered by unit price ascending. Products without a unit price go last. Ties on unit price are broken by the **lower shelf price**, then name, then id, so pages are stable. The cheapest unit price is highlighted **within each unit group**. Units with as many results go in the order kg, L, unit. Every query word must match the **start of a word** in the name or brand, short words ("de", "xl") included, so search works while a word is still being typed. *(Answers OQ-7.)* *(Matching amended by PD-101 and PD-103.)* |
| PD-34 | An **activation link is valid for 72 hours**. While a user is still pending activation, an admin can **regenerate** their link: the new link gets a fresh 72 hours and the previous one stops working at once. *(Answers OQ-8, confirmed by the product owner on 2026-11-09.)* |
| PD-35 | **Lost password or lost 2FA device: an admin resets the user.** The user goes back to pending activation, their password and TOTP secret are removed, their sessions stop working, and a new activation link (PD-34) is generated so they set a new password and enroll a new TOTP device. Their lists and memberships are kept. There are **no TOTP recovery codes** in the MVP. For a locked-out admin, the server operator runs the console command `app:user:reset <username>`, which does the same and prints the new link. *(Answers OQ-9, confirmed by the product owner on 2026-11-09.)* |
| PD-36 | **Admin user management beyond creation: disable/enable and change role, no delete.** A disabled user cannot log in and their sessions stop working; their lists and memberships are kept and other members still see them. Enabling returns the user to active. An admin can change a role between `USER` and `ADMIN`. The **last active admin** cannot be disabled or lose the `ADMIN` role, and an admin cannot disable themselves. Users cannot be deleted in the MVP. *(Answers OQ-10, confirmed by the product owner on 2026-11-09.)* |
| PD-37 | **Password policy:** at least **12 characters** (at most 128), with at least one **uppercase letter**, one **lowercase letter**, one **digit** and one **special character** (any character that is not a letter or a digit). There is no breached-password check. **Session:** expires after **7 days of inactivity**, renewed on each request (sliding expiry); there is no "remember me". Every login asks for the TOTP code (PD-13). *(Answers OQ-11, confirmed by the product owner on 2026-11-09.)* |
| PD-38 | **Self-service profile page.** A logged-in user can **change their password** (asks for the current password and a TOTP code; the new one follows PD-37) and **re-enroll TOTP** (asks for the current password and a code from the current device, then shows a new QR code and manual secret, and the new device is active only after a code from it is confirmed; until then the old device keeps working). Both actions **end every other session** of the user and keep the current one. *(Answers OQ-12, confirmed by the product owner on 2026-11-09.)* |
| PD-39 | A **username** has 3 to 32 characters: lowercase letters `a`–`z`, digits, `.`, `_` and `-`, starting with a letter or a digit. It is case-insensitive and stored in lowercase (`Maria` is `maria`). Accents, `ñ` and spaces are not allowed. *(Confirmed by the product owner on 2026-11-09.)* |
| PD-40 | **Renewing the session cookie keeps the session id.** Once an hour (and on the first request after an activation) the API re-sends the session cookie with 7 more days, with the **same id**. Changing the id there would destroy the old one, and a request the browser sent at the same moment would get a `401` and log the user out. The id still changes on every login (session fixation), and logout still ends the session on the server. *(Bug found while protecting the catalog in E3.21; fix confirmed by the product owner on 2026-11-10.)* |
| PD-41 | **The TOTP QR code is drawn in the browser** with the npm package `qrcode` (pinned), from the `provisioningUri` the API already returns. The API contract does not change and the secret never leaves the user's browser. *(Confirmed by the product owner on 2026-11-10.)* |
| PD-42 | **Admin actions that remove access ask first.** On the users page, "Resetear" (removes password and TOTP, ends sessions) and "Desactivar" (ends sessions) turn into an inline "¿…? Confirmar / Cancelar" in the user's row. Regenerating a link, enabling and changing the role apply at once. An admin is not offered to reset or disable their own account. *(Confirmed by the product owner on 2026-11-10.)* |
| PD-43 | **Concurrent list edits: last write wins, per operation.** Operations state the intent (check sets `checked = true`, it never toggles), so two people checking the same item agree. Two edits of the same field keep the last one; edits to different items or fields never undo each other, because saving a list checks the `version` it was loaded with and the API retries the operation on a fresh copy when someone else saved first. The user never sees a conflict error. *(Answers OQ-3, confirmed by the product owner on 2026-11-11.)* |
| PD-44 | **The owner can delete a list; a member can leave it; ownership cannot be transferred.** Deleting asks for confirmation and removes the list for everyone: it disappears from every "My lists" and anyone who has it open sees "list not found" (`404`). A member can leave on their own and can join again later through the link while it is valid. The owner cannot leave their own list, only delete it. *(Answers OQ-4, confirmed by the product owner on 2026-11-11.)* |
| PD-45 | **List details.** A list name is required, 1 to 80 characters after trimming. A free-text item has 1 to 120 characters after trimming. A quantity is a whole number from 1 to 99, 1 by default. Adding a product that is already in the list and unchecked adds the quantity to that item instead of creating another one (above 99 → `422`). New items go to the end; the list shows unchecked items first, in their order, then checked ones. *(How the list is shown is replaced by PD-93.)* The total per supermarket adds `price × quantity` of every **available** product item, checked or not (the estimated cost of the whole list). *(The total is replaced by PD-120.)* A removed member can join again while the link is valid (the owner regenerates it to stop that). *(Confirmed by the product owner on 2026-11-11.)* |
| PD-46 | **Price history retention: 24 months.** Snapshots older than `PRICE_HISTORY_RETENTION_MONTHS` (default `24`) are deleted by `app:catalog:prune-history`, which the scheduler runs daily at `PRICE_HISTORY_PRUNE_SCHEDULE` (cron in Europe/Madrid, default `30 4 * * *`, before the ingestion) and the operator can also run by hand. The **latest snapshot of each product is always kept**, however old, so an unavailable product still shows its last known price. *(Answers OQ-2, confirmed by the product owner on 2026-11-12.)* |
| PD-47 | **Price history range.** `GET /api/products/{id}/price-history` takes optional `from` and `to` dates (`YYYY-MM-DD`), both **inclusive** and read as days in **Europe/Madrid**. Without them it returns the whole history. A malformed date or `from` after `to` is a `422`; an unknown product a `404`. *(Confirmed by the product owner on 2026-11-12.)* |
| PD-48 | **Product detail page** `/product/:id`: image, name, brand, supermarket, packaging, price, an "unavailable" flag, "Añadir a una lista" (available products only) and the price history. The chart shows the **shelf price**. A range selector offers "30 días", "6 meses" (default), "1 año" and "Todo"; minimum and maximum are those of the selected range, and "current" is the product's current price. With no snapshot in the range it says so (no minimum or maximum); one snapshot is drawn as a single point. The time axis goes from the first to the last snapshot of the range. The **product name** links to this page from search results and from the product items of a list (not for a product the catalog no longer knows). *(Confirmed by the product owner on 2026-11-12.)* |
| PD-49 | **The price chart is our own SVG component** (`PriceHistoryChart`), with no chart library: a step line of the price over time, colored with theme tokens and testable in jsdom. *(E5.5, confirmed by the product owner on 2026-11-12.)* |
| PD-50 | **Optional auto-deploy (E7), off by default.** A user systemd timer runs `deploy/auto-deploy.sh` every 5 minutes. With `AUTO_DEPLOY=true` in the root `.env`, when `origin/main` has a new commit whose CI is **green**, it fast-forwards and runs `docker compose up -d --build --remove-orphans` with the Compose files the root `.env` selects (`COMPOSE_FILE`, `compose.yaml` today), then `deploy/post-deploy.sh`: `composer install`, **database migrations applied automatically** and a restart of the scheduler and the frontend (the code is mounted from the host, so a build alone does not pick up new dependencies). A running CI is checked again on the next run; a red one is not deployed. It never touches a copy on another branch, with uncommitted changes in tracked files or with local commits. A deploy that fails after the merge is retried on every run. No GitHub runner, webhook or open port. *(Modelled on E11 of jolo-PM; confirmed by the product owner on 2026-11-12.)* |
| PD-51 | **Shell scripts are tested with bats-core** (pinned Docker image) against temporary git repositories, with fake `docker`, `gh` and `curl` on the `PATH`, and checked with **ShellCheck**. A CI job runs both. *(Confirmed by the product owner on 2026-11-12.)* |
| PD-52 | **Auto-deploy deploys only the production stack.** `deploy/auto-deploy.sh` refuses to run (exit `1`, nothing merged) unless `COMPOSE_FILE` in the root `.env` lists `compose.prod.yaml` and not `compose.yaml`, and deploys with `docker compose up -d --build --remove-orphans --wait --wait-timeout 600` (a container stuck restarting must not hang the run, which holds the lock). `deploy/post-deploy.sh` is removed: the production php container applies the migrations when it starts, and `--wait` fails the deploy (retried on the next run) when the stack does not become healthy. *(Supersedes the post-deploy part of PD-50; confirmed by the product owner on 2026-11-13.)* |
| PD-53 | **The development environment works offline.** With `APP_ENV=dev`, `app:catalog:ingest` and the `scheduler` use **dummy catalog sources** for Mercadona, Bonpreu i Esclat and Aldi instead of the real adapters, so no request leaves the machine. `CATALOG_SOURCES=real` in `backend/.env.dev.local` switches dev back to the real adapters (opt-in, default `dummy`; see PD-72). Production always uses the real adapters and the test environment keeps its own fakes. `backend/.env.dev` sets `INSTANCE_POSTAL_CODE=08001`, so dev ingestion works without configuring anything. *(Confirmed by the product owner on 2026-11-13.)* |
| PD-54 | **Dummy catalog.** **30 to 50 products per chain**, in several categories, with products comparable across chains (milk, olive oil, eggs…), and every case the app handles: prices per kg, L and unit, packs, a product without unit price, an approximate size priced by its reference price (PD-29) and one malformed product that is skipped (PD-23). It is **deterministic by the run date**: the same day always returns the same data; some products change price from one day to another, and one or two per chain are missing on some days, so they become unavailable and come back (PD-22, PD-25). *(Confirmed by the product owner on 2026-11-13.)* |
| PD-55 | **Price history backfill in dev.** `app:dev:catalog:backfill [--days=180]` (1 to 730 days) runs the dummy ingestion once per day, from N days ago to today, with the clock moved to that day, so a fresh database has a price history. Days that already have a dummy run are skipped, so it can be run again. *(Confirmed by the product owner on 2026-11-13.)* |
| PD-56 | **Dummy users in dev.** Two users, `admin` (`ADMIN`) and `usuario` (`USER`), both with the password `Dev-password-1` (PD-37) and **fixed TOTP secrets**, documented as development-only. 2FA stays mandatory (PD-13): `app:dev:totp <username>` prints the current code of any active user and the seconds it is still valid for (the secret can also be added to an authenticator app). Creating them skips `/setup`, which then answers `404` like on any instance with users (PD-14). *(Confirmed by the product owner on 2026-11-13.)* |
| PD-57 | **`app:dev:seed` loads the development data.** It creates the dummy users that are missing (existing users, dummy or not, are left untouched) and runs the backfill (PD-55). Running it again changes nothing. `--reset` first empties the catalog (products, snapshots, ingestion runs), the users (with their sessions and the setup code) and the shopping lists; it asks for confirmation, and without interaction it refuses unless `--force` is given. Every `app:dev:*` command exists **only in `APP_ENV=dev`**. The README replaces the real ingestion step of "Getting started" with `app:dev:seed`. Dummy shopping lists are out of scope. *(Confirmed by the product owner on 2026-11-13.)* |
| PD-58 | **A root `Makefile` for the development stack (E9).** It covers only the **development lifecycle** (`init`, `start`, `stop`, `restart`, `logs`, `shell`, `migrate`) and the **checks and tests** (`check`, `check-backend`, `check-frontend`, `test-unit`, `test-deploy`). The end-to-end stack and production operations (ingestion, backup, upgrade, user reset) stay out. `make` with no target prints the help: every target with a one-line description. `make` becomes the **documented way** in the README, `AGENTS.md` and the Definition of done, and `make` joins the development requirements; next to each target the docs show the command it runs, so it can still be run by hand. `stop` runs `docker compose down` and **never removes volumes**. `check` runs `check-backend` (`composer check` in the php container), `check-frontend` (`npm run check` **on the host**, like CI; it fails with a clear message when Node is missing) and `test-deploy` (`deploy/test.sh`), and fails when any of them fails. *(Confirmed by the product owner on 2026-11-13.)* |
| PD-59 | **`make init` prepares a fresh clone and is idempotent.** It creates the root `.env` from `.env.example` and an empty `backend/.env.local` **only when they do not exist** (never overwrites them); runs `npm ci` in `frontend/` on the host when Node is installed (otherwise it warns and goes on), before the first `docker compose up`, so `frontend/node_modules` is not created as root; then `docker compose up -d --build --wait`, `composer install` and the database migrations. It does **not** ask for `INSTANCE_POSTAL_CODE` (the warning about it was dropped by PD-73). Running it again changes nothing that is already set up. *(Confirmed by the product owner on 2026-11-13.)* |
| PD-60 | **The `Makefile` never touches the production stack.** Every target that runs Docker refuses to run (non-zero exit, nothing executed) when `COMPOSE_FILE` in the root `.env` lists `compose.prod.yaml`, with a message saying the `Makefile` is for the development stack only. *(The reverse of PD-52; confirmed by the product owner on 2026-11-13.)* |
| PD-61 | **Agents ask about `make` targets.** When an assistant adds or changes a development command (a Composer or npm script, a script in `deploy/`, a console command used while developing), it asks the product owner whether it should get a `make` target. The rule lives in `AGENTS.md` (§5) and in the interview checklist of the `new-epic` skill, so the question comes up while planning an epic. *(Confirmed by the product owner on 2026-11-13.)* |
| PD-62 | **Local OCR is the fallback receipt reader (E10).** When the AI reader of PD-112 is not configured or fails, a receipt photo is read on the server with **Tesseract** (Spanish and Catalan language data), and a **parser per chain** (Mercadona, Bonpreu i Esclat, Aldi) turns the text into a date, a total and lines. Parsers are tested against recorded photos and their OCR text in `backend/tests/Fixtures/`, with the card digits covered. *(Confirmed by the product owner on 2026-11-14; changed to a fallback by PD-112 on 2026-11-27.)* |
| PD-63 | **Receipts belong to a shopping list.** The owner and the members of a list can upload, correct, confirm and delete **any** receipt of that list, like items (PD-43). The uploader is stored and shown. A receipt stays in the list when its uploader leaves or is removed. Deleting the list deletes its receipts and their photos (PD-44). Anyone who is not owner or member gets `404` for the receipts and their photos (PD-15). *(Confirmed by the product owner on 2026-11-14.)* |
| PD-64 | **The user picks the supermarket when uploading**, among the enabled ones (`ENABLED_SUPERMARKETS`, PD-24); it chooses the parser. A supermarket that is not enabled is a `422`. There is no automatic detection of the chain. *(Confirmed by the product owner on 2026-11-14.)* |
| PD-65 | **Receipt lifecycle: reading → draft → confirmed.** The upload answers at once and the receipt is `reading`; a background worker reads it (AI first, OCR as fallback, PD-112) and moves it to `draft` with what it read. When reading fails or finds nothing, the receipt is still a `draft`, empty, to be filled in by hand. The list shows the change through its polling (PD-7). A draft must be **reviewed and confirmed** by a member; **only confirmed receipts count as spending**. A confirmed receipt can be edited again (it stays confirmed) and can be deleted; deleting asks for confirmation. *(Confirmed by the product owner on 2026-11-14.)* |
| PD-66 | **Receipt contents.** A receipt has a **date** (read from the photo, editable, required to confirm, never in the future, a day in Europe/Madrid) and the **total paid** printed on it (editable, required to confirm, more than 0), which is the amount that counts as spending. Lines are of two kinds: a **product line** (the text as printed, 1 to 120 characters; a quantity, either whole units 1 to 999 or a weight in kg with three decimals, 0.001 to 99.999, stored as thousandths; the amount paid, more than 0; and an optional linked product) and a **discount line** (text and a positive amount that is subtracted). Every amount is positive integer cents (PD-19). A receipt has at most 200 lines. When products minus discounts differ from the total, the review shows a warning, but the receipt can still be confirmed. *(Confirmed by the product owner on 2026-11-14.)* |
| PD-67 | **Linking lines to products: suggestion plus a shared memory.** Each product line can be linked to a product of the **receipt's supermarket**. When a draft is created, a line whose text the memory knows gets that product; any other line gets the most similar product of that supermarket as a **suggestion**. The user accepts it, picks another one with the search, or leaves the line unlinked. Confirming a receipt stores **"text as printed → product" per supermarket for the whole instance**, so later receipts of any list link that text by themselves; when two confirmations disagree, the last one wins. A linked product that becomes unavailable stays linked (PD-22). Receipt lines **never change catalog prices or the price history**. *(Confirmed by the product owner on 2026-11-14.)* |
| PD-68 | **Receipt photo.** One photo per receipt, **JPEG, PNG or WebP, up to 10 MB**; anything else is a `422`. It is kept in its own volume, shown next to the receipt (to members only, PD-63) and deleted with the receipt or its list. Receipts longer than one photo and PDF receipts are out of scope. *(Confirmed by the product owner on 2026-11-14.)* |
| PD-69 | **Backups include the receipt photos.** `deploy/backup.sh` also archives the photo volume (`jolo-market-<UTC timestamp>-receipts.tar.gz`) next to the database dump, and the README explains how to restore both. *(Confirmed by the product owner on 2026-11-14.)* |
| PD-70 | **Spending in a list.** The list shows its **confirmed receipts** (date, supermarket, total and uploader), newest first, and the **total spent per month** (by receipt date, Europe/Madrid), newest month first, with its breakdown per supermarket. Drafts and receipts still being read are listed apart and do not count. Spending per product, charts and a personal total across lists are out of scope. *(Confirmed by the product owner on 2026-11-14.)* |
| PD-71 | **Receipts do not change the list items.** Confirming a receipt does not check, add or remove any item of the list. Dummy receipts in `app:dev:seed` are out of scope. *(Confirmed by the product owner on 2026-11-14.)* |
| PD-72 | **Development overrides go in `backend/.env.dev.local`.** `backend/.env.dev` sets `CATALOG_SOURCES=dummy` and `INSTANCE_POSTAL_CODE=08001` (PD-53). Symfony loads `.env.dev` after `.env.local`, so those two values are changed in `backend/.env.dev.local` (loaded last), not in `backend/.env.local`; a postal code already in `.env.local` is ignored in dev. *(Confirmed by the product owner on 2026-11-14.)* |
| PD-73 | **`make init` does not warn about `INSTANCE_POSTAL_CODE`.** `backend/.env.dev` sets it (PD-53) and dev overrides go in `backend/.env.dev.local` (PD-72), so the development stack always has one and the PD-59 warning would never be useful. `make init` still creates an empty `backend/.env.local` when it is missing. *(Recommended option, applied when the product owner asked to implement E9 on 2026-11-16 without choosing; to be confirmed in the E9 pull request.)* |
| PD-74 | **Dark mode with three choices: Sistema, Claro, Oscuro (E11).** The default is **Sistema**: the app follows the operating system (`prefers-color-scheme`) and switches live when it changes. **Claro** and **Oscuro** force a theme. A browser that does not report a preference gets the light theme. *(Confirmed by the product owner on 2026-11-16.)* |
| PD-75 | **The theme choice is stored in the browser**, in `localStorage`, per device. Nothing is stored in the backend and it is not synced between devices. It applies to every page, including `/login`, `/setup` and `/activate/:token`, and it is applied **before the first paint**, so a page never flashes the wrong theme. A missing or unknown stored value means Sistema. *(Confirmed by the product owner on 2026-11-16.)* |
| PD-76 | *(Replaced by PD-155 for where it lives: the user menu.)* **The theme selector is a dropdown in the header.** A `Select` labelled "Tema" with "Sistema", "Claro" and "Oscuro" lives in the `AppShell` header, so it is on every logged-in page. Pages without the header (`/login`, `/setup`, `/activate/:token`) have no selector and use the stored choice or the system. *(Confirmed by the product owner on 2026-11-16.)* |
| PD-77 | **Every color token has a dark value.** The dark palette keeps the same token names (PD-20 tokens included), and every text/background pair the UI uses (`foreground` and `muted` on `background` and `surface`, each `*-foreground` on its color) reaches **WCAG AA contrast (4.5:1)** in both themes, checked by a test. The exact shades are reviewed by the product owner in the implementation pull request. *(Confirmed by the product owner on 2026-11-16.)* |
| PD-78 | **The activation QR code is always dark on light**, in both themes, so every authenticator app can scan it (PD-41). It uses its own fixed tokens instead of `background`/`foreground`. *(Confirmed by the product owner on 2026-11-16.)* |
| PD-79 | **Supermarket colors have a dark-theme variant.** Each chain gets a shade for the dark theme that still recalls its brand (for example a lighter blue for Aldi, whose navy disappears on a dark background) and reaches AA with its foreground. It extends PD-20, which still applies to the light theme. *(Confirmed by the product owner on 2026-11-16.)* |
| PD-80 | **The add-item field of a list searches the catalog.** On a list page, owner and members type in the single "Qué necesitas" field. With **at least 2 characters** after trimming, and after the same debounce as `/search`, it shows a suggestion panel below the field: first an option **"Añadir «…» como texto"**, then the **first 10 search results** in the order of PD-33 (every supermarket, no filter), each with name, brand, supermarket, shelf price and unit price, and at the end a link **"Ver todos los resultados"** (PD-82). Only available products appear (PD-22). With no results the panel says so and the text option stays. When the search fails the panel shows an error with a retry, and adding as free text still works. Free-text items stay available (PD-4). *(Confirmed by the product owner on 2026-11-17.)* |
| PD-81 | **Adding from the suggestions.** **Enter** or the "Añadir" button adds the typed text as a **free-text item**, as before, unless a suggestion is highlighted with the arrow keys: then Enter adds that suggestion. A click or tap on a product adds that product. The quantity field of the form applies to both kinds of item. After adding, the field is emptied, the quantity goes back to 1, the panel closes and the focus stays in the field, so the next item can be typed at once. A product already in the list follows PD-45 (its quantity is added). *(Confirmed by the product owner on 2026-11-17.)* |
| PD-82 | **"Ver todos los resultados" remembers the list.** The link opens `/search?q=<text>&list=<listId>`. While `list` names a list the user can access, "Añadir a la lista" on each result adds to that list directly, without the "My lists" picker, and the page shows a link **"Volver a <list name>"**. Typing, filtering and paging keep the `list` parameter. When the list does not exist or the user cannot access it, the parameter is ignored and the page works as without it. *(Confirmed by the product owner on 2026-11-17.)* |
| PD-83 | **A list can be filtered by supermarket (E13).** On a list page, owner and members can choose one supermarket to see only the list's products of that chain, with its estimated total, so they know what to buy in each store and how much it costs. It is a **view of whoever is looking**: it never changes the list, and the other members do not see it. There are no equivalent products across chains (PD-3 still applies). The API does not change: the filter works on the data of `GET /api/lists/{id}`. *(Confirmed by the product owner on 2026-11-17.)* |
| PD-84 | **The supermarket filter is a row of chips above the items.** **"Todos"** comes first and is selected by default, then one chip per supermarket that has **at least one available product** in the list, in the order of the totals, each with its estimated total (PD-45). A supermarket whose products in the list are all unavailable gets no chip; its products show only under "Todos". The "Total estimado por supermercado" section stays as it is. *(Confirmed by the product owner on 2026-11-17.)* |
| PD-85 | **What the filtered view shows.** With a supermarket chosen, the items are that chain's products, checked or not, in the order of PD-45, its unavailable products flagged (PD-22). Free-text items and products removed from the catalog (they have no supermarket) are hidden, and a notice says how many: "N elementos sin supermercado no se muestran". Products of other chains are hidden without a notice. Quantity changes, checks and other members' edits arriving through polling (PD-7) update the view and the chip totals. *(Confirmed by the product owner on 2026-11-17.)* |
| PD-86 | **The chosen supermarket lives in the URL**: `/lists/:listId?supermarket=<supermarketId>`, so it survives a reload and works with back and forward. Without the parameter the view is "Todos". When the parameter names a supermarket that has no chip (unknown, or its last available product was removed, also by another member through polling), the view goes back to "Todos" and the parameter is dropped. *(Confirmed by the product owner on 2026-11-17.)* |
| PD-87 | **Adding items ignores the supermarket filter.** The "Qué necesitas" field keeps working as in PD-80 and PD-81 (suggestions from every supermarket, free text allowed). An item that does not belong to the chosen supermarket is saved and shows under "Todos" (a free-text item also counts in the PD-85 notice). *(Confirmed by the product owner on 2026-11-17.)* |
| PD-88 | **GitHub issue templates are written in Spanish.** The forms in `.github/ISSUE_TEMPLATE/` are filled in by the product owner, so their labels, descriptions and placeholders are Spanish. It is the only repository content besides `es.json` that is not in English (AGENTS.md §2); file names, field `id`s and labels stay in English. *(Confirmed by the product owner on 2026-11-21.)* |
| PD-89 | **Three issue forms, blank issues allowed.** Requests are opened with one of three GitHub issue forms: **Nueva funcionalidad** (`feature.yml`, label `enhancement`), **Cambio de funcionamiento** (`change.yml`, label `change`, for behavior that works as decided but should work differently) and **Bug** (`bug.yml`, label `bug`). Blank issues stay enabled for quick notes that fit no form. Feature and change requests are turned into epics with `/new-epic`. *(Confirmed by the product owner on 2026-11-21.)* |
| PD-90 | **List sections (E14).** The app has its own fixed set of sections, shown in this order, the same for every list: **Fruta y verdura · Panadería · Carne y pescado · Charcutería y quesos · Lácteos y huevos · Despensa · Congelados · Bebidas · Limpieza y hogar · Cuidado personal · Bebé · Mascotas · Otros**. "Otros" is always last. The order cannot be changed per list. Their ids in code and in the API are English (`fruit-and-vegetables`, `bakery`, `meat-and-fish`, `deli-and-cheese`, `dairy-and-eggs`, `pantry`, `frozen`, `drinks`, `household`, `personal-care`, `baby`, `pets`, `other`); the Spanish names live in `es.json` (PD-8). *(Confirmed by the product owner on 2026-11-22.)* |
| PD-91 | **A product's section comes from its catalog category.** A mapping in the code (Catalog context) turns each chain's category path into a section by its **longest matching prefix** (for example Bonpreu "Frescos > Fruita" → Fruta y verdura, Aldi "Despensa" → Despensa). A product without a category, or with a category the mapping does not know, is in **"Otros"**. A list product removed from the catalog (no supermarket) is in "Otros". The section is worked out when it is read, so extending the mapping moves the items already in lists. *(Confirmed by the product owner on 2026-11-22.)* |
| PD-92 | **Any member can change an item's section.** A free-text item is in "Otros" by default. The owner and the members can choose another section for **any pending item**, free text or product, with a section selector on the item; the choice is stored on that item and every member sees it (last write wins, PD-43). For a product the selector also offers **"Automática (<catalog section>)"**, which removes the choice so the item follows the catalog again (PD-91). *(Confirmed by the product owner on 2026-11-22.)* |
| PD-93 | **The list is always grouped by section.** Unchecked items are shown under a header per section, in the order of PD-90, and inside each section in their list order (PD-45). A section without unchecked items is not shown. The header shows only the section name. Checked items stay in **one separate block at the end**, in their list order, as before. There is no ungrouped view. The supermarket filter (PD-85) shows its items grouped the same way. *(Replaces how the list is shown in PD-45.)* *(Confirmed by the product owner on 2026-11-22.)* |
| PD-94 | **Sections and existing data.** Adding a product already in the list (PD-45) adds the quantity and **keeps the section chosen by hand**. Nothing is migrated: existing free-text items are in "Otros" and existing product items in their catalog section until someone changes them. *(Confirmed by the product owner on 2026-11-22.)* |
| PD-95 | **Finding unmapped categories.** The console command `app:catalog:unmapped-categories` lists, per supermarket, the stored category paths that the mapping sends to "Otros" (PD-91), with their number of products, most products first. It changes nothing. The mapping is extended in a pull request. It gets the `make unmapped-categories` target, which like every target refuses the production stack (PD-60). *(Make target confirmed under PD-61.)* *(Confirmed by the product owner on 2026-11-22.)* |
| PD-96 | **Sections in the list API.** Each item of `GET /api/lists/{id}` carries `section` (the section it is shown in: its own choice, else its catalog section, else `other`) and `sectionOverride` (the section chosen by hand, or `null`). `PATCH /api/lists/{id}/items/{itemId}` accepts `section`: a section id sets the choice, `null` removes it (a free-text item is then in "Otros"). An unknown section id is a `422`. *(Confirmed by the product owner on 2026-11-22.)* |
| PD-97 | **Product images in lists and in the add-item suggestions (E15).** A product item of a list shows its catalog image at **48 px** (`size-12`), between the checkbox and the text. A product without an image, and a product the catalog no longer knows, shows the grey "Sin imagen" box instead. A **free-text item** shows no box, but its text is **indented** so it lines up with the product names. The image of a **checked** item is **faded**, like its struck-through name; an unavailable product keeps its image as is, next to "No disponible" (PD-22). In a list row the image **links to the product page**, like the name (PD-48), but it is not a second tab stop and is not announced twice (the name link already is); a product the catalog no longer knows has no link. In the **suggestions** of the add-item field ([E12 — Product search in lists](epics/E12-product-search-in-lists.md)) each product shows its image at 48 px **without a link**: tapping it picks the product, like the rest of the option. *(Confirmed by the product owner on 2026-11-22.)* |
| PD-98 | **A broken product image falls back to the placeholder.** When a product image URL fails to load (the store removed or moved it), the grey "Sin imagen" box is shown instead of the browser's broken-image icon, everywhere a product image appears: list rows, add-item suggestions, search results and the product page. *(Confirmed by the product owner on 2026-11-22.)* |
| PD-99 | **The dummy catalog stays without images (E15).** The offline development catalog (E8) keeps no image URLs, so development and Playwright show the placeholder. Real images and the broken-image fallback are covered by component tests. *(Confirmed by the product owner on 2026-11-22.)* |
| PD-100 | **Product search runs on Typesense.** A self-hosted Typesense service joins the stack (development, production and the e2e stack); MySQL stays the source of truth and Typesense only holds a **search index rebuilt from it**: after every ingestion run and, when the index is missing or empty, when the stack starts (also with the dummy catalog of E8). The index is derived data, so it is not in the backups. The console command `app:catalog:reindex-search` rebuilds it and reloads the dictionary of PD-101 by hand; `make reindex` runs it (PD-61). Typesense was chosen over a MySQL-only dictionary for its typo tolerance (PD-103). *(Requested in issue #66. Confirmed by the product owner on 2026-11-22.)* |
| PD-101 | **A Spanish ↔ Catalan dictionary of equivalent words**, so a search in either language finds the products of every supermarket (Bonpreu names are Catalan, Mercadona's Spanish, Aldi's mixed): "leche" also finds "llet", "llet" also finds "leche". It is a **versioned file in the repository** (`backend/config/search/synonyms.yaml`), changed through a pull request, and loaded into Typesense as synonyms. An equivalent applies when a typed word **is a whole entry** of the dictionary, and the equivalent is then searched **as a prefix**, like the typed word (PD-33): "pan" finds pan\* and pa\*, "pa" finds pa\* and pan\*, so both include the bread of the three supermarkets, and also noise such as "pasta". A word that is only the start of an entry ("lec") gets no equivalent. *(Confirmed by the product owner on 2026-11-22.)* |
| PD-102 | **The first dictionary covers the basics of each category**: about **150–250 frequent words** of the catalog's categories (dairy, bakery, fruit and vegetables, meat, fish, drinks, cleaning, personal care…), taken from the Bonpreu product names, with singular and plural forms. The product owner reviews the list in its pull request. *(Confirmed by the product owner on 2026-11-22.)* |
| PD-103 | **Typo tolerance, only as a fallback.** A search first runs exactly (prefix matching of PD-33 plus the equivalents of PD-101). **Only when that finds no product at all** does it run again allowing **up to 2 typos** per word ("lece" finds "leche"). Approximate results follow the same grouping, order, supermarket filter and availability rules as exact ones (PD-22, PD-24, PD-33); exact and approximate results are never mixed. *(Amends the matching rule of PD-33. Confirmed by the product owner on 2026-11-22.)* *(Refined by PD-124 and PD-125.)* |
| PD-104 | **Approximate results are announced on `/search`.** When the results come from the typo fallback (PD-103), the API says `"approximate": true` and the search page shows "No hay resultados para «{{query}}». Mostrando resultados parecidos." above them. The suggestions of a list's "Qué necesitas" field (PD-80) show no notice. *(Confirmed by the product owner on 2026-11-22.)* |
| PD-105 | **When Typesense does not answer, search fails.** The API answers `503` and the SPA shows the existing search error with "Reintentar" (on `/search` and in the list suggestions of PD-80). There is no fallback to the MySQL search. Everything else, lists included, keeps working. *(Confirmed by the product owner on 2026-11-22.)* |
| PD-106 | **Epics are implemented with `/implement-epic`.** `/implement-epic E<n>` (the `implement-epic` skill) reads the epic, asks the product owner every open question (OQ-n) and every case the epic does not clearly define **before coding**, one at a time, and records each answer as a `PD-n` (or a note under the task). It then implements the pending tasks in order with TDD, one commit per task with its tick, and opens **one pull request for the whole epic**, which the product owner reviews and merges. When two epic files share a number, it asks which one. The procedure lives in `.claude/skills/implement-epic/SKILL.md` and is referenced from `AGENTS.md` (§5). *(Confirmed by the product owner on 2026-11-22.)* |
| PD-107 | **CI filters jobs by the changed files on branches only (E12).** On a push to any branch other than `main`, each CI job runs only when the branch changes files that affect it (PD-109); the jobs that do not apply are reported as **skipped** and CI is still green, so a pull request with only documentation runs no tests. On a push to `main` **every job always runs**, Production images included, so auto-deploy (PD-50) only deploys commits that passed the full check. *(Formerly numbered PD-80, a duplicate id. Confirmed by the product owner on 2026-11-21.)* |
| PD-108 | **The changed files of a branch are those of its pull request**: every file the branch changes since its merge-base with `origin/main`, not only the files of the last push. Adding a docs-only commit to a branch that already changed the backend still runs the backend check. *(Formerly numbered PD-81, a duplicate id. Confirmed by the product owner on 2026-11-21.)* |
| PD-109 | **Which changed files trigger which CI job.** `frontend/**` → Frontend check and End-to-end. `backend/**`, `compose.yaml`, `.env.example`, `docker/php/**` and `docker/mysql/**` → Backend check and End-to-end (`docker/php/entrypoint.sh` also → Deploy scripts, PD-110). `docker/nginx/**` → End-to-end. `deploy/**`, `Makefile` and `docker/bats/**` → Deploy scripts. `.github/workflows/**` and the script that computes the scope → **every job**. **Documentation** (`docs/**`, any `*.md` file anywhere, `.claude/**`, `LICENSE`) → no job. Any other file that matches no rule (for example `compose.prod.yaml`, `.gitignore`, `.editorconfig`) → **every job**, to be safe. End-to-end runs only after the backend and frontend checks have passed or been skipped. *(Formerly numbered PD-82, a duplicate id. Confirmed by the product owner on 2026-11-21.)* |
| PD-110 | **`docker/php/entrypoint.sh` also triggers Deploy scripts.** `deploy/test.sh` ShellChecks it, so on a branch a change to it runs Deploy scripts besides Backend check and End-to-end (PD-109); otherwise a lint error would only show on `main`. *(Confirmed by the product owner on 2026-11-22.)* |
| PD-111 | **`make ci-scope` previews the CI jobs of a branch.** It runs `deploy/ci-scope.sh` (E12.1) on the host and prints which jobs CI would run for the current branch against `origin/main` (PD-108, PD-109). It runs no Docker, so it works without the stack and PD-60 does not apply to it. *(Make target confirmed under PD-61, on 2026-11-22.)* |
| PD-112 | **Receipts are read first by a local AI (E10).** The worker sends the photo, with the receipt's supermarket, to a vision model on an **OpenAI-compatible** server (`POST <base URL>/chat/completions`, as Ollama, llama.cpp, vLLM or LM Studio expose it) and asks for **structured JSON** through `response_format` `json_schema`: date, total, product lines (text, units or kg, amount) and discount lines. That JSON goes straight into the draft, with no chain parser. The reader falls back to the local OCR of PD-62 **only on a technical failure**: AI not configured, network error, timeout, a non-2xx answer, or JSON that does not match the schema or the receipt rules (PD-66). It makes one attempt, with no retry. A valid answer is accepted as it is, even when it is empty or incomplete, and the user fixes it in the review (amended by PD-153: an answer that does not add up is checked against the OCR). When the fallback also fails, the draft is empty (PD-65). Tests use recorded AI answers in `backend/tests/Fixtures/`, never a real model. *(Confirmed by the product owner on 2026-11-27.)* |
| PD-113 | **The AI reader is optional and configured by environment.** `RECEIPT_AI_BASE_URL` (empty = OCR only, the default for dev, CI and the tests), `RECEIPT_AI_MODEL`, `RECEIPT_AI_API_KEY` (optional, sent as a Bearer token) and `RECEIPT_AI_TIMEOUT_SECONDS` (default 120). The URL is not validated: the README warns that it must point to an AI the operator runs, because otherwise the receipt photo leaves the server. *(Confirmed by the product owner on 2026-11-27.)* |
| PD-114 | **A receipt records who read it.** `readBy` is `ai`, `ocr` or `none` (both failed). It is stored with the receipt and logged without the receipt text, so AI failures can be diagnosed. It is not shown in the UI. *(Confirmed by the product owner on 2026-11-27.)* |
| PD-115 | **The native status of an epic's GitHub issue follows the work, set by a GitHub Action.** The status is the issue's own (`Backlog`, `Todo`, `In progress`, `In review`, `Done`, `Not planned`, `Duplicate`), not a GitHub Projects field. When an epic comes from an issue ("Requested in issue #n"), the `Issue status` workflow (`.github/workflows/issue-status.yml`, `deploy/issue-status.sh`) sets it from the epic's branch name `<type>/e<n>-<slug>` (the slug of `docs/epics/E<n>-<slug>.md`): creating an implementation branch → `In progress`; opening the PR of an implementation branch → `In review`; opening the PR that adds the epic (`docs/e<n>-<slug>`, `/new-epic`) → `Todo`. A `docs/` branch never sets `In progress`; a docs-only epic implemented on a `docs/` branch goes straight to `In review` because its PR body contains `Closes #n`. An epic without an issue link, or a branch that matches no epic file, is skipped; a refused call turns the workflow red. Assistants do not set the status by hand. *(Confirmed by the product owner on 2026-11-27.)* |
| PD-116 | **The dummy catalog's sections (E14).** The offline development catalog (E8) maps each top category to the section of the same name, and by the more specific prefix **"Lácteos y huevos > Quesos" and "Carne y pescado > Embutidos" go to Charcutería y quesos**, so every dummy product has a section other than "Otros" and every section but Congelados, Bebé, Mascotas and Otros has products in development. *(Confirmed by the product owner on 2026-11-27.)* |
| PD-117 | *(Replaced by PD-159: the section moves to the row menu.)* **The section selector is a small select in every pending row (E14).** Each pending item shows a compact native select, labelled with the item's name, under its quantity line, with the current section chosen. Checked items show no selector. *(Confirmed by the product owner on 2026-11-27.)* |
| PD-118 | **A checked item can change section through the API.** `PATCH /api/lists/{id}/items/{itemId}` with `section` is accepted (`204`) on a checked item too, and the choice shows once the item is unchecked, so a member who changes a section while someone else checks the item never gets an error (PD-43). Only the UI limits the selector to pending items (PD-117). *(Confirmed by the product owner on 2026-11-27.)* |
| PD-119 | **The catalog section of a list product is in the API too.** The `product` object of each product item of `GET /api/lists/{id}` also carries `section`: the section its catalog category maps to (PD-91), `other` for an unmapped product or one the catalog no longer knows. The selector shows it in "Automática (<catalog section>)" even while another section is chosen by hand (PD-92). *(Extends PD-96.)* *(Confirmed by the product owner on 2026-11-27.)* |
| PD-120 | **The total per supermarket counts only pending items (E17).** It adds `price × quantity` of the **available, unchecked** product items of that supermarket, and the item count next to it counts those same items. Checking an item lowers the totals and the chip totals (PD-84); unchecking it raises them again, also when another member does it (PD-7). Unavailable products stay left out (PD-22) and free-text items stay unpriced. The cost of the whole list is shown nowhere. *(Replaces the "checked or not" part of PD-45; requested in issue #74. Confirmed by the product owner on 2026-11-27.)* |
| PD-121 | **A fully bought supermarket keeps its chip and row.** When every available product of a supermarket is checked, its chip (PD-84) and its row in the totals section stay, with **0,00 €** and **0 productos**, so nothing appears or disappears while people check items. Its checked items still show under its chip (PD-85). *(Confirmed by the product owner on 2026-11-27.)* |
| PD-122 | **The totals section is titled "Pendiente de comprar por supermercado"** (it was "Total estimado por supermercado"), because it only counts what is still to buy (PD-120). The chips keep showing the amount with no extra text. The copy lives in `es.json`. *(Confirmed by the product owner on 2026-11-27.)* |
| PD-123 | **The issue status falls back to the pull request title when the branch is not an epic branch.** Assistants may be forced onto a branch such as `claude/<random>`. For such a pull request, `deploy/issue-status.sh` takes the first whole `E<n>` of the PR title as the epic and the Conventional Commit type as the kind: `docs…` → `Todo` (or `In review` when the body closes the issue, as in PD-115), any other type → `In review`. A title with no `E<n>`, or an `E<n>` shared by several epic files, is skipped. The title is never read when the branch is a `<type>/e<n>-<slug>` branch, and creating a non-epic branch changes nothing (it has no title yet). *(Extends PD-115. Confirmed by the product owner on 2026-11-27.)* |
| PD-124 | **The typo fallback runs within the supermarket filter.** With a supermarket filter, "no product at all" (PD-103) means no exact result **in that supermarket**: the fallback then searches that supermarket only, and the notice of PD-104 is shown. The same text can therefore be exact under "Todos" and approximate under one chain. *(Confirmed by the product owner on 2026-11-27.)* |
| PD-125 | **How many typos the fallback allows depends on the word's length.** In the fallback of PD-103 a word of **fewer than 4 letters allows no typo**, a word of **4 to 6 letters allows 1** and a word of **7 or more allows 2** (Typesense's defaults), so short words such as "pa" or "sal" never match almost anything. "lece" still finds "leche". *(Refines "up to 2 typos per word" of PD-103. Confirmed by the product owner on 2026-11-27.)* |
| PD-126 | **The first dictionary comes from common grocery vocabulary.** The development catalog (E8) gives the three chains the same Spanish names, so it holds no Catalan words. The first `synonyms.yaml` (PD-102) pairs the frequent Spanish and Catalan words of each category from general grocery vocabulary, singular and plural, and covers every word of the dummy catalog that has a Catalan equivalent. The product owner reviews it in the pull request. *(Confirmed by the product owner on 2026-11-27.)* |
| PD-127 | **E10 is built before its spikes.** No real receipt photos and no access to the product owner's local AI are available yet, so E10 is implemented without the spikes E10.1 and E10.40 and the tasks that need their fixtures: Tesseract and the chain parsers (E10.17–E10.20), the AI adapter (E10.41), the AI-then-OCR reader (E10.21) and the end-to-end journey (E10.37). Until they are done, the `ReceiptReader` adapter **always fails**, so every upload becomes an empty draft (`readBy` `none`, PD-65) that the user fills in by hand, and the epic stays `In progress`. *(Confirmed by the product owner on 2026-11-27. The spikes and readers were built on 2026-11-30, PD-152.)* |
| PD-128 | **Hand-made product lines use the memory and the suggestion too.** When a member adds a product line, or changes the text of one, the memory of PD-67 links it if it knows the text for the receipt's supermarket; otherwise the most similar product becomes its **suggestion**, not linked until accepted. A text change replaces the previous link or suggestion; editing only the quantity or the amount keeps them. Discount lines are never linked. *(Extends PD-67 to lines not read from the photo. Confirmed by the product owner on 2026-11-27.)* |
| PD-129 | **A receipt can be deleted in any status**, also while it is still `reading`: the photo is removed and the worker skips a receipt that no longer exists. Editing and confirming a `reading` receipt are still a `409` (PD-65). *(Confirmed by the product owner on 2026-11-27.)* |
| PD-130 | **A confirmed receipt can be confirmed again.** "Confirmar" stays available after a receipt is confirmed; confirming again stores "text → product" of its linked lines in the memory once more (the last confirmation wins, PD-67). Editing alone, on a draft or a confirmed receipt, never writes the memory. *(Confirmed by the product owner on 2026-11-27.)* |
| PD-131 | *(Replaced by PD-136: recipes belong to a user, not to a list.)* |
| PD-132 | **A recipe is a name plus ingredients, nothing else.** The name is required, 1 to 80 characters after trimming. There are no steps, notes, servings or photos. A recipe has at most **50 ingredients** (the 51st is a `422`); there is no limit of recipes. The recipe book lists them ordered by name, ignoring case and accents. *(Confirmed by the product owner on 2026-11-30.)* |
| PD-133 | **An ingredient is free text or a catalog product, with a quantity.** Free text has 1 to 120 characters after trimming; a product is picked with the same search-as-you-type as list items (PD-80, PD-81). The quantity is a whole number from 1 to 99, 1 by default (PD-45). Adding a product already in the recipe adds to its quantity (above 99 → `422`); free text is always a new ingredient. A product that is no longer available stays in the recipe, flagged as unavailable (PD-22). *(Confirmed by the product owner on 2026-11-30.)* |
| PD-134 | *(Replaced by PD-138: recipes have their own section, not pages of a list.)* |
| PD-135 | **"Añadir a la lista" copies the ingredients of a recipe to the items of a list the user picks (PD-138)** with their quantities. An ingredient is **skipped** when the list already has an **unchecked** item that is the same product, or free text equal after trimming and ignoring case; an **unavailable** product is skipped too (PD-22). Checked items do not count as present. The recipe does not change. The answer says how many ingredients were added and how many were skipped, per reason, and the page shows it. Adding twice in a row therefore adds nothing the second time. Unlike adding one product by hand (PD-45), a repeated product is not merged into the existing quantity. *(Confirmed by the product owner on 2026-11-30.)* |
| PD-136 | **A recipe belongs to a user** (E18, [issue #73](https://github.com/joeljoanlopez/jolo-market/issues/73)): its **owner** keeps it in their own recipe book, apart from any list. It is shared with a **secret link**, like a list (PD-2): whoever opens it while logged in gets the recipe **saved in their recipe book as shared** (idempotent; opening your own recipe's link does nothing; an unknown, malformed or regenerated link is a `404`). Anyone who is neither the owner, a recipient nor a member of a list the recipe is linked to (PD-139) gets `404` (PD-15). A disabled user keeps their recipes (PD-36). (Supersedes PD-131.) *(Confirmed by the product owner on 2026-11-30.)* |
| PD-137 | **Who can do what with a shared recipe.** The owner and the recipients **see and edit** the same recipe, its name and its ingredients (last write wins, PD-43). Only the **owner** deletes it (it disappears for everyone, `404` for the others, like PD-44), regenerates its link (the recipients stay) and removes recipients. A recipient can **stop following** it and can open the link again while it is valid, and can **duplicate** it into an independent recipe of their own, which they own and which is not shared. Any of them, and the members of its linked lists (PD-139), can add it to their lists (PD-138). *(Confirmed by the product owner on 2026-11-30.)* |
| PD-138 | **Recipes have their own section.** "Recetas" is an entry of the main menu next to the lists: `/recipes` (my recipes and those shared with me, with the owner's username on the latter, ordered by name as in PD-132), `/recipes/:id` (rename, edit ingredients, share, duplicate, delete, add to a list) and `/recipes/join/:token`. "Añadir a la lista" asks **which list**: a selector of the user's lists (owned or joined), and PD-135 applies to the chosen list. The page of a list has a shortcut that opens `/recipes?list=<listId>` with that list already chosen. Deleting a recipe asks for confirmation inline (PD-42). (Supersedes PD-134.) *(Confirmed by the product owner on 2026-11-30.)* |
| PD-139 | **A recipe can be linked to lists to share it with their members.** Only the recipe's **owner** links and unlinks it, to **any number** of lists that they own or have joined. Everyone who is owner or member of a linked list gets the same access as a recipient by link (PD-137): they see it, edit it, duplicate it and add it to their lists, but cannot delete it, link it, regenerate its link or remove recipients. The access **follows the list membership**: someone who joins the list later gets it, and someone who leaves or is removed loses it unless they also follow the recipe by link. A member **cannot stop following** a recipe they reach only through a list. Deleting the list, or the owner leaving it, removes the link but not the recipe. The recipe shows in "shared with me" with the owner and the list, and `/recipes?list=<listId>` shows the recipes linked to that list first; the list page has only the shortcut (PD-138). *(Confirmed by the product owner on 2026-11-30.)* |
| PD-140 | **Lidl is the fourth supermarket** (slug `lidl`, name "Lidl"; E19, [issue #76](https://github.com/joeljoanlopez/jolo-market/issues/76)), extending PD-1. Lidl Spain has no grocery delivery shop (only weekly offers and a non-food online shop), so **its data source is unknown**: E19 starts with a **spike** and the adapter is written **only after the product owner accepts the source** (as with PD-28, PD-31 and PD-32). If the spike finds no viable source, E19 ends with the spike note. *(Confirmed by the product owner on 2026-11-30.)* |
| PD-141 | **Lidl's brand color is yellow with a dark foreground**, with a dark-theme variant that reaches AA (extends PD-20 and PD-79). It stays apart from Aldi's navy and Bonpreu's orange. *(Confirmed by the product owner on 2026-11-30.)* |
| PD-142 | **`lidl` joins the default of `ENABLED_SUPERMARKETS`** (`mercadona,aldi,bonpreu,lidl`) once its adapter exists. Operators of existing instances add it to their own `.env` by hand, and the README says so; nothing is imported until they do (PD-24). *(Confirmed by the product owner on 2026-11-30.)* |
| PD-143 | **Lidl receipts are out of scope of E19.** A Lidl receipt is read by the AI reader (PD-112) or filled in by hand; an OCR parser for Lidl (PD-62) would be a separate epic and needs real receipt photos. *(Confirmed by the product owner on 2026-11-30.)* |
| PD-144 | **La Sirena is a supermarket of the catalog** (slug `lasirena`, name "La Sirena"; E20, [issue #75](https://github.com/joeljoanlopez/jolo-market/issues/75)), extending PD-1 so its prices can be compared with the other chains. Its **data source is unknown**: E20 starts with a **spike** and the adapter is written **only after the product owner accepts the source** (as with PD-28, PD-31, PD-32 and PD-140). If the spike finds no viable source, E20 ends with the spike note. *(Confirmed by the product owner on 2026-11-30.)* |
| PD-145 | **La Sirena's brand color is red with a white foreground**, with a dark-theme variant that reaches AA (extends PD-20 and PD-79). It stays apart from Mercadona's green, Bonpreu's orange, Aldi's navy and Lidl's yellow. *(Confirmed by the product owner on 2026-11-30.)* |
| PD-146 | **`lasirena` joins the default of `ENABLED_SUPERMARKETS`** once its adapter exists (appended to the default of that moment). Operators of existing instances add it to their own `.env` by hand, and the README says so; nothing is imported until they do (PD-24). *(Confirmed by the product owner on 2026-11-30.)* |
| PD-147 | **La Sirena receipts are out of scope of E20.** A La Sirena receipt is read by the AI reader (PD-112) or filled in by hand; an OCR parser for La Sirena (PD-62) would be a separate epic and needs real receipt photos. *(Confirmed by the product owner on 2026-11-30.)* |
| PD-148 | **Carrefour is a supermarket of the catalog** (slug `carrefour`, name "Carrefour"; E21, [issue #87](https://github.com/joeljoanlopez/jolo-market/issues/87)), the sixth after Mercadona, Bonpreu i Esclat, Aldi, Lidl and La Sirena, extending PD-1 so its prices can be compared with the other chains, with the same features. Its **data source is unknown**: E21 starts with a **spike** and the adapter is written **only after the product owner accepts the source** (as with PD-28, PD-31, PD-32, PD-140 and PD-144). If the spike finds no viable source, E21 ends with the spike note. *(Confirmed by the product owner on 2026-11-30.)* |
| PD-149 | **Carrefour's brand color is a bright blue with a white foreground** (about `#0060b8`), with a dark-theme variant that reaches AA (extends PD-20 and PD-79). It must stay clearly apart from Aldi's navy `#00205b`, which does not change, and from Mercadona's green, Bonpreu's orange, Lidl's yellow and La Sirena's red. *(Confirmed by the product owner on 2026-11-30.)* |
| PD-150 | **`carrefour` joins the default of `ENABLED_SUPERMARKETS`** once its adapter exists (appended to the default of that moment). Operators of existing instances add it to their own `.env` by hand, and the README says so; nothing is imported until they do (PD-24). *(Confirmed by the product owner on 2026-11-30.)* |
| PD-151 | **Carrefour receipts are out of scope of E21.** A Carrefour receipt is read by the AI reader (PD-112) or filled in by hand; an OCR parser for Carrefour (PD-62) would be a separate epic and needs real receipt photos. *(Confirmed by the product owner on 2026-11-30.)* |
| PD-152 | **The E10 readers are built on one receipt per chain.** The OCR, the chain parsers and the AI are built and tested on the three receipts the product owner has: a Mercadona photo, an Aldi photo and a Bonpreu digital ticket from the app (the only one available, 420×969 px). Each parser reads what its receipt shows (date, total, product lines with units, discount lines); formats no receipt shows yet (weight lines, Esclat receipts) are left out rather than guessed (PD-62) and filled in during the review. More receipts and cases can be added later. The photos are public fixtures, so the store address, the card data and the cashier's name are pixelated, and the date stays visible. *(Confirmed by the product owner on 2026-11-30.)* |
| PD-153 | **An AI answer that does not add up is checked against the OCR.** When the AI's valid answer has no total, or its products minus discounts differ from its total, the reader also runs the OCR of PD-62 and keeps the OCR result only if that one adds up (it has a total, and products minus discounts equal it); otherwise it keeps the AI answer. `readBy` is the reader whose result was kept (PD-114). Technical failures still fall back to the OCR as in PD-112. Found in the E10.40 spike: the small local model read a Mercadona receipt almost perfectly but invented lines on Aldi and Bonpreu, where the OCR did better. *(Confirmed by the product owner on 2026-11-30. Amends PD-112.)* |
| PD-154 | **E22 redesigns the UI in three layers: design system, shell and key screens.** The key screens are **home / my lists, the open list, search and the product page**. Receipts, profile, administration and login / setup / activation only **inherit** the new base (tokens, components, shell) and get the minimum touch-ups so they fit it; their structure does not change. The goals are: clear navigation, comfortable use with a thumb on a phone, use of the width on a PC, and a less flat look. *(Confirmed by the product owner on 2026-12-02.)* |
| PD-155 | **Navigation: bottom tab bar on phones, top bar on PCs.** Below the `md` breakpoint the app shows a fixed **bottom tab bar** with **Listas** (`/`), **Buscar** (`/search`) and **Perfil** (`/profile`); from `md` up it shows a **top bar** with the same entries and a search field. **Theme, Administración (ADMIN only, PD-15) and Salir** move to a **user menu** opened from the avatar, on both. Routes do not change. Pages without a session (`/login`, `/setup`, `/activate/:token`) show no navigation. *(Confirmed by the product owner on 2026-12-02. Supersedes the location of the theme selector in PD-76.)* |
| PD-156 | **Two columns on a PC for the open list and for search.** From `md` up, the **open list** shows its items on the left and a **sticky side panel** on the right with the pending total per supermarket, the members, the share-link action and the receipts entry; **search** shows its filters on the left and a **grid of results** on the right. Below `md` everything is stacked, the supermarket chips scroll horizontally, and the list's pending total is a **fixed bar above the bottom navigation** that expands to the per-supermarket breakdown. Other pages use a comfortable centered width. *(Confirmed by the product owner on 2026-12-02.)* |
| PD-157 | **Icons come from `lucide-react`**, with its version pinned like every other dependency, behind a `shared/ui/atoms/Icon` atom whose sizes are theme tokens. Icons are decorative by default (`aria-hidden`); an icon-only control always has an accessible name. *(Confirmed by the product owner on 2026-12-02.)* |
| PD-158 | **The visual identity stays; the UI gets depth.** The palette, the dark theme and the supermarket colors do not change (PD-20, PD-74 to PD-79; every pair still reaches AA, PD-77). The redesign adds **elevation tokens** (shadows, light and dark), **layered surfaces** (a `surface` page background with elevated `background` cards instead of thin borders on white), a clearer **type hierarchy**, **touch targets of at least 44 px** for every control used on a phone, and **empty states** with an icon, a short text and the next action. *(Confirmed by the product owner on 2026-12-02.)* |
| PD-159 | **List rows are compact and keep their secondary actions in a "⋯" menu.** A row shows the checkbox, the image, the name, the quantity and the price, with brand and supermarket in a secondary line; the image keeps its size and rules from PD-97. **Changing the section, opening the product and removing the item** go to a row menu: a **bottom sheet** below `md`, a **dropdown** from `md` up. There are no swipe gestures. The menu opens and closes with the keyboard (Escape closes it and returns the focus to the "⋯" button). *(Confirmed by the product owner on 2026-12-02. Supersedes PD-117: the section selector is no longer shown in every row.)* |
| PD-160 | **A list card of the home shows its progress.** Each card shows the list name, the role (own or shared by someone, as today) and **"x de y comprados"** with a progress bar, where `y` counts every item and `x` the checked ones. A list **without items** shows "Lista vacía" and no bar. A list whose items are **all checked** (at least one) shows a full bar and a **"Completa"** badge. `GET /api/lists` adds **`checkedCount`** to each summary. *(Confirmed by the product owner on 2026-12-02.)* |
| PD-161 | **A mobile Playwright project covers only the redesign's journeys.** Besides the desktop project, Playwright gets a project with a phone viewport that runs **only** the journeys of E22 (navigate with the bottom bar, add and check an item of a list, search and add a product to a list, open and use the row menu). The rest of the suite stays desktop-only, to keep the CI time. *(Confirmed by the product owner on 2026-12-02.)* |
| PD-162 | **E22 is delivered in phases, one pull request each.** The phases are: A base and shell, B home, C open list, D search and product page, E the rest and the end-to-end journeys. Each phase leaves `main` green and can be merged alone. This is an exception to "one pull request per epic" in `implement-epic`, so the skill asks again before starting. *(Confirmed by the product owner on 2026-12-02.)* |
| PD-163 | **The navigation marks the section a page belongs to.** `/` and `/lists/*` (receipts included) and `/join/*` mark **Listas**; `/search` and `/product/*` mark **Buscar**; `/profile` marks **Perfil**; `/admin/users` marks none. *(Confirmed by the product owner on 2026-12-02.)* |
| PD-164 | **The "Nueva lista" button of the home reveals the create form.** The home hides the create-list form until the user presses **"Nueva lista"**, which shows it inline with the name field focused; it closes after the list is created or when the user cancels. The empty state's **"Crear mi primera lista"** action does the same. The name validation of PD-45 does not change. *(Confirmed by the product owner on 2026-12-02.)* |
| PD-165 | **Non-food products stay in "Otros" (E14.7).** Books, toys, stationery, DIY and car, garden, camping and pool products (Bonpreu "Per la llar" apart from the rules below, Aldi "Juguetes", Christmas toys and decoration) are not mapped to any section. Tableware, textiles, small appliances, air fresheners, insecticides, candles and fire lighting go to "Limpieza y hogar". Make-up, perfume, pharmacy and herbal remedies go to "Cuidado personal". *(Confirmed by the product owner on 2026-12-02.)* |
| PD-166 | **Prepared dishes and Christmas sweets go to "Despensa" (E14.7).** Chilled prepared dishes, chilled pizzas and sushi go to "Despensa" (frozen ones stay in "Congelados"); nougat, polvorones, neules and panettones go to "Despensa". *(Confirmed by the product owner on 2026-12-02.)* |
| PD-167 | **The "Comprado" group of an open list starts collapsed.** The checked items of a list are in one group at the end, headed by a **"Comprado (n)"** toggle that is collapsed by default and shows the checked rows when it is expanded. The state is not remembered across visits. A list without checked items shows no group. *(Confirmed by the product owner on 2026-12-02. Refines PD-93.)* |
| PD-168 | **On a phone, the share icon of the list header copies the link.** For the owner, one tap on the header's share icon copies the secret link and confirms it ("Enlace copiado"). The full link field with its hint and copy button stays in the side panel, which is shown below the items on a phone. Members do not see either. *(Confirmed by the product owner on 2026-12-02.)* |
| PD-169 | **E18 is delivered in two phases, one pull request each.** Phase A is the backend and the API (E18.1 to E18.15, with their docs); phase B is the frontend, the end-to-end journey and the remaining docs (E18.16 to E18.26). Each phase leaves `main` green and can be merged alone; the recipe endpoints exist without a UI until phase B is merged. Like PD-162, this is an exception to "one pull request per epic" in `implement-epic`. *(Confirmed by the product owner on 2026-12-04.)* |
| PD-170 | **A recipe is unlinked from a list its owner is no longer in.** When the recipe's owner leaves a linked list, or the list's owner removes them from it, every recipe of theirs linked to that list is unlinked, like when the list is deleted (PD-139). The list's members then lose access unless they follow the recipe by link. ShoppingList tells the other contexts that a member left or was removed, as it does for a deleted list. *(Confirmed by the product owner on 2026-12-04. Refines PD-139.)* |
| PD-171 | **A duplicate keeps the name, and anyone with access can duplicate.** "Duplicar" creates a recipe owned by whoever duplicates it, with the **same name** and the same ingredients and quantities, not shared and not linked to any list. The owner, the recipients and the members of a linked list can all duplicate (PD-137, PD-139). *(Confirmed by the product owner on 2026-12-04.)* |
| PD-172 | **"Recetas" is the second entry of the navigation.** The bottom tab bar and the top bar show **Listas · Recetas · Buscar · Perfil**, with a chef-hat icon for Recetas. `/recipes`, `/recipes/:id` and `/recipes/join/:token` mark **Recetas**. *(Confirmed by the product owner on 2026-12-04. Amends PD-155 and PD-163.)* |
| PD-173 | **The recipes shortcut of a list is in its side panel.** The list page shows a **"Recetas"** link next to the receipts entry of the side panel (PD-156), for the owner and the members; it opens `/recipes?list=<listId>` (PD-138). *(Confirmed by the product owner on 2026-12-04.)* |
| PD-174 | **An open recipe refreshes itself like an open list.** The recipe page polls `GET /api/recipes/{id}` with the same interval as an open list while the page is visible, sending its ETag (the recipe's version), so an unchanged recipe costs a `304` (PD-7). Edits of other people show without reloading. *(Confirmed by the product owner on 2026-12-04.)* |
| PD-175 | **A recipe's ingredient row changes its quantity with a − / + stepper.** Each ingredient shows its quantity between a **−** and a **+** button (touch targets of 44 px, PD-158) and a **"Quitar"** button. One press changes the quantity by one and saves it at once; **−** is disabled at 1 and **+** at 99 (PD-133). *(Confirmed by the product owner on 2026-12-10.)* |
| PD-176 | **A recipe is renamed with an inline form.** A **"Renombrar"** button next to the recipe's title turns it into a name field with **Guardar** and **Cancelar**; the name follows PD-132 (1 to 80 characters after trimming). Owner, recipients and list members can rename (PD-137, PD-139). *(Confirmed by the product owner on 2026-12-10.)* |
| PD-177 | **The product suggestions of a recipe have no "Ver todos los resultados".** The ingredient field of a recipe page reuses the search-as-you-type panel of a list (PD-80, PD-81) with the "Añadir «…» como texto" option and the first 10 products, but without the link to `/search` of PD-82, which belongs to lists. *(Confirmed by the product owner on 2026-12-10.)* |
| PD-178 | **`/recipes?list=<listId>` puts the linked recipes first inside each group.** "Mis recetas" and "Compartidas conmigo" stay as they are; inside each, the recipes linked to that list come first, ordered by name, then the rest, ordered by name (PD-132, PD-139). *(Confirmed by the product owner on 2026-12-10.)* |
| PD-179 | **"Duplicar" opens the copy.** After duplicating a recipe (PD-171) the user lands on the new recipe's page, where they are the owner. *(Confirmed by the product owner on 2026-12-10.)* |
| PD-180 | **"Añadir a la lista" starts without a list chosen and its result links to the list.** Without `?list=` the selector of the user's lists starts on "Elige una lista" and the add button is disabled until one is chosen, even when the user has a single list. The result, with how many ingredients were added and skipped (PD-135), has a **"Ver la lista"** link to that list. *(Confirmed by the product owner on 2026-12-10.)* |
| PD-181 | **The recipe book creates recipes like the home creates lists.** A **"Nueva receta"** button, and the empty state's action, reveal the inline name form with the field focused (as PD-164); after creating it, the new recipe's page opens so ingredients can be added at once. *(Confirmed by the product owner on 2026-12-10.)* |

## Stack

| Concern | Choice | Why |
| --- | --- | --- |
| Language (BE) | PHP 8.5 | Required stack. Readonly classes, enums and property hooks fit value objects well. Newest stable branch (PD-16). |
| Framework (BE) | **Symfony 7.4 LTS** | Long-term support. Its DI container and components (Console, Scheduler, HttpClient, Messenger) can stay strictly in the infrastructure layer. It is less intrusive than Laravel for hexagonal design: no Active Record and no facades. |
| Persistence | **Doctrine DBAL** + Doctrine Migrations | Explicit SQL in infrastructure repositories keeps domain classes free of ORM metadata. Bulk inserts for price snapshots are simple and fast. |
| Database | **MySQL 9.7 LTS** | Required stack (PD-16). The source of truth. `utf8mb4_0900_ai_ci` gives accent- and case-insensitive comparisons. It no longer runs product search (E16). |
| Product search | **Typesense 30** (self-hosted) | A search index rebuilt from MySQL (PD-100). Synonyms carry the Spanish ↔ Catalan dictionary (PD-101) and typo tolerance gives the fallback of PD-103, which a MySQL-only dictionary could not. Reached with Symfony HttpClient from Catalog Infrastructure only. |
| HTTP client | Symfony HttpClient | Used only inside supermarket adapters. Supports retries and mock responses for tests. |
| Scheduling | Symfony Scheduler + Console command | Ingestion runs as a console command, triggered by a scheduler worker container. |
| Logging | Monolog (`symfony/monolog-bundle`) | Standard Symfony logging. Structured context, JSON to stderr in production so the container runtime collects it. Used only in Infrastructure, behind application ports. |
| Authentication | Symfony Security (session cookie) + `scheb/2fa-bundle` with `scheb/2fa-totp` + Symfony RateLimiter | The SPA and the API share the same origin (nginx), so an `HttpOnly`, `Secure`, `SameSite=Lax` session cookie is simpler and safer than JWT in browser storage. `scheb/2fa` is the standard Symfony TOTP integration. Login and 2FA attempts are rate-limited. Passwords are hashed with Symfony's `auto` hasher (bcrypt/argon2id). All of this lives in Infrastructure; the Identity domain is framework-free. |
| Language (FE) | TypeScript (strict) | Required stack. |
| Framework (FE) | **React + Vite** | Mature ecosystem. Fits atomic design and the container/presentational pattern. Vite gives fast dev builds and a static output that nginx serves. |
| Server state (FE) | TanStack Query | Caching, background refetch and **polling** (`refetchInterval`) out of the box, which covers PD-7. |
| Routing (FE) | React Router | Covers `/setup`, `/login`, `/activate/:token`, `/`, `/search`, `/product/:id`, `/lists/:id`, `/lists/:id/receipts/:receiptId`, `/join/:token`, `/admin/users`, with route guards for authenticated and admin areas. |
| i18n (FE) | react-i18next | Covers PD-8. |
| Styling (FE) | **Tailwind CSS** (Vite plugin) + `class-variance-authority` + `tailwind-merge` | Design tokens (colors, spacing, typography, radii) are defined once in the Tailwind theme. Only values from that scale are used, which keeps the UI consistent. Component variants are declared in one place with `cva`. Class conflicts are resolved with `tailwind-merge`. No runtime CSS-in-JS. |
| BE quality | PHPUnit, PHPStan (max), **Deptrac** (layer rules), PHP-CS-Fixer, Infection (mutation testing, optional gate) | Deptrac enforces the hexagonal dependency rule in CI. |
| FE quality | Vitest, Testing Library, MSW, Playwright, ESLint, Prettier, `tsc --noEmit` | |
| Runtime | Docker Compose: `nginx`, `php` (fpm), `scheduler`, `worker`, `mysql`, `typesense` | Single-host self-hosting. |

### Pinned versions

Pinned in [E0](epics/E0-foundation.md) to the latest stable patch, checked on 2026-11-06 against the official sources. Bump them deliberately, one at a time, with the full `composer check` passing.

| Component | Version | Pinned in | Source |
| --- | --- | --- | --- |
| PHP (fpm, Alpine image) | 8.5.12 | `docker/php/Dockerfile`, `config.platform` in `backend/composer.json` | [php.net](https://www.php.net/supported-versions.php) |
| Symfony | 7.4 LTS (7.4.23 at pin time) | `extra.symfony.require: 7.4.*` in `backend/composer.json`; exact patch in `composer.lock` | [symfony.com/releases](https://symfony.com/releases) |
| MySQL | 9.7.4 LTS | `compose.yaml`, `server_version` in `backend/config/packages/doctrine.yaml` | [dev.mysql.com](https://dev.mysql.com/doc/relnotes/mysql/9.7/en/) |
| nginx | 1.30.6 (stable) | `compose.yaml` | [nginx.org](https://nginx.org/en/download.html) |
| Composer | 2.11.1 | `docker/php/Dockerfile` | [getcomposer.org](https://getcomposer.org/download/) |
| Xdebug (optional) | 3.5.3 | `docker/php/Dockerfile` | [pecl.php.net](https://pecl.php.net/package/xdebug) |
| Tesseract (receipt OCR, `spa` and `cat` data) | 5.5.2 (Alpine package `5.5.2-r0`, pinned on 2026-11-30, E10.17) | `TESSERACT_VERSION` in `docker/php/Dockerfile` | [Alpine packages](https://pkgs.alpinelinux.org/packages?name=tesseract-ocr) |
| ImageMagick (receipt photo preparation) | 7.1.2-36 (Alpine package `7.1.2.36-r0`, pinned on 2026-12-04: Alpine dropped `7.1.2.35-r0`) | `IMAGEMAGICK_VERSION` in `docker/php/Dockerfile` | [Alpine packages](https://pkgs.alpinelinux.org/packages?name=imagemagick) |
| Typesense | 30.2 (pinned on 2026-11-27, E16) | `compose.yaml`, `compose.prod.yaml` | [Docker Hub](https://hub.docker.com/r/typesense/typesense/tags) (31.0 is still a release candidate) |

| Node.js | 26.13.0 LTS ("Lithium") | `frontend/.nvmrc`, `engines` in `frontend/package.json` | [nodejs.org](https://nodejs.org/en/about/previous-releases) |
| React | 19.3.1 | `frontend/package.json` (exact) | [npm](https://www.npmjs.com/package/react) |
| Vite | 8.3.6 | `frontend/package.json` (exact) | [npm](https://www.npmjs.com/package/vite) |
| TypeScript | 6.0.3 | `frontend/package.json` (exact) | [npm](https://www.npmjs.com/package/typescript) |

Backend libraries (PHPUnit, PHPStan, PHP-CS-Fixer, Deptrac, Doctrine) are locked in `backend/composer.lock`. Every frontend dependency is pinned to an exact version in `frontend/package.json` and locked in `frontend/package-lock.json`.

TypeScript stays on **6.0** on purpose: TypeScript 7 (7.0.2 at pin time) is not yet supported by `typescript-eslint` (it requires `<6.1`). Move to 7 when `typescript-eslint` supports it.

## Architecture style

**Hexagonal architecture (ports and adapters)** combined with **screaming architecture**: top-level folders are named after business capabilities, not technical layers.

```mermaid
flowchart TB
    subgraph DrivingAdapters["Infrastructure: driving adapters"]
        Driving["HTTP controllers, Console commands, Scheduler"]
    end

    subgraph ApplicationLayer["Application"]
        App["Use cases, DTOs, application ports"]
    end

    subgraph DomainLayer["Domain: pure PHP"]
        Dom["Entities, Value objects, Domain services, Ports"]
    end

    subgraph DrivenAdapters["Infrastructure: driven adapters"]
        Driven["DBAL repositories, Supermarket HTTP sources, Clock, IdGenerator"]
    end

    Driving -->|calls| App
    App -->|uses| Dom
    Driven -.->|implements ports| Dom
```

Solid arrows are calls, and dashed arrows are interface implementations. Every dependency points **inwards**: Domain knows nothing about the other boxes.

### Dependency rules (enforced by Deptrac)

| Layer | May depend on | Must never depend on |
| --- | --- | --- |
| `Domain` | `Shared\Domain` only | Application, Infrastructure, Symfony, Doctrine, any vendor |
| `Application` | Domain, `Shared\Domain`, `Shared\Application` | Infrastructure, Symfony, Doctrine |
| `Infrastructure` | Everything above + vendor | — |
| Context A | Context B **only** through B's `Application` public API (query services) | B's Domain or Infrastructure |

Allowed cross-context paths today: ShoppingList Infrastructure → Catalog Application (`GetProductsHandler`) and Identity Application (`FindUsernamesHandler`); Receipts Infrastructure → ShoppingList Application (`CheckListAccessHandler`, the `ShoppingListDeleted` event), Catalog Application (`SuggestProductsHandler`, `GetProductsHandler`, `ListSupermarketsHandler`) and Identity Application (`FindUsernamesHandler`).

### Rules of thumb

- **Ports** are interfaces owned by the inner layer (`Domain` for repositories and domain-facing collaborators, `Application` for application concerns such as a transaction manager).
- **Adapters** live in `Infrastructure` and implement ports.
- **Use cases** have one public method (`__invoke`), receive a command/query DTO and return a DTO or nothing. They never return entities to controllers.
- **Entities** protect their invariants. No public setters. They are created through named constructors.
- **Value objects** are immutable, `final readonly` and self-validating.
- **Money** is stored as integer cents. Floats are never used for money.
- **Time and IDs** come from ports (`Clock`, `IdGenerator`) so tests stay deterministic.
- **Controllers** only map HTTP ↔ DTOs and call a use case.

## Bounded contexts

| Context | Responsibility | Main aggregates |
| --- | --- | --- |
| **Catalog** | Supermarkets, their products, current prices, price history, ingestion from external sources, search and comparison. | `Supermarket`, `Product` |
| **Identity** | Users, roles, activation links, password, mandatory TOTP 2FA, login. | `User` |
| **ShoppingList** | Lists with owner and members, joining through the secret link, items (free text or product reference), checking items, per-supermarket totals. | `ShoppingList` |
| **Receipts** | Photos of supermarket receipts uploaded to a list, read into drafts, reviewed, linked to products and confirmed; the shared "text → product" memory; the spending of a list per month and supermarket (E10). | `Receipt` |
| **Recipes** | Each user's recipe book: recipes with free-text or product ingredients, shared by secret link or by linking them to lists, duplicated, and copied to the items of a list (E18). | `Recipe` |
| **Shared** | Shared kernel: `Money`, `Uuid`, `UserId`, `Clock`, base exceptions. Kept minimal. | — |

`ShoppingList` reads product data (name, price, supermarket) through a **Catalog query port** (`ProductCatalog` interface in ShoppingList's Application layer, implemented in Infrastructure by calling Catalog's application query service). It never imports Catalog domain classes.

`Receipts` reaches the other contexts only through ports of its Application layer: `ListAccess` (ShoppingList's `CheckListAccessHandler`: owner or member, PD-63), `ReceiptProductCatalog` (Catalog's `SuggestProductsHandler` and `GetProductsHandler`), `ReceiptSupermarkets` (Catalog's `ListSupermarketsHandler`) and `ReceiptUserDirectory` (Identity's `FindUsernamesHandler`). ShoppingList knows nothing about receipts: deleting a list publishes the `ShoppingListDeleted` application event through its `ShoppingListEvents` port, and Receipts handles it in the worker.

`Recipes` reaches the other contexts only through ports of its Application layer: `UserLists` (ShoppingList's `GetMyListsHandler` and `CheckListAccessHandler`: the lists a user owns or has joined), `ListItems` (ShoppingList's `AddIngredientsHandler`, which owns the rule of what a list already has, PD-135), `RecipeProductCatalog` (Catalog's `GetProductsHandler`) and `RecipeUserDirectory` (Identity's `FindUsernamesHandler`). ShoppingList knows nothing about recipes: Recipes handles `ShoppingListDeleted` and `ShoppingListMemberLeft` (a member left or was removed) in the worker to unlink recipes (PD-139, PD-170).

`ShoppingList` only knows users by `UserId` (shared kernel). The current user reaches use cases as an explicit `actorId` in each command/query. Use cases never read Symfony's security token; the controller extracts the id and passes it in. Display names of members are read through a `UserDirectory` port implemented on top of Identity's application query service.

## Domain model

### Catalog

```text
Supermarket (aggregate root)
  id: SupermarketId            e.g. "mercadona", "bonpreu", "aldi" (stable slug)
  name: string                 enabled or not is configuration (PD-24), not state

Product (aggregate root)
  id: ProductId                internal UUID
  supermarketId: SupermarketId
  externalId: ExternalProductId  id in the supermarket's store (unique per supermarket)
  details: ProductDetails       name: ProductName, brand: ?string, category: ?CategoryPath, imageUrl: ?Url
  packaging: ?Packaging        quantity + unit (e.g. 1 L, 500 g, 6 units); null when unknown
  currentPrice: Money
  unitPrice: ?UnitPrice        Money per UnitOfMeasure (kg | L | unit), always derived from
                               currentPrice and packaging; null when packaging is unknown
  lastSeenAt: DateTimeImmutable
  available: bool              false when the last ingestion did not return it

PriceSnapshot (append-only, created by Product::captureSnapshot)
  productId, price: Money, unitPrice: ?UnitPrice, capturedAt

Section (enum, E14)            the app's store sections in display order, "other" last (PD-90)
```

Value objects: `Money` (cents and currency, EUR only for now), `Packaging`, `UnitOfMeasure` (enum: `KILOGRAM`, `LITRE`, `UNIT`), `UnitPrice`, `ProductName`, `ExternalProductId`, `PostalCode`.

**Unit normalization:** grams → kg, ml/cl → L, and "pack of N" → unit. A source's own unit price is used only for approximate sizes (PD-29); otherwise ours is the only one. If packaging cannot be parsed, the product is stored **without** a unit price and ranked last. That is an explicit state, not a guess.

How it is modelled:

- `Packaging` stores the quantity as an **integer number of thousandths** of its `UnitOfMeasure` (500 g → 500 thousandths of a kg, 33 cl → 330 thousandths of a L, 12 units → 12 000), so no float is ever used. Named constructors (`kilograms`, `grams`, `litres`, `centilitres`, `millilitres`, `units`) take decimal strings with a dot. A quantity finer than a thousandth (for example `0.5 g`) is rejected, not rounded. `multipliedBy(n)` models multipacks (`6 x 33 cl`).
- `PackagingParser` (domain service) accepts only strings that match a known format completely: an optional `pack`/`pack de` prefix, an optional `N x` multiplier, a quantity with a comma or dot decimal, and a unit (`kg`, `g`/`gr`, `l`/`lt`/`litro(s)`, `cl`, `ml`, `u`/`ud`/`uds`/`unidad(es)`). Anything else (approximate weights such as `1,2 kg aprox.`, ranges, unknown words) returns `null`, the explicit "unknown" state. New formats are added to its table-driven test as each supermarket spike finds them.
- `UnitPriceCalculator` computes `price ÷ normalized quantity` rounded half-up to whole cents (PD-21).
- `SectionMapping` (E14, PD-91) turns a supermarket id and a `CategoryPath` into a `Section` by the longest prefix of whole segments in its rules; a missing path, an unknown path and a supermarket without rules are `other`. The rules of the dummy catalog (PD-116) apply to the three chains, whose own rules of the real catalogs come on top (E14.7): the most specific prefix wins where a top category mixes sections (Bonpreu "Frescos", Aldi "Productos gourmet"); non-food products stay in `other` (PD-165) and chilled prepared dishes and Christmas sweets go to `pantry` (PD-166). The section is never stored: `DbalProductViewReadModel` works it out on every read, so extending the rules moves the items already in lists. `CategoryPath::fromString` reads back the stored `A > B` form.
- `PostalCode` accepts five digits whose first two are a Spanish province (`01`–`52`).

**Ports (Catalog Domain):**

- `ProductRepository`: `save` (insert or update), `findBySupermarketAndExternalId`, `findAvailableNotSeenSince(supermarketId, instant)` (the products a run did not see). Search is added in E2.
- `PriceSnapshotRepository`: `append(...snapshots)` in one batch; `deleteCapturedBefore(cutoff)` deletes older snapshots but never the latest of a product (PD-46). The history of a product is read through the application read model `PriceHistoryReadModel` (E5).
- `SupermarketCatalogSource`: `supermarketId()` and `fetchCatalog(PostalCode): iterable<SourceProduct>`. **One adapter per chain.** `SourceProduct` carries plain values (external id, name, price in cents, packaging text, brand, category segments, image URL and, for approximate sizes only, a reference unit price in cents with its unit `kg`/`l`/`unit`), so one malformed product does not stop a source from returning the rest of its catalog.

`Product` is created with `register` and changed only through `updateFromSource` (new details, price and packaging; makes it available again) and `markUnavailable`. `Supermarket` is created with `create(id, name)`; `SupermarketId` is a slug of lowercase letters, digits and inner hyphens.

### Identity

```text
User (aggregate root)
  id: UserId
  username: Username                  PD-39; unique, case-insensitive, normalized to lowercase
  role: Role                          ADMIN | USER
  status: UserStatus                  PENDING_ACTIVATION | ACTIVE | DISABLED
  passwordHash: ?PasswordHash         null until set (hashing is a port, never done in the domain)
  totpSecret: ?EncryptedTotpSecret    confirmed secret (encrypted at rest) + totpConfirmedAt; required before ACTIVE
  pendingTotpSecret: ?EncryptedTotpSecret  enrolled but not confirmed yet
  activation: ?ActivationToken        SHA-256 hash of the one-time token + expiresAt (72 h, PD-34); null once used
  createdAt, createdBy: ?UserId       createdBy is null for the first admin (PD-14)
```

Lifecycle: `PENDING_ACTIVATION` → (valid activation link → set password → scan the TOTP QR code → confirm a code) → `ACTIVE`. Only the **hash** of the activation token is stored. The plain token appears only once, in the link shown to the admin.

`User::createPending` is followed by `setInitialPassword`, `startTotpEnrollment` (starting again replaces the unconfirmed secret) and `confirmTotp`. Each step checks the activation link again, so an expired link cannot finish an activation already started; an unknown, expired or used link is an `ActivationLinkNotValid` (404), and a step out of order is an `ActivationStepOutOfOrder` (409). Checking the TOTP code needs the decrypted secret, so the application layer does it through the ports before `confirmTotp`.

Value objects: `Username` (PD-39), `PlainPassword` (a new password, checked against PD-37; its errors never include the password), `TotpCode` (six digits, spaces ignored), `ActivationToken`, `PasswordHash`, `EncryptedTotpSecret`.

Ports (`Identity\Domain\Port`): `UserRepository` (`save`, `findById`, `findByUsername`, `findByIds`, `findAll` ordered by username, `findByActivationTokenHash`, `countActiveAdmins`, `hasAnyUser`), `PasswordHasher` (`hash(PlainPassword)`, `verify(hash, typed text)`), `TotpService` (`generateSecret`, `provisioningUri`, `verify(secret, code, now)`), `SecretEncrypter` (`encrypt`, `decrypt`) and `ActivationTokenGenerator` (`generate(): string`).

Use cases (`Identity\Application`). Admin use cases first check the actor through `AdminActor`: anyone but an active admin gets `AdminRequired` (404, PD-15).

- `CreateUserHandler` (admin): username + role → user pending activation; returns the **plain activation token once** with its expiry. A taken username (any case) is a `UsernameAlreadyTaken` (409).
- `ValidateActivationTokenHandler`: token → username and expiry of a valid link.
- `SetInitialPasswordHandler`: token + password (PD-37) → stores the hash and starts the TOTP enrollment; returns the secret and the `otpauth://` provisioning URI. Calling it again gives a new secret.
- `ConfirmTotpEnrollmentHandler`: token + code → checks the code against the pending secret (`TotpCodeRejected`, 422, when wrong), activates the user and returns its id.
- `ListUsersHandler` (admin): every user, ordered by username, with role, status and the expiry of a pending activation link.
- `FindUsernamesHandler`: the query API other contexts use (E3.9): user ids → usernames; unknown or malformed ids are left out.
- `RegenerateActivationLinkHandler` (admin, PD-34): pending users only (`UserStateConflict`, 409, otherwise). The new link has a fresh 72 h and drops a half-finished activation.
- `ResetUserHandler` (admin, PD-35): back to pending activation, credentials removed, sessions ended; returns the new link. Not on oneself (`CannotManageYourself`, 409) and not on a disabled user (enable first). `ResetUserByUsernameHandler` does the same for the server operator, without an actor (console only).
- `DisableUserHandler`, `EnableUserHandler`, `ChangeUserRoleHandler` (admin, PD-36): only an active user can be disabled and only a disabled one enabled. Disabling ends the user's sessions. Disabling or demoting the last active admin is a `LastActiveAdmin` (409); an admin cannot disable themselves.
- `ChangePasswordHandler`, `StartTotpReEnrollmentHandler`, `ConfirmTotpReEnrollmentHandler` (the user themselves, PD-38): changing the password and starting a re-enrollment ask for the current password and a code (`CredentialsRejected`, 422, the same for both). The old device works until a code from the new one is confirmed. Both changes return the new session version.

**Ending sessions.** `User` has a `sessionVersion` (starting at 1) that a reset, disabling, a new password or a new TOTP device increases. A session stores the version it started with and stops working when it no longer matches; the session that changed its own password or device moves to the new version and stays logged in.

**Ports (Identity):** `UserRepository`, `PasswordHasher`, `TotpService` (generate secret, verify code), `ActivationTokenGenerator`, `SecretEncrypter`.

### ShoppingList

```text
ShoppingList (aggregate root)
  id: ShoppingListId           internal UUID
  ownerId: UserId
  members: Member[]            userId + joinedAt of users who joined through the link (owner excluded), in join order
  shareToken: ShareToken       base64url, 22–64 characters (≥128 bits); the "secret link" used only to JOIN
  name: ListName               1–80 characters after trimming (PD-45)
  items: ListItem[]            in position order; an item's position is its index
  createdAt, updatedAt
  version: int                 moves on every real change (ETag, optimistic lock); loadedVersion is the one it was loaded with (0 = new)

ListItem (entity inside the aggregate)
  id: ListItemId
  content: FreeTextItem(ItemText, 1–120 characters) | ProductItem(ProductId)
  quantity: Quantity           whole number 1–99, 1 by default (PD-45)
  checked: bool
```

`ProductItem` keeps only the product id: name, price and supermarket are always read fresh from the catalog.

**Access rules:** owner and members can read and edit items. Only the owner can rename the list, remove members, regenerate the share token and delete the list (PD-44). A member can leave; the owner cannot (`OwnerCannotLeave`, 409). Anyone else, and a member trying an owner-only action, gets `ShoppingListNotFound` (404, PD-15). Joining with a valid token is idempotent, joining your own list is a no-op, and a removed member can join again. Operations state their intent (PD-43): `check`/`uncheck` set the flag, and a call that changes nothing does not move the version. `moveItem` takes a 0-based position; a position past the end moves the item last, a negative one is `InvalidItemPosition` (422).

**Ports (ShoppingList Domain):** `ShoppingListRepository` (`save` with the version check, throwing `ShoppingListChangedConcurrently`; `remove`; `findById`; `findByShareToken`; `findByUser`, owned or joined) and `ShareTokenGenerator`. **Ports (ShoppingList Application):** `ProductCatalog` (`findByIds` → `CatalogProduct`, available or not) and `UserDirectory` (`usernamesOf`).

**Use cases** (`ShoppingList\Application`), each with an explicit `actorId`: `CreateList`, `JoinList`, `ManageList/{RenameList, RegenerateShareToken, RemoveMember, LeaveList, DeleteList}`, `EditItems/{AddItem, UpdateItem, RemoveItem, ClearCheckedItems}`, and the queries `GetList` and `GetMyLists`. Changing use cases go through `ListUpdater`: load, apply the operation, save; when someone else saved first it runs the whole operation again on a fresh copy, up to 5 attempts (PD-43). Adding a product checks through `ProductCatalog` that it exists and is available (`ProductNotAvailable`, 422).

**Totals:** the estimated total per supermarket is the sum of `price × quantity` of the **available, unchecked** product items of that supermarket, and `itemCount` counts those same items (PD-120); a supermarket whose products are all checked stays at 0 (PD-121). Unavailable products are flagged and left out (PD-22). Free-text items are listed but not priced. It is computed in `GetList` with a fresh price from the `ProductCatalog` port.

**Adapters (ShoppingList Infrastructure):** `DbalShoppingListRepository` (`UPDATE … WHERE version = :loaded`, then members and items rewritten in the same transaction), `RandomShareTokenGenerator` (`random_bytes(32)`, base64url, 43 characters), `CatalogProductCatalog` on Catalog's `GetProductsHandler` (ids → `ProductView`s, one lookup per product) and `IdentityUserDirectory` on Identity's `FindUsernamesHandler`. Controllers take the actor id from the session user's identifier (`UserInterface::getUserIdentifier()`), so they do not depend on Identity's infrastructure.

### Receipts

```text
Receipt (aggregate root, E10)
  id: ReceiptId                     also names the stored photo
  listId: ListId                    the shopping list it belongs to (PD-63)
  supermarketId: SupermarketId      chosen on upload among the enabled ones (PD-64)
  uploaderId: UserId
  photoType: PhotoType              JPEG | PNG | WEBP, from the file's first bytes (PD-68)
  uploadedAt
  status: ReceiptStatus             READING → DRAFT → CONFIRMED (PD-65)
  readBy: ?ReadBy                   AI | OCR | NONE; null while reading (PD-114)
  date: ?ReceiptDate                a day in Europe/Madrid, never in the future (PD-66)
  total: ?Money                     the total paid, more than 0
  lines: ReceiptLine[]              at most 200, in their order on the receipt
  version                           optimistic lock, like lists

ReceiptLine (entity)
  id, kind: PRODUCT | DISCOUNT, text: LineText (1–120), amount: Money (> 0)
  quantity: ?LineQuantity           product lines: units 1–999 or kg as thousandths 1–99 999
  linkedProductId: ?ProductId       product lines only
  suggestedProductId: ?ProductId    shown, not linked until accepted (PD-67)
```

- `Receipt::upload` starts it as `READING`. `completeReading(ReadResult, now)` moves it to `DRAFT` with what was read (a date in the future is left out), or empty and read by `NONE` (`ReadResult::failed()`); a second reading is `ReceiptAlreadyRead` (409).
- Editing: `addProductLine`, `addDiscountLine`, `updateLine` (a new text drops the link and the suggestion, PD-128), `removeLine`, `linkProduct`, `suggestProduct`, `unlink` (discount lines are `NotAProductLine`, 422), `changeDate`, `changeTotal`. While `READING` every edit and `confirm` is `ReceiptStillReading` (409).
- `confirm()` needs a date and a total (`ReceiptNotConfirmable`, 422) and may run again on a confirmed receipt (PD-130). Editing a confirmed receipt keeps it confirmed.
- `difference()` is products − discounts − total as a `ReceiptDifference` (a positive `Money` and its sign, PD-19), null without a total. It never blocks confirming (PD-66).
- `LineText::normalized()` (lowercase, repeated whitespace collapsed) is what the link memory compares (PD-67).

**Ports (Receipts Domain):** `ReceiptRepository` (`save` with the version check, throwing `ReceiptChangedConcurrently`; `remove`; `findById`; `findByList`; `removeByList`), `ReceiptPhotoStorage` (`store`, `read`, `delete`) and `ProductLinkMemory` (`find(supermarketId, text)`, `remember(supermarketId, text, productId)`, the last one wins). **Ports (Receipts Application):** `ListAccess`, `ReceiptProductCatalog` (`bestMatch(supermarketId, text)`, `findByIds`), `ReceiptSupermarkets` (`isEnabled`, `namesOf`), `ReceiptUserDirectory`, `ReceiptReader` (photo → `ReadReceiptData` with its `readBy`, or null when every reader failed) and `ReceiptReadingQueue` (`requestReading`); `SpendingReadModel` (`totalsOf(listId)`) for the spending query.

**Use cases** (`Receipts\Application`), each with an explicit `actorId` and the access check of `ListAccess` (a non-member gets `404`; a receipt of another list is `ReceiptNotFound`): `UploadReceipt` (enabled supermarket, else `SupermarketNotEnabled`, 422; JPEG, PNG or WebP up to 10 MB, else `InvalidReceiptPhoto`, 422; stores the photo, saves the receipt as reading and queues it), `ReadReceipt` (the worker: reads the photo, completes the reading, then `LineLinker` links every product line the memory knows and suggests the most similar product for the others; a receipt deleted meanwhile is skipped, PD-129), `EditReceipt/{UpdateReceipt, AddLine, UpdateLine, RemoveLine, LinkLine, UnlinkLine, DeleteReceipt}` (`AddLine` and a text change in `UpdateLine` run `LineLinker` too, PD-128; `LinkLine` checks the product is of the receipt's supermarket, else `ProductNotOfSupermarket`, 422; `DeleteReceipt` works in any status and deletes the photo), `ConfirmReceipt` (confirms, then remembers "text → product" of every linked line, PD-67; it never touches list items or the catalog, PD-71), `RemoveListReceipts` (on `ShoppingListDeleted`) and the queries `GetReceipt`, `GetReceiptPhoto`, `GetListReceipts` (`pending` newest upload first, `confirmed` newest date first) and `GetListSpending` (confirmed receipts only, per month of the receipt date and per supermarket, newest month first, PD-70). Edits go through `ReceiptUpdater`, which runs the edit again on a fresh copy when someone else saved first, up to 5 attempts.

**Adapters (Receipts Infrastructure):** `DbalReceiptRepository` (`UPDATE … WHERE version = :loaded`, then lines rewritten, so an edit never brings back a deleted receipt), `DbalProductLinkMemory` (upsert on `(supermarket_id, normalized_text)`), `DbalSpendingReadModel` (`SUM(total_cents)` grouped by month and supermarket), `FilesystemReceiptPhotoStorage` (one file per receipt id in `RECEIPT_STORAGE_DIR`, written aside and renamed), `MessengerReceiptReadingQueue` and the Messenger handlers `ReadReceiptMessageHandler` and `ShoppingListDeletedMessageHandler`, `ShoppingListListAccess`, `CatalogReceiptProductCatalog`, `CatalogReceiptSupermarkets`, `IdentityReceiptUserDirectory`, the API controllers, and the readers: `AiThenOcrReceiptReader` is the `ReceiptReader` (PD-112, PD-153); it asks `OpenAiCompatibleReceiptAi` (the prompt and the JSON schema of the E10.40 spike, with a photo `ImageMagickReceiptPhotoPreparer` reduces to a JPEG of 1600 px at most) and, as fallback, `TesseractReceiptOcr` (ImageMagick grayscale, 2000 px wide and a local adaptive threshold, then Tesseract `spa+cat`) with the parser of the receipt's chain (`MercadonaReceiptParser`, `BonpreuEsclatReceiptParser`, `AldiReceiptParser`). A supermarket without a parser has no OCR, and an OCR text where the parser finds nothing is a failure.

**Catalog query API for receipts:** `SuggestProductsHandler` (E10.7): a receipt text and a supermarket give its most similar products, available or not. `WordPrefixSimilarity` (Catalog domain service) counts the query words that match the start of a word in the name or brand, ignoring case, accents and punctuation (`ENT.` → "Entera"); ties go by name. `DbalSuggestionCandidates` returns the products of the supermarket whose name or brand contains any of the words (a superset, at most 200, those with more words first), which the handler scores.

### Recipes

```text
Recipe (aggregate root, E18)
  id: RecipeId
  ownerId: UserId
  name: RecipeName                  1–80 characters after trimming (PD-132)
  shareToken: ShareToken            secret of the link, like a list's (PD-136)
  recipients: Recipient[]           userId + joinedAt, in join order; never the owner
  ingredients: Ingredient[]         at most 50, in the order added (PD-132)
  linkedListIds: ListId[]           lists of ShoppingList it is shared with (PD-139)
  version                           optimistic lock and ETag, like lists (PD-43, PD-174)

Ingredient (entity)
  id, content: FreeTextIngredient (IngredientText, 1–120) | ProductIngredient (ProductId)
  quantity: IngredientQuantity      1–99 (PD-133)
```

- `rename`, `addFreeTextIngredient` (always a new ingredient), `addProductIngredient` (a product already there gets the quantity added; above 99 is `InvalidIngredientQuantity`, 422), `changeIngredientQuantity` and `removeIngredient` have no actor: who may edit depends on list membership, which the application checks. The 51st ingredient is `TooManyIngredients` (422).
- `join` is idempotent and a no-op for the owner; `leave` is `OwnerCannotLeaveRecipe` for the owner and `NotARecipient` for anyone who does not follow it by link (both 409). `removeRecipient`, `regenerateShareToken`, `delete`, `linkToList` and `unlinkFromList` are owner-only (`RecipeNotFound` otherwise, PD-15); removing someone who is not a recipient is `RecipientNotFound` (404). `forgetList` drops a link without an actor, for a list that was deleted or that the owner left (PD-170). `duplicate` builds a new, unshared and unlinked recipe of another owner with the same name and ingredients (PD-171).

**Ports (Recipes Domain):** `RecipeRepository` (`save` with the version check, throwing `RecipeChangedConcurrently`; `remove`; `findById`; `findByShareToken`; `findByUser`, owned or followed; `findLinkedToLists`) and `ShareTokenGenerator`. **Ports (Recipes Application):** `UserLists` (`listsOf(userId)`, `canAccess(userId, listId)`), `ListItems` (`addIngredients(actor, listId, ingredients)` → `AddedToList`), `RecipeProductCatalog` and `RecipeUserDirectory`.

**Access** (`RecipeAccess`): the owner, a recipient, or a user of a list the recipe is linked to (role `owner`, `recipient` or `list`; a recipient who is also in a linked list is a `recipient`). List membership is asked to ShoppingList on every request, so it follows the list: joining gives access, leaving takes it away. Anyone else gets `RecipeNotFound` (404).

**Use cases** (`Recipes\Application`), each with an explicit `actorId`: `CreateRecipe`, `JoinRecipe` (unknown, malformed or regenerated token → `RecipeLinkNotValid`, 404), `ManageRecipe/{RenameRecipe, DeleteRecipe, LeaveRecipe, RemoveRecipient, RegenerateRecipeShareToken, DuplicateRecipe}`, `LinkLists/{LinkRecipeToList, UnlinkRecipeFromList, RemoveLinksOfList, UnlinkOwnerRecipesFromList}` (linking needs a list the owner owns or has joined, else `RecipeListNotFound`, 404), `EditIngredients/{AddIngredient, UpdateIngredient, RemoveIngredient}` (adding a product checks it is available, else `ProductNotAvailable`, 422), `AddRecipeToList` (PD-135; the recipe does not change) and the queries `GetMyRecipes` (`mine` and `shared`, ordered by name ignoring case and accents, each with the viewer's lists it is linked to) and `GetRecipe` (products read fresh from the catalog; the share token, the recipients and the linked lists only for the owner). Changes go through `RecipeUpdater`, which runs the operation again on a fresh copy when someone else saved first, up to 5 attempts (PD-43).

**ShoppingList query API for recipes:** `EditItems/AddIngredientsHandler` (E18.5) adds a batch of ingredients in one saved change and answers `{added, alreadyInList, unavailable}`; `ShoppingList::holdsUnchecked` decides what is already there (PD-135). `LeaveList` and `RemoveMember` publish `ShoppingListMemberLeft` after saving (PD-170).

**Adapters (Recipes Infrastructure):** `DbalRecipeRepository` (`UPDATE … WHERE version = :loaded`, then recipients, ingredients and links rewritten in the same transaction), `RandomShareTokenGenerator`, `ShoppingListUserLists`, `ShoppingListListItems`, `CatalogRecipeProductCatalog`, `IdentityRecipeUserDirectory`, the Messenger handlers `ShoppingListDeletedMessageHandler` and `ShoppingListMemberLeftMessageHandler`, and the API controllers.

## Backend structure

```text
backend/
├── src/
│   ├── Catalog/
│   │   ├── Domain/
│   │   │   ├── Model/           # Supermarket, Product, PriceSnapshot
│   │   │   ├── ValueObject/     # Packaging, UnitPrice, UnitOfMeasure...
│   │   │   ├── Port/            # ProductRepository, SupermarketCatalogSource...
│   │   │   ├── Service/         # UnitPriceCalculator, SectionMapping (pure)
│   │   │   └── Exception/
│   │   ├── Application/
│   │   │   ├── IngestCatalog/   # IngestCatalogCommand + IngestCatalogHandler
│   │   │   ├── SearchProducts/  # SearchProductsQuery + handler + result DTO; SearchUnavailable (503, PD-105)
│   │   │   ├── ReindexProductSearch/ # ReindexProductSearchHandler + ProductSearchIndex port (PD-100)
│   │   │   ├── GetProduct/      # GetProductQuery + handler + ProductView; GetProductsHandler (query API for lists)
│   │   │   ├── ListSupermarkets/ # ListSupermarketsQuery + handler
│   │   │   ├── PrunePriceHistory/ # PrunePriceHistoryCommand + handler (PD-46)
│   │   │   ├── FindUnmappedCategories/ # query + handler + StoredCategories port (PD-95)
│   │   │   └── GetPriceHistory/ # GetPriceHistoryQuery (PriceHistoryRange, PD-47) + handler + PriceHistory DTO
│   │   └── Infrastructure/
│   │       ├── Persistence/Dbal/
│   │       ├── Search/          # Typesense: client, index, read model, SearchWords, SynonymFile (E16)
│   │       ├── Source/Mercadona/
│   │       ├── Source/BonpreuEsclat/
│   │       ├── Source/Aldi/
│   │       ├── Api/             # controllers
│   │       ├── Http/            # HTTP client of the supermarket sources
│   │       ├── Scheduler/       # CatalogSchedule: ingestion and price history prune
│   │       └── Console/         # app:catalog:ingest, app:catalog:prune-history, app:catalog:unmapped-categories, app:catalog:reindex-search
│   ├── Identity/
│   │   ├── Domain/ Application/ Infrastructure/   # same layout; Symfony Security + scheb/2fa adapters live in Infrastructure/Security
│   ├── ShoppingList/
│   │   ├── Domain/ Application/ Infrastructure/   # same layout
│   ├── Receipts/
│   │   ├── Domain/ Application/ Infrastructure/   # same layout; Infrastructure/{Api, Persistence/Dbal, Storage, Messenger, Reading, ShoppingList, Catalog, Identity}
│   ├── Recipes/
│   │   ├── Domain/ Application/ Infrastructure/   # same layout; Infrastructure/{Api, Persistence/Dbal, Security, Messenger, ShoppingList, Catalog, Identity}
│   └── Shared/
│       ├── Domain/              # Clock port, ValueObject/ (Money, Currency, Uuid), Exception/ (PD-18; Unavailable → 503)
│       ├── Application/
│       └── Infrastructure/      # SystemClock, RandomTokenGenerator, Symfony kernel glue
├── tests/
│   ├── Unit/                    # Domain + Application, in-memory fakes, no I/O
│   ├── Integration/             # DBAL repos vs real MySQL, adapters vs recorded fixtures
│   ├── Functional/              # HTTP API through Symfony kernel
│   └── Fixtures/                # recorded supermarket responses (JSON/HTML)
├── migrations/
├── config/
└── deptrac.yaml
```

Test folders mirror `src/` (for example, `tests/Unit/Catalog/Domain/ValueObject/PackagingTest.php`). Reusable test doubles of shared ports live in `tests/Support/` (for example `FixedClock`).

### Shared kernel

| Class | Notes |
| --- | --- |
| `Shared\Domain\ValueObject\Money` | Integer cents, `Currency::EUR` only. `eur()`, `add()`, `multiply(int)`, `equals()`, `compareTo()`, `isGreaterThan()`, `isLessThan()`. Never negative (PD-19). |
| `Shared\Domain\ValueObject\Uuid` | Canonical `8-4-4-4-12` hex string, normalized to lowercase. It only validates; generation belongs to an `IdGenerator` port. |
| `Shared\Domain\ValueObject\UserId` | Wraps a `Uuid`. Other contexts know users only by this id. |
| `Shared\Domain\Clock` | Port returning the current `DateTimeImmutable`. `Shared\Infrastructure\Clock\SystemClock` implements it in **UTC**; tests use `Tests\Support\FixedClock`. |
| `Shared\Domain\IdGenerator` | Port returning a new `Uuid`. `Shared\Infrastructure\Id\UuidV7Generator` implements it with time-ordered UUIDv7 (`symfony/uid`); tests use `Tests\Support\SequentialIdGenerator`. |

## Frontend structure

Feature-first (screaming) folders. Each feature has a light hexagonal split. Shared UI follows **atomic design**, and screens follow **container/presentational**.

```text
frontend/src/
├── features/
│   ├── catalog/
│   │   ├── domain/          # types + pure functions (formatUnitPrice, isCheapest)
│   │   ├── application/     # hooks/use cases (useProductSearch) depending on ports
│   │   ├── infrastructure/  # API client implementing the port (fetch), DTO mappers
│   │   └── ui/
│   │       ├── containers/  # SearchPageContainer: wires hooks → presentational
│   │       └── components/  # ProductResultList, PriceTag... (props only, no fetching)
│   ├── auth/                # login, activation, 2FA setup, session (current user)
│   ├── admin/               # user management
│   ├── shopping-list/       # same layout
│   ├── receipts/            # same layout (E10)
│   └── recipes/             # same layout (E18): recipe book, recipe page, join page
├── shared/
│   ├── ui/                  # atoms/ molecules/ organisms/ templates/
│   ├── i18n/                # react-i18next setup + locales/es.json
│   └── http/                # base fetch wrapper, error mapping, 401 → login redirect
├── app/                     # router (with auth/admin guards), providers, layout
└── main.tsx
```

Rules:

- The `@/` import alias points to `src/`.
- Boundaries inside a feature are enforced by ESLint (`no-restricted-imports` in `frontend/eslint.config.js`): `domain/` cannot import React, `application/`, `infrastructure/` or `ui/`; `application/` cannot import `infrastructure/` or `ui/`.
- i18n: `createI18n()` in `shared/i18n` loads `locales/es.json`. In tests, any key rendered without a translation fails the test (`src/test/setup.ts`).
- Test helpers live in `src/test/`: `renderWithProviders`, the MSW `server` (unhandled requests fail the test), the test i18n instance and in-memory fakes of each port (`FakeProductCatalog` knows `products` and answers price histories with `respondHistory`; `FakeRecipes` shares the user, the lists and the catalog of a `FakeShoppingLists`, so adding a recipe to a list follows PD-135 on those lists). The test query client has `retry: false` and `retryDelay: 0`, so a hook with its own retry policy fails at once.
- Presentational components get data through props, render it, and emit events. They never fetch.
- Containers hold state and data access. They contain no styling logic and no Tailwind classes beyond layout.
- Styling uses Tailwind utilities **with theme tokens only**. Arbitrary values (`w-[13px]`, `text-[#3a3a3a]`) are not allowed. If a value is missing, add it to the theme.
- Repeated class combinations become an atom or molecule (with `cva` variants), never a copy-pasted string. `@apply` is avoided.
- Theme tokens live in `@theme` in `frontend/src/index.css`. Tailwind's default colors, font sizes, fonts and radii are **reset**, so only these tokens exist:
  - Colors: `background`, `surface`, `border`, `foreground`, `muted`, `primary` (+ `-hover`, `-foreground`), `danger` (+ `-hover`, `-foreground`), `focus`, and one per supermarket with a readable foreground: `mercadona`, `bonpreu`, `aldi` (+ `-foreground`) (PD-20).
  - `qr` and `qr-background` are fixed (black on white in both themes) and are only used by `QrCode` (PD-78).
  - **Dark theme** (E11, PD-74 to PD-79): `:root[data-theme='dark']` redefines every color token except the QR ones, with `color-scheme: dark` (`:root` has `color-scheme: light`), so native controls follow the theme. Components use the same token names in both themes and never `dark:` variants. `shared/ui/theme.test.ts` checks that every token has a dark value and that every text/background pair the UI uses reaches WCAG AA (4.5:1) in both themes, with `contrastRatio()` from `shared/ui/contrast.ts`. A new token needs a dark value, and a new text/background pair goes into that test.
  - Font sizes `xs`–`3xl`, font `sans`, radii `sm`, `md`, `lg`, `xl`, `full`, elevation shadows `sm`, `md`, `lg` (redefined, deeper, in the dark theme; PD-158) and the spacing unit `--spacing: 0.25rem`. `pb-safe` is a utility that pads the bottom with the device's safe-area inset.  `bottom-nav` sits a fixed bar right above the bottom navigation of a phone.
  - A new token must also be added to `cn()` (`shared/ui/lib/cn.ts`) so `tailwind-merge` resolves conflicts correctly.
- `cn()` joins classes and lets the last conflicting utility win. Atoms (`shared/ui/atoms`): `Alert` (an error message with `role="alert"`), `QrCode` (an SVG QR code of `value`, dark on light with a 4-module quiet zone, from `qrcode`; PD-41), `Button` (`variant`: primary, secondary, danger; `size`: sm, md), `Input` (`invalid`), `Label`, `Select` (native, same look as `Input`), `Text` (`as`, `size`, `tone`: default, muted, danger; `weight`). Molecules (`shared/ui/molecules`): `FormField` (a labelled `Input` with an optional `hint` and `error`, both linked with `aria-describedby`; an error marks the input invalid), `SearchBox` (controlled `role="search"` form with a labelled search box; a submit button only when `onSubmit` is given; Enter never reloads) and `Pagination` (previous / next and a status text; the caller passes the copy). Shared components take their copy as props; feature components read it with `t()`.
- Redesign building blocks (E22, phase A): atoms `Icon` (a `lucide-react` icon; sizes `sm`, `md`, `lg`; decorative unless it has a `label`; PD-157) and `Card` (`flat`, `elevated`, `interactive`; a link when it has `href`); molecules `EmptyState` (icon, title, optional description and action), `Sheet` (modal bottom sheet: Escape, backdrop, focus trap) and `Menu` (arrow-key list of actions; an action with `selected` is a checked `menuitemradio`); organisms `PopupPanel` (a button that opens a sheet below `md` and a dropdown from `md` up), `ActionMenu` (a "⋯" `PopupPanel` of actions; PD-159), `BottomNav` and `TopNav` (the main navigation; PD-155). The window size comes from the `Viewport` port (`shared/ui/viewport`, a `matchMedia` adapter for the `md` breakpoint, a fake in tests) through `useIsDesktop()`. Phase E (E22.21, PD-154): receipts, profile, administration and the login, setup and activation forms use `Card` (`elevated`) with no change of structure, and `Button`, `Input` and `Select` are 44 px high below `md` (`h-11 md:h-10`, `sm` buttons `md:h-8`).
- `AppShell` (E22.8, PD-155, PD-163): for a logged-in user outside `/login`, `/setup` and `/activate/:token`, it shows the `TopNav` (brand, Listas / Recetas / Buscar / Perfil (PD-172), a search field that goes to `/search?q=`, the user menu) from `md` up, and below `md` a compact top bar (app name, user menu) plus the fixed `BottomNav`. The entry of the section the page belongs to is marked with `aria-current="page"` (`app/navigation.ts`). Home, the open list and search use a wide content area; the other pages a narrow one (PD-156). The page background is `surface`.
- `prettier-plugin-tailwindcss` sorts classes, also inside `cva()` and `cn()`.
- HTTP: `createHttpClient({ baseUrl })` in `shared/http` wraps `fetch` (`get`, `post`, `put`, `patch`, `delete`). It sends same-origin cookies and JSON, adds `X-Requested-With: XMLHttpRequest` to every request that is not a `GET` (CSRF, E3.18), resolves with the parsed body as `unknown` (`undefined` when empty) and rejects with typed errors: `UnauthorizedError` (401), `NotFoundError` (404), `ConflictError` (409), `ValidationError` (422), `TooManyRequestsError` (429), `ServerError` (5xx), `HttpError` for any other status, and `NetworkError` when no response arrives. `getConditional(path, { etag })` sends `If-None-Match` and resolves with `{ notModified: true }` on a `304` or `{ notModified: false, body, etag }`; the list page polls with it (PD-7). Each error carries the parsed `problem` (falling back to the status when the body is not problem+json). Feature `infrastructure/` maps the `unknown` body to domain types; the UI picks Spanish copy from the error class, never from `problem.detail`.
- Unexpected API bodies: feature `infrastructure/` rejects a successful response whose body does not have the expected shape with `UnexpectedResponseError` (`shared/http/errors.ts`).
- Ports of a feature live in its `application/` and are injected with a React context (e.g. `ProductCatalogContext`), so hooks never import `infrastructure/` and tests pass an in-memory fake.
- Catalog feature (`features/catalog`):
  - `domain/`: types (`Product`, `ProductDetail`, `ProductSearchPage`, `Supermarket`, `Packaging`, `UnitPrice`, `Unit`, `CheapestUnitPriceCents`) and pure functions `formatPrice(cents)` (`1,25 €`), `formatUnitPrice(unitPrice, unitSymbols)` (`0,83 €/L`, `9,00 €/kg`, `0,30 €/ud`), `formatPackaging(packaging, unitSymbols)` (`1,5 L`, `0,5 kg`, `6 ud`) and `isCheapest(product, cheapestUnitPriceCents)` (lowest unit price of its unit over the whole query, PD-33). Price history (`domain/priceHistory.ts`, E5.6): `PriceHistory` and `PricePoint` (`capturedAt` as a `Date`, shelf `priceCents`, `unitPrice`), the periods `30d`, `6m` (default), `1y`, `all` (PD-48), `collapseEqualPrices(points)` (keeps the first point of each run of equal prices and always the last one, so a run is one flat segment that reaches the latest snapshot), `priceRange(points)` (`{minCents, maxCents}` or `null`) and `periodStart(period, now)` (the first day of the period as `YYYY-MM-DD` in Europe/Madrid, a day past the end of a shorter month becoming its last day; `null` for `all`). Formats use `Intl` with `es-ES`. The unit symbols (`kg`, `L`, `ud`) are UI copy: they live in `es.json` (`catalog.units`) and `ui/useUnitSymbols()` reads them for the formatters.
  - `application/`: port `ProductCatalog` (`searchProducts`, `getProduct`, `listSupermarkets`, `getPriceHistory(productId, {from?, to?})`), `ProductCatalogContext` / `useProductCatalog()` (the app provides `createCatalogApi(createHttpClient({ baseUrl: window.location.origin }))` through `App`'s `productCatalog` prop), `useSupermarkets()` (enabled supermarkets for the filter; an empty list while loading or on failure, so the filter offers only "all"), and `useProductSearch({ text, supermarket?, page? })` on TanStack Query. The initial text is searched at once (landing on a search URL); later changes of the text wait 300 ms without typing (`SEARCH_DEBOUNCE_MS`); the filter and the page apply at once. A trimmed text shorter than 2 characters (`MIN_SEARCH_LENGTH`) does not query and is `idle` at once, without the debounce (clearing the box); a valid text still waiting for the debounce is `loading`. Pagination is page-based (`page` input, `keepPreviousData` keeps the previous page on screen while the next loads); the caller resets the page when the text or the filter changes. It returns `{ status: 'idle' | 'loading' | 'error' | 'success' }`, with `error` and `retry()` on error, and `data` and `isFetching` on success. `useProduct(id)`: `loading`, `notFound` (a `404` is not retried), `error` with `retry`, or `success` with the product. `usePriceHistory(id, period, now?)` asks for `from = periodStart(period, now)` (no `to`) and keeps the previous history on screen (`isFetching`) while another period loads.
  - `infrastructure/`: `createCatalogApi(httpClient)` implements `ProductCatalog` over `GET /api/products`, `GET /api/products/{id}`, `GET /api/products/{id}/price-history` and `GET /api/supermarkets`, validating every body into domain types (an unparsable `capturedAt` is an `UnexpectedResponseError`).
  - `ui/components/`: `SupermarketBadge` (atom; the chain's theme colors, neutral for any other), `ProductImage` (atom; the catalog image, lazy by default, or a grey `role="img"` "Sin imagen" placeholder when the URL is `null` or fails to load, PD-98; `cva` variants `size` `sm` 48 px / `md` 64 px / `lg` 96 px and `faded`; used by `ProductCard` at `md`, `ProductDetailView` at `lg` with eager loading, and by the shopping list's `ListItemRow` and `ProductSuggestions` at `sm`, PD-97), `SupermarketFilter` (molecule; "Todos" + the enabled supermarkets), `PriceTag` (molecule; shelf price and unit price, `highlighted` variant with a "Más barato" label), `ProductCard` (organism; `ProductImage`, name linking to the product page, brand, badge, packaging, `PriceTag`) and `ProductResultList` (organism; a labelled list that highlights each product for which `isCheapest(product, cheapestUnitPriceCents)` holds, PD-33). Product page (E5.7, PD-48, PD-49): `PriceHistoryChart` (organism; an SVG step line in a 600 × 200 view box that scales with its width, after `collapseEqualPrices`, from the first to the last snapshot; one snapshot is a single point; `role="img"` with the period and the min and max as its name, and the first and last day below), `PriceHistoryPeriodSelector` (molecule; the four periods as pressed / not pressed buttons), `PriceSummary` (molecule; a `<dl>` of minimum, maximum and current price, only the current one without snapshots), `PriceHistoryPanel` (organism; "Evolución del precio": selector, then loading, error with retry, "no prices in this period" or chart, and the summary; `aria-busy` while another period loads), `ProductDetailView` (organism; the product, an "unavailable" flag, the actions and the history) and `ProductNotFound`.
  - `domain/productPath(id)` (`/product/<id>`) is how other features link to the product page: the search cards and the product items of a list (`ListItemRow`; not a product the catalog no longer knows).
  - `ui/containers/ProductPageContainer` is `/product/:productId`: `useProduct` and `usePriceHistory` with the period in local state (`6m` by default). It shows loading, "Producto no encontrado" for a `404`, an error with retry, or `ProductDetailView` with `PriceHistoryPanel`. "Añadir a una lista" comes from `renderProductActions` (wired in `app/routes.tsx` like the search page) and is offered only for an available product.
  - `ui/containers/SearchPageContainer` is the `/search?q=&supermarket=&page=` page. The URL is the source of truth: typing writes `q` with a history *replace* and drops `page`; choosing a supermarket ("Todos" removes the param) and changing page push a new entry, and the filter also drops `page`. The first page is never written as `page=1`. The search box keeps its text in local state (the URL commits a moment after each key press) and follows the URL on Back / Forward. States: idle (type at least 2 characters), loading, error (with retry), empty ("No hay resultados para «…»"), results (total, list, pagination; the previous page stays on screen with `aria-busy` while the next loads). An optional `list` parameter (PD-82) is kept on every URL change and handed, untouched, to `renderProductActions(product, listId)` and `renderListLink(listId)`: the catalog does not know what it means, `app/routes.tsx` wires it to the shopping-list feature.
- Auth feature (`features/auth`):
  - `domain/`: `CurrentUser` (`id`, `username`, `role`), `Role` (`ADMIN`, `USER`), `isAdmin(user)`, `ActivationLink` (`username`, `expiresAt`), `TotpEnrollment` (`secret`, `provisioningUri`), `meetsPasswordPolicy(password)` (PD-37, the same rules as the API's `PlainPassword`, counting characters, not bytes) and `safeRedirectTarget(next)`: the page to open after login. Only a path of this app is accepted (never another site, a `//host` URL or the login page itself); anything else is `/`.
  - `application/`: port `AuthGateway`, injected with `AuthGatewayContext` (`App`'s `authGateway` prop): session (`getCurrentUser` → the user or `null`, `logIn`, `verifyLoginCode`, `logOut`), activation (`getActivationLink`, `setInitialPassword`, `confirmTotpEnrollment`), setup (`isSetupRequired`, `completeSetup`) and profile (`changePassword`, `startTotpReEnrollment`, `confirmTotpReEnrollment`). Hooks:
    - `useCurrentUser()` loads the session once: `loading`, `error` with `retry`, `anonymous` (with `loggedOut` when the user logged out on purpose) or `authenticated` with `user`. `useSetCurrentUser()` stores the user after a login or an activation. `useEndSessionOnUnauthorized()` watches every query and mutation: any `401` makes the session anonymous.
    - `useLogin()` runs the two login steps (`invalidCredentials`, `invalidCode`, `tooManyAttempts`, `failed`). `useLogout()` ends the session (a `401` counts as logged out; a network error keeps it and says so) and drops the cached data of that user.
    - `useActivation(token)`: `checking`, `checkFailed` (retry), `invalid` (a `404` at any step), `password`, `totp`, then `activated`, which also logs the user in.
    - `useSetupStatus(enabled)` asks `GET /api/setup` once, only for an anonymous visitor; a failed check lets the app carry on. `useCompleteSetup()` creates the first admin and returns their activation token.
    - `useChangePassword()` checks PD-37 before sending, so a `422` means a wrong current password or code. `useTotpReEnrollment()`: `proof` (password + current code), then `confirm` (the new device's code, or cancel); a `409` (nothing to confirm) starts over.
  - `infrastructure/`: `createAuthApi(httpClient)` over `/api/auth/*`, `/api/setup` and `/api/me/*` (a `401` on `/api/auth/me` is `null`; a `404` on `GET /api/setup` means not required).
  - `ui/containers/`:
    - `LoginPageContainer` (`/login?next=`): username and password, then the TOTP code ("Volver" goes back and clears the password). Once logged in, or when already logged in, it goes to `safeRedirectTarget(next)`.
    - `ActivationPageContainer` (`/activate/:token`): greets the user, asks for a password (with the policy as hint), shows the QR code and the manual secret, asks for a code, then opens `/`. An unknown, expired or used link shows "Este enlace no funciona".
    - `SetupPageContainer` (`/setup`): setup code + username of the first admin (PD-14), then their `/activate/:token`. Once users exist it goes to `/`.
    - `ProfilePageContainer` (`/profile`, PD-38): "Cambiar contraseña" (current password, current code, new password) and "Cambiar de app de autenticación" (proof, then the new device). Both say the other sessions ended.
    - `UserMenuContainer`, in the app bars (E22.7, PD-155): the avatar with the user's initials opens a menu with the user name, the theme choice (Sistema, Claro, Oscuro), "Perfil", "Administración" for an ADMIN only (PD-15) and "Salir".
  - `ui/components/`: `LoginCredentialsForm`, `LoginCodeForm`, `NewPasswordForm`, `TotpEnrollmentForm` (QR code, manual secret, code; optional cancel), `SetupForm`, `ChangePasswordForm`, `TotpProofForm`, `UserMenu`.
- Admin feature (`features/admin`, ADMIN only):
  - `domain/`: `AdminUser` (`id`, `username`, `role`, `status`: `PENDING_ACTIVATION` / `ACTIVE` / `DISABLED`, `createdAt`, `activationExpiresAt`), `ActivationLinkGrant` (a link shown once), `activationPath(grant)` and `formatDateTime(date)` (`13/11/2026, 10:05`, in the browser's time zone).
  - `application/`: port `UserAdministration` (`listUsers`, `createUser`, `regenerateActivationLink`, `resetUser`, `disableUser`, `enableUser`, `changeRole`), injected with `UserAdministrationContext` (`App`'s `userAdministration` prop). `useUsers()`, `useCreateUser()` (`taken` on 409, `invalid` on 422) and `useUserActions()` (one action at a time; a `409` is a rule of PD-34 to PD-36 and gets its own message). The list reloads after each change.
  - `infrastructure/`: `createAdminApi(httpClient)` over `/api/admin/users/*`.
  - `ui/`: `UsersPageContainer` is `/admin/users`: the create form, the users (`UserList`) with their role, status and link expiry, and per user the actions that apply (`UserActionButtons`, PD-42). A new link (create, regenerate or reset) appears once in `ActivationLinkPanel` as the full URL with "Copiar enlace", until "Hecho".
- Route guards (`app/guards`), from the outside in:
  - `RequireSetupDone` wraps `/login` and every page that needs a session. While a fresh instance has no users it sends everyone to `/setup` (PD-14). `/setup` and `/activate/:token` are outside it.
  - `RequireAuth` wraps every route except `/login`, `/setup` and `/activate/:token`. While the session loads it shows "Cargando…". An anonymous visitor goes to `/login?next=<path + query>` (just `/login` from `/` or after a logout), so a `/join/:token` link comes back after login. It also calls `useEndSessionOnUnauthorized()`, so a session that ends while the app is open sends the user to the login page.
  - `RequireAdmin` goes inside `RequireAuth` (around `/admin/users`) and renders the not-found page to a non-admin, never a "forbidden" message (PD-15).
- Theme feature (`features/theme`, E11):
  - `domain/`: `ThemePreference` (`system`, `light`, `dark`), `Theme` (`light`, `dark`), `parseThemePreference(value)` (anything unknown or missing is `system`, PD-75) and `resolveTheme(preference, systemPrefersDark)` (`system` follows the system; no system preference counts as light, PD-74).
  - `application/`: ports `ThemePreferenceStore` (`read`, `write`) and `SystemColorScheme` (`prefersDark`, `subscribe`). `ThemePreferenceProvider` wraps the router in `App` (whose `themePreferenceStore` and `systemColorScheme` props default to the browser adapters; tests pass `InMemoryThemePreferenceStore` and `FakeSystemColorScheme`). It sets `data-theme` on `<html>`, and while the preference is `system` it repaints when the system scheme changes, on every page, the login included. `useThemePreference()` returns `preference` and `setPreference`.
  - `infrastructure/`: `createLocalStorageThemePreferenceStore()` under the key `jolo-market.theme` (`THEME_STORAGE_KEY`); `system` removes the key, and an unavailable `localStorage` reads `system` and never throws. `createMatchMediaSystemColorScheme()` reads `(prefers-color-scheme: dark)`; without `matchMedia` the system is light.
  - **Before the first paint** (PD-75), the inline `<script id="theme-boot">` in the `<head>` of `frontend/index.html` reads the same key and `matchMedia` and sets `data-theme`, so no page flashes the wrong theme. It mirrors `resolveTheme()`; `themeBootScript.test.ts` runs it for every preference and system scheme and compares the result.
  - `ui/`: none. The theme choice lives in the `UserMenu` of the auth feature, which reads and writes it through `useThemePreference` (PD-76, PD-155).
- Home (`features/home`): the home page greets the user by name (the username comes from `app/HomeRoute`, so `home` never imports `auth`), has a search box that opens `/search?q=…`, and below it "Mis listas" with the "Nueva lista" button and the list cards (PD-160, PD-164).
- Shopping-list feature (`features/shopping-list`):
  - `domain/`: `ShoppingList`, `ListItem` (text or product; a product the catalog no longer knows has `null` fields; every item has its `section` and `sectionOverride`, and its product the catalog `section`, PD-96, PD-119), `ListSummary`, `ListRole`, `sections.ts` (`SECTIONS`: the thirteen section ids in the order of PD-90, `SectionId`, `isSectionId`, and `groupBySection(items)`: the unchecked items grouped by `section` in that order, list order inside each group and no empty group, plus the checked items apart in list order, PD-93; the supermarket filter passes its products through it too), pure functions in `supermarketFilter.ts` for the supermarket filter (`supermarketChips`: one per entry of `totals`, PD-84; `isSupermarketChip`, PD-86; `itemsOfSupermarket`: that chain's products, available or not, PD-85; `hiddenWithoutSupermarket`: free-text items and products without a supermarket, PD-85), pure functions in `suggestions.ts` for the add-item suggestions (`suggestionOptions`: the text option, then at most 10 products, PD-80; `highlightAfter`: arrow-key highlight that wraps and clears on a new text, PD-81; `searchResultsPath(text, listId)`), and pure functions `itemsForDisplay` (unchecked first, then checked, each in `position` order, PD-45), `isOwner`, `withItemChecked`, `unpricedItems` (unavailable products, left out of the totals), `joinPath(token)` and the PD-45 checks for name, text and quantity.
  - `application/`: port `ShoppingLists` over every `/api/lists` route, injected with `ShoppingListsContext` (`App`'s `shoppingLists` prop). `useShoppingList(id)` polls every 5 s only while the page is visible, keeps the ETag and treats a `304` as unchanged; a `404` is `notFound`. `useMyLists`, `useCreateList`, `useJoinList`, `useListItems` (add, quantity, section (`changeSection(itemId, section | null)` → `updateItemSection`, PD-92), remove; check/uncheck is shown at once and undone if the API fails, PD-43), `useAddProductToList` and `useListManagement` (regenerate link, remove member, delete, leave).
  - `infrastructure/`: `createShoppingListApi(httpClient)`, validating every body into domain types.
  - `ui/containers/`: `MyListsContainer` (home: a "Nueva lista" button that reveals the `CreateListForm` with its field focused, closing after creating or on cancel, PD-164; `MyListsList` below it), `ListPageContainer` (`/lists/:listId`: a `ListHeader` (breadcrumb "Listas / <name>", name, owner, progress and, for the owner on a phone, a share icon that copies the link and confirms it, PD-168), then, from `md` up, two columns: the items on the left and a sticky `aside` "Resumen y ajustes de la lista" on the right with the pending total per supermarket, the share link, the receipts section (`renderListExtras`), the members panel and the delete / leave action; below `md` the same `aside` follows the items and the pending total is a fixed bar above the bottom navigation (PD-156). The add form stays stuck to the top of the screen below `md`. Items are grouped in elevated cards by section (a `SectionHeader` with the item count and a list named after the section per group, PD-93), and the checked items are in a last card behind a collapsed "Comprado (n)" toggle (`PurchasedGroup`, PD-167), all inside the "Elementos de la lista" list; add form with catalog suggestions from the catalog `useProductSearch` (PD-80, PD-81), the supermarket filter read from and written to the `supermarket` parameter (`/lists/:listId?supermarket=<supermarketId>`; choosing a chip pushes a history entry, "Todos" removes the parameter, and a value that names no chip is replaced out of the URL, PD-86) with the notice of hidden items without a supermarket (PD-85); the container reads the window size through `useIsDesktop`), `JoinPageContainer` (`/join/:token`: joins and opens the list; an invalid or revoked link shows "Este enlace no funciona") `AddToListContainer` (the "Añadir a una lista" picker on each search result, wired in `app/routes.tsx` through `SearchPageContainer`'s `renderProductActions`, so the catalog never imports this feature; with the search's `list` and that list among "My lists" it is a single "Añadir a la lista" button that adds straight to it, PD-82) and `BackToListContainer` ("Volver a <list name>" on `/search?list=`, nothing for an unknown or inaccessible list). Deleting the list and regenerating the link ask first (PD-42 style).
  - `ui/components/`: `MyListsList` (a `Card` per list in one column on a phone and three from `md` up, the whole card being the link to the list; role, "x de y comprados" with a `progressbar`, "Lista vacía" and no bar for an empty list, a "Completa" badge when every item is checked, and an `EmptyState` with "Crear mi primera lista" when there are no lists, PD-160, PD-158), `CreateListForm` (with a Cancelar button), `ListItemRow` (a compact row: a 44 px checkbox target, the image, the name (a link for a known product), brand and supermarket in a secondary line, "No disponible" for an unavailable product, and the quantity and unit price on the right; a product item shows its `ProductImage` at 48 px, faded once checked, and for a known product wrapped in a link to its page with `tabIndex={-1}` and `aria-hidden`, so it is neither a second tab stop nor announced twice; a free-text item gets an empty spacer of the same width, PD-97) with `ListItemMenu`, its "⋯" `PopupPanel` (a sheet below `md`, a dropdown from `md` up, PD-159): "Cambiar de sección" (not on a checked item) opens the sections as `menuitemradio` choices with the current one checked, for a product first "Automática (<catalog section>)", and "Volver"; it emits `onSectionChange(section | null)`, `null` for "Automática" and for "Otros" on a free-text item, PD-92; "Ver producto" only for a known product; "Quitar de la lista"), `SectionHeader` (an `h2` with the section name and the item count, PD-93), `PurchasedGroup` (the collapsed "Comprado (n)" toggle, PD-167), `ListHeader`, `ListProgress` ("x de y comprados" with a `progressbar`, shared by the home cards and the list header), `AddItemForm` (the text field is an accessible combobox: `aria-expanded`, `aria-controls`, `aria-activedescendant`; ArrowDown / ArrowUp highlight, Enter adds the highlighted product or the free text, Escape closes), `ProductSuggestions` (the `listbox` panel: text option, products with their `ProductImage` at 48 px (not a link and hidden from assistive technology, so tapping it picks the product, PD-97), the catalog `SupermarketBadge` and `PriceTag`, "Ver todos los resultados", loading, empty and error-with-retry states), `BackToListLink`, `SupermarketFilter` (a `group` of 44 px toggle chips that scrolls horizontally below `md`: "Todos" and one per supermarket with a dot in its color, its name and total, the chosen one with `aria-pressed`; it emits `onSelect(supermarketId | null)`), `SupermarketTotals` (in the panel: the pending total and a row with a colored share bar per supermarket; below `md` a fixed bar with the pending total that expands to the same rows; both keep the note about unavailable items left out, PD-120), `ShareLinkButton`, `MembersPanel`, `ListActions`, `ListNotFound`, `JoinStatus`, `AddToListPicker`. Shared atom `Checkbox`.
- Receipts feature (`features/receipts`, E10):
  - `domain/`: `Receipt`, `ReceiptSummary`, `ReceiptLine`, `ReceiptStatus`, `LineQuantity`, `ListReceipts`, `MonthlySpending`, and pure functions `formatLineQuantity` (`2 ud`, `0,532 kg`), `formatMonth` (`noviembre 2026`), `formatReceiptDate`, `hasDifference`, `isReadingAny`, `photoProblem` (JPEG, PNG or WebP up to 10 MB, PD-68), and the parsers of typed amounts and quantities (`centsFromEuros`, `quantityFromInput`).
  - `application/`: port `ReceiptsApi` over the receipt routes, injected with `ReceiptsApiContext` (`App`'s `receipts` prop). `useListReceipts(listId)` and `useListSpending(listId, polling)` poll every 5 s only while a receipt of the list is being read (PD-7, PD-65); `useReceipt` polls while its receipt is being read. `useUploadReceipt` (errors `invalid` for a `422`, `failed` otherwise) and `useReceiptEditing` (every review mutation; it reloads the receipt, the list's receipts and the spending).
  - `infrastructure/`: `createReceiptsApi(httpClient)`; the upload uses `httpClient.postForm` (multipart, no JSON `Content-Type`, with the CSRF header).
  - `ui/containers/`: `ListReceiptsContainer`, the receipts section of `/lists/:listId` (the shopping-list page gets it through its `renderListExtras` slot, filled in `app/routes.tsx`): `UploadReceiptForm`, `PendingReceiptsList` ("Leyendo…", "Borrador"), `ConfirmedReceiptsList` and `MonthlySpending` with the supermarket colors (PD-20). `ReceiptPageContainer` is `/lists/:listId/receipts/:receiptId`: the photo, date and total (`ReceiptFieldsForm`), the lines (`ReceiptLineRow`, `LineForm`) with "Aceptar", "Cambiar" (`ProductPicker`, the catalog search limited to the receipt's supermarket, PD-33) and "Sin enlazar", the difference warning, "Confirmar" ("Confirmar de nuevo" once confirmed, PD-130) and "Borrar" with the inline confirmation of PD-42. A non-member gets the not-found page.
- Recipes feature (`features/recipes`, E18):
  - `domain/`: `Recipe` (role `owner`, `recipient` or `list`; `shareToken`, `recipients` and `linkedLists` only for the owner), `Ingredient` (text or product; a product the catalog no longer knows has `null` fields and `available: false`), `RecipeSummary`, `RecipeBook` (`mine`, `shared`), `AddToListResult`, and pure functions `isValidRecipeName`, `isValidIngredientText`, `canDecrease` / `canIncrease` (the 1–99 stepper, PD-175), `hasRoomForIngredients` (below 50, PD-132), `recipeJoinPath(token)` and `orderForList(recipes, listId)` (the linked ones first, PD-178).
  - `application/`: port `Recipes` over every `/api/recipes` route, injected with `RecipesContext` (`App`'s `recipes` prop). `useRecipeBook`, `useCreateRecipe` and `useJoinRecipe(token)` (a query, idempotent like joining a list); `useRecipe(id)` polls with the ETag at the interval of an open list (PD-174); `useRecipeEditing` (rename, add, change the quantity of and remove ingredients), `useRecipeManagement` (link, recipients, delete, leave, duplicate), `useRecipeLinks` (link to and unlink from lists) and `useAddRecipeToList` (which reloads the shopping lists).
  - `infrastructure/`: `createRecipesApi(httpClient)`, validating every body into domain types.
  - `ui/containers/`: `RecipeBookContainer` (`/recipes`: "Nueva receta" reveals the create form and the new recipe opens, PD-181; "Mis recetas" and "Compartidas conmigo" with the owner and the lists a recipe arrives through, or an empty state), `RecipePageContainer` (`/recipes/:recipeId`: `RecipeHeader` with the inline rename, PD-176; the ingredient field, which reuses the list's `AddItemForm` and `useAddItemForm` without "Ver todos los resultados", PD-177, and gives way to a notice at 50 ingredients; `IngredientRow`s with the − / + stepper; a side panel with `AddToListPanel`, PD-180, and for the owner the link, `RecipientsPanel` and `RecipeListsPanel`; `RecipeActions`: "Duplicar" opens the copy, PD-179, "Dejar de seguir" for a recipient by link and "Borrar receta" with an inline confirmation for the owner) and `RecipeJoinPageContainer` (`/recipes/join/:token`). `useChosenList()` reads `?list=` and ignores a list the user is not in (PD-82); the recipe book keeps it in its links, and the recipe page chooses it for adding (PD-138, PD-178).
  - The list page has a "Recetas" link in its side panel, after the receipts, to `/recipes?list=<listId>` (PD-173).
- `domain/` has no React imports.
- API DTOs are mapped to domain types in `infrastructure/`. Components never see raw API shapes.
- All user-visible strings go through `t()`. No hard-coded Spanish in components.

## Key flows

### 1. Catalog ingestion

```text
scheduler → app:catalog:ingest [--supermarket=mercadona]
  → IngestCatalogHandler
      for each supermarket in ENABLED_SUPERMARKETS (or only the requested one, which must be enabled):
        save IngestionRun (running)
        source = SupermarketCatalogSource(supermarket)
        for each SourceProduct from source.fetchCatalog(INSTANCE_POSTAL_CODE):
          skip it if its external id was already seen in this run
          validate it; a malformed product is skipped and counted (PD-23)
          parse packaging → unit price (unknown packaging → no unit price)
          upsert Product (by supermarketId + externalId)
          queue a PriceSnapshot (appended in batches of 500)
        zero valid products → the run fails
        mark products not seen in this run as unavailable (only on success, PD-25)
        save IngestionRun (succeeded or failed, with counts and error)
      a failure in one supermarket does not abort the others
      rebuild the search index (PD-100), also when a run failed; a failed rebuild is logged and the command exits 1
```

`IngestionRun` (Catalog Application, port `IngestionRunRepository`) records each run: supermarket, `startedAt`, `finishedAt`, status (`running`, `succeeded`, `failed`), `productsSeen`, `productsSkipped`, `productsMarkedUnavailable` and `error`. A run left as `running` was interrupted. `IngestionSettings` (Application port) gives the instance postal code and the enabled supermarkets. The handler returns an `IngestCatalogResult` with one summary per run and `searchIndexError` when the search index could not be rebuilt after the runs (port `ProductSearchIndex`; the catalog stays ingested, `IngestionLogger::searchIndexFailed` logs it). `IngestCatalogCommand::$rebuildSearchIndex` (default `true`) lets the dev backfill rebuild once at the end instead of after every day.

Adapter tests run against **recorded fixtures**. Tests never call a real supermarket.

### 2. Search and compare

`GET /api/products?q=leche entera` → search on the Typesense index (PD-100) over available products (PD-22) of enabled supermarkets, with the Spanish ↔ Catalan equivalents (PD-101), and a typo fallback when nothing matches (PD-103) → grouped by unit and ranked by `unitPrice` ascending (PD-33, products without a unit price go last) → paginated, 20 per page.

`SearchProductsHandler` (Catalog Application) takes a `SearchProductsQuery` (`text` of at least 2 characters after trimming, optional `supermarket` slug, `page` ≥ 1, `perPage` ≥ 1; `InvalidSearchProductsQuery` otherwise). It searches the supermarkets of `ENABLED_SUPERMARKETS` (port `EnabledSupermarkets`, PD-24), or only the one of the filter, which must be enabled (`SupermarketNotEnabled` otherwise). The port `ProductSearchReadModel` (adapter `TypesenseProductSearchReadModel`) returns a `ProductSearchPage`: the `ProductSearchResult` DTOs of the page, the `total` of the whole query, `cheapestUnitPriceCentsByUnit` (lowest unit price per unit over the whole query, for the highlight of PD-33) and `approximate` (the results come from the typo fallback, PD-104).

- **Index (PD-100):** `TypesenseProductSearchIndex` (port `ProductSearchIndex`) reads every product of the enabled supermarkets from MySQL, unavailable ones included, into a new collection (`products_<id>`, batches of 1000) with its own synonym set loaded from `backend/config/search/synonyms.yaml`, then points the `products` alias to it and drops the previous collection and its synonym set, so search never sees a half-built index. A failure drops the new collection and keeps the current one. Each document holds the result fields plus `words` (every prefix of every word of the name and brand), `available`, `supermarket_id`, `unit_price_unit`, `unit_price_sort` (unit price or 0) and `order_key` (shelf price × 10⁷ + the product's rank in the MySQL `ORDER BY name, id`, since Typesense sorts on three fields at most).
- **Words:** `SearchWords` lowercases, removes accents (`plátano` → `platano`), keeps the Catalan geminated l as one word (`col·liflor` → `colliflor`) and splits on anything that is not a letter or a digit, so search operators typed by the user are ignored. The same rule applies to product names, the dictionary and the query.
- **Dictionary (PD-101):** `SynonymFile` reads the YAML list of groups (two or more single words each, no word in two groups, case and accents ignored; an invalid file stops the reindex with a clear message and keeps the current index). Each group becomes a multi-way synonym. Typesense applies it to whole typed words only, and the equivalent is then matched against the indexed prefixes too, so "pa" finds pan\* and "lec" gets no equivalent.
- **Matching (PD-33):** every typed word must equal one of the `words` of the product (`prefix: false`, `num_typos: 0`, `drop_tokens_threshold: 0`), which is "the start of a word" for every word of the query, short words and stopwords included.
- **Typo fallback (PD-103, PD-124, PD-125):** only when the exact query has no result, within the same supermarket filter, it runs again with `num_typos: 2`, `min_len_1typo: 4`, `min_len_2typo: 7` (no typo under 4 letters, 1 from 4 to 6, 2 from 7) and its page is `approximate`. Exact and approximate results are never mixed.
- **Order (PD-33):** one multi-search counts the results per unit (facet on `unit_price_unit`) and finds the cheapest unit price of each unit; the page is then sorted by `_eval` weights that rank the unit groups (more results first, ties `kg`, `l`, `unit`, no unit price last), then `unit_price_sort`, then `order_key`, so pages are stable.
- **Failure (PD-105):** a transport error or an error status of Typesense (`TypesenseClient`, 5 s timeout) is a `SearchUnavailable`, which the API answers with `503`. There is no MySQL fallback.

`SearchProductsController` (Catalog Infrastructure `Api`) maps `q`, `supermarket` and `page` to the query with a fixed page size of 20; a `page` that is not an integer is an `InvalidQueryParameter` (422). Search results and the product detail share one JSON shape (`ProductJson`):

```json
{
  "items": [
    {
      "id": "0190f3c2-…", "name": "Leche entera", "brand": "Hacendado",
      "supermarket": { "id": "mercadona", "name": "Mercadona" },
      "packaging": { "quantity": 1.5, "unit": "l" },
      "priceCents": 125,
      "unitPrice": { "cents": 83, "unit": "l" },
      "imageUrl": "https://…"
    }
  ],
  "page": 1, "perPage": 20, "total": 37,
  "cheapestUnitPriceCents": { "l": 70, "kg": 900 },
  "approximate": false
}
```

`brand`, `packaging`, `unitPrice` and `imageUrl` may be `null`. Units are `kg`, `l` or `unit`. `packaging.quantity` is a decimal number (stored in thousandths). `cheapestUnitPriceCents` holds the lowest unit price of each unit over the whole query, so the SPA highlights the cheapest of each group (PD-33); it is `{}` when nothing matches. `approximate` is `true` when the results come from the typo fallback (PD-103); `/search` then shows "No hay resultados para «…». Mostrando resultados parecidos." above them, and the list suggestions show them without a notice (PD-104).

`GET /api/products/{id}` → `GetProductHandler` (`GetProductQuery`, port `ProductViewReadModel`, adapter `DbalProductViewReadModel`) returns the same shape plus `"available": bool`. It returns a product **even when it is unavailable**, because lists still show it (PD-22). An unknown or malformed id is a `ProductNotFound` (404).

`GET /api/supermarkets` → `ListSupermarketsHandler` returns the supermarkets of `ENABLED_SUPERMARKETS` (port `EnabledSupermarkets`, PD-24) in that order, with their names from the `supermarket` table (port `SupermarketNames`, adapter `DbalSupermarketNames`): `[{"id":"mercadona","name":"Mercadona"}, …]`. An enabled slug without a `supermarket` row is left out.

`GET /api/products/{id}/price-history` → `GetPriceHistoryHandler` (`GetPriceHistoryQuery`; port `PriceHistoryReadModel`, adapter `DbalPriceHistoryReadModel`) returns the snapshots of the product oldest first (E5, PD-47). The query turns `from` and `to` into a `PriceHistoryRange`: the start of `from` and the start of the day after `to`, in Europe/Madrid, as UTC instants (`captured_at >= from AND captured_at < before`, an index range scan on `(product_id, captured_at)`); a malformed day or `from` after `to` is an `InvalidPriceHistoryRange` (422). An unknown or malformed product id is a `ProductNotFound` (404), checked through `ProductViewReadModel`, so an unavailable product keeps its history (PD-22).

```json
{
  "productId": "0190f3c2-…",
  "points": [
    { "capturedAt": "2026-11-08T04:00:00+00:00", "priceCents": 125, "unitPrice": { "cents": 83, "unit": "l" } },
    { "capturedAt": "2026-11-09T04:00:00+00:00", "priceCents": 129, "unitPrice": null }
  ]
}
```

`capturedAt` is UTC (ISO 8601). `unitPrice` is `null` when the packaging was unknown at that run.

These endpoints are **public** until E3.21 puts them behind login.

### 3. User onboarding

```mermaid
sequenceDiagram
    actor Admin
    actor User
    participant SPA
    participant API

    Admin->>SPA: Create user "maria"
    SPA->>API: POST /api/admin/users
    API-->>SPA: activation link (shown once)
    Admin-->>User: Sends the link (any channel)
    User->>SPA: Opens /activate/{token}
    SPA->>API: POST /api/auth/activation/password {token, password}
    API-->>SPA: TOTP secret + QR code
    User->>SPA: Scans QR, enters 6-digit code
    SPA->>API: POST /api/auth/activation/totp {token, code}
    API-->>SPA: User ACTIVE, session started
```

### 4. Login

1. `POST /api/auth/login` `{username, password}` → `LogInHandler`. On success the API answers `202 {"twoFactorRequired": true}`, gives the session a new id and remembers the user as **2FA-pending** for five minutes. Unknown user, wrong password, pending or disabled user: the same `401` (`InvalidCredentials`, detail `Invalid credentials.`).
2. `POST /api/auth/2fa` `{code}` → `VerifyLoginCodeHandler`. On success the session is fully authenticated (`Security::login()`) and the API answers `200 {id, username, role}`. A wrong code or no pending login: the same `401`.
3. Every other `/api` route requires a fully authenticated session. Otherwise it returns `401` problem+json, and the SPA redirects to `/login`.

Security wiring (E3.17 to E3.19, technical decision confirmed by the product owner on 2026-11-09: no `scheb/2fa-bundle`):

- The `main` firewall (`^/api/`) has no request authenticator: the controllers call the Identity use cases and then `Security::login()`, backed by `ProgrammaticLoginAuthenticator`. `SessionUserProvider` reloads the `SecurityUser` (id, username, role, session version) through `FindSessionUserHandler` on every request; a user who is no longer active, or whose `sessionVersion` or role changed, loses the session (so a token never keeps the roles of a demoted admin). `ProblemJsonAuthenticationEntryPoint` answers `401`.
- Session cookie: `HttpOnly`, `SameSite=Lax`, `Secure` on HTTPS (`auto`), 7 days. `SessionInactivityListener` ends a session after 7 days without requests and re-sends the cookie at most once an hour with the **same** session id and 7 more days (PD-37, PD-40). Symfony only sends the cookie when the id changes, so the listener adds it to the response itself.
- TOTP replay: a code is accepted once. `TotpService::matchingTimeStep` returns the 30-second step of a valid code and `User::claimTotpStep` rejects a step that is not after the last one used (`user.totp_last_used_step`). This covers login, activation, profile checks and re-enrollment.
- CSRF (E3.18): `RequireCustomHeaderListener` rejects every `POST`/`PUT`/`PATCH`/`DELETE` under `/api/` without `X-Requested-With: XMLHttpRequest` (`403`). Another site cannot add that header without a CORS preflight, which the API never allows.
- Rate limits (E3.19, `config/packages/rate_limiter.yaml`, sliding windows of 15 minutes): login 5 per username and 20 per IP; 2FA code 5 per user and 20 per IP; profile changes (`/api/me/*`) 5 per user and 20 per IP; activation code 20 per IP; setup code 10 per IP. Every attempt counts and a successful login clears the per-user counter. Over the limit: `429` with `Retry-After`.

### 5. Shared list via secret link

1. `POST /api/lists` creates a list owned by the current user.
2. The owner copies the link `/join/{shareToken}` and sends it.
3. A logged-in user opening it calls `POST /api/lists/join/{shareToken}`, becomes a member and is redirected to `/lists/{id}`. A user who is not logged in goes through login first and comes back to the link.
4. Lists are then accessed by **id**, and only owner and members are authorized. The token is used only to join.
5. While the list is open, the SPA polls `GET /api/lists/{id}` every ~5 s with `If-None-Match`. The server answers `304` when `version` has not changed.

### 6. Receipts (E10)

1. A member uploads a photo (`POST /api/lists/{id}/receipts`, multipart) for one of the enabled supermarkets. The API checks the file's first bytes and its size, stores it under `RECEIPT_STORAGE_DIR`, saves the receipt as `reading` and queues a `ReadReceiptCommand` on the `receipts` Messenger transport, then answers `202 {id}` at once (PD-65).
2. The `worker` reads it: the AI first when `RECEIPT_AI_BASE_URL` is set, and the local OCR of the receipt's chain as fallback on any technical failure (PD-112). When the AI answer has no total or does not add up, the OCR runs too and its result is kept if that one adds up (PD-153). The receipt becomes a draft with what was read, or an empty draft read by `none`; `readBy` and the reason of any failure are logged without the receipt text (PD-114). Lines whose text the memory knows for that supermarket are linked; the others get the most similar product as a suggestion (PD-67).
3. The list page polls the receipts every 5 s while one is being read and shows "Leyendo…" turning into "Borrador" (PD-7).
4. In the review a member fixes the date, the total and the lines, accepts suggestions, picks other products with the search of that supermarket or leaves lines unlinked. Lines added by hand, or whose text changes, use the memory and the suggestion too (PD-128). A difference between lines and total is a warning only (PD-66).
5. Confirming stores "text → product" of the linked lines (the last confirmation wins); the receipt then counts in the spending of its month (PD-70). Confirming changes neither the list items nor the catalog (PD-71).
6. Deleting a receipt deletes its photo (PD-129). Deleting a list publishes `ShoppingListDeleted`, and the worker removes its receipts and photos (PD-63).

### 7. Recipes (E18)

1. `POST /api/recipes` creates a recipe owned by the current user; ingredients are added with `POST /api/recipes/{id}/ingredients`.
2. The owner shares it with its link `/recipes/join/{shareToken}`: a logged-in user opening it calls `POST /api/recipes/join/{shareToken}` and gets it in "shared with me" (PD-136). Or the owner links it to one of their lists with `PUT /api/recipes/{id}/lists/{listId}`, and every user of that list gets it while they are in the list (PD-139).
3. The owner, the recipients and the list users edit the same recipe; the recipe page polls `GET /api/recipes/{id}` with its ETag like an open list (PD-174).
4. "Añadir a la lista" calls `POST /api/recipes/{id}/add-to-list` with the chosen list: ShoppingList adds the ingredients the list does not have unchecked and skips the unavailable products, in one change, and answers how many it added and skipped (PD-135).
5. Deleting a list publishes `ShoppingListDeleted`, and a member leaving or being removed publishes `ShoppingListMemberLeft`; the worker unlinks the recipes of that list, or the recipes that member owns from it (PD-139, PD-170). The recipes are never deleted.

## HTTP API (draft)

JSON over REST under `/api`. Errors use RFC 9457 `application/problem+json` (PD-18):

```json
{ "type": "about:blank", "title": "Not Found", "status": 404, "detail": "Shopping list \"42\" was not found." }
```

| Thrown | Status | `detail` |
| --- | --- | --- |
| `Shared\Domain\Exception\Unauthorized` subclass | `401` | Exception message |
| `Shared\Domain\Exception\NotFound` subclass | `404` | Exception message |
| `Shared\Domain\Exception\InvalidArgument` subclass | `422` | Exception message |
| `Shared\Domain\Exception\Conflict` subclass | `409` | Exception message |
| `Shared\Domain\Exception\Unavailable` subclass (for example `SearchUnavailable`) | `503` | — (the message may name internal hosts; it is only logged) |
| Symfony `HttpException` (unknown route, wrong method...) | Its own status | — |
| Anything else | `500` | — (never exposed; the error is logged) |

Domain error messages are English and must be safe to show (no secrets, no internals). The SPA shows Spanish copy chosen from `status`, never the raw `detail`. The rendering lives in `Shared\Infrastructure\Http\ProblemJsonExceptionListener`.

All routes require a fully authenticated session (login + 2FA) except those marked **public**. Every `POST`/`PUT`/`PATCH`/`DELETE` needs the header `X-Requested-With: XMLHttpRequest` (CSRF, E3.18), or the API answers `403`. A wrong JSON body is a `422`.

| Method | Path | Purpose |
| --- | --- | --- |
| GET | `/api/health` | **public** — `200 {"status":"ok"}` when the database answers, `503 {"status":"unavailable"}` otherwise (PD-17) |
| POST | `/api/auth/login` | **public** — `{username, password}` → `202`, 2FA-pending session; `401` on any failure; rate-limited |
| POST | `/api/auth/2fa` | **public**, needs a 2FA-pending session — `{code}` → `200 {id, username, role}`, authenticated; `401` otherwise; rate-limited |
| POST | `/api/auth/logout` | End session → `204` |
| GET | `/api/auth/me` | Current user (id, username, role) |
| GET | `/api/setup` | **public** — `200 {required: true}` while there are no users; `404` once any user exists |
| POST | `/api/setup` | **public**, only while there are no users — `{code, username}` → `201 {id, username, activationToken, activationExpiresAt}` (first `ADMIN`, pending activation; the code is used up). Wrong code → `422`; users exist → `404`; 10 attempts per IP per 15 min |
| POST | `/api/auth/activation` | **public** — `{token}` → `{username, expiresAt}` of a valid link; unknown, expired or used → `404`. The token goes in the body, never in a URL, so it stays out of logs |
| POST | `/api/auth/activation/password` | **public** — `{token, password}` (PD-37, else `422`) → `{secret, provisioningUri}` (`Cache-Control: no-store`) |
| POST | `/api/auth/activation/totp` | **public** — `{token, code}` → activates the user, logs them in and answers `200 {id, username, role}`; wrong code → `422`; rate-limited |
| GET | `/api/admin/users` | ADMIN — `[{id, username, role, status, createdAt, activationExpiresAt}]`, ordered by username |
| POST | `/api/admin/users` | ADMIN — `{username, role}` → `201 {id, username, activationToken, activationExpiresAt}` (shown once, `no-store`; the SPA builds `/activate/{token}`). Taken username → `409`; invalid → `422` |
| POST | `/api/admin/users/{id}/activation-link` | ADMIN — new link for a pending user (PD-34) → `{id, username, activationToken, activationExpiresAt}`; not pending → `409` |
| POST | `/api/admin/users/{id}/reset` | ADMIN — reset (PD-35) → same shape as above; own account or disabled user → `409` |
| POST | `/api/admin/users/{id}/disable` | ADMIN — `204`; own account, last active admin or not active → `409` (PD-36) |
| POST | `/api/admin/users/{id}/enable` | ADMIN — `204`; not disabled → `409` |
| PUT | `/api/admin/users/{id}/role` | ADMIN — `{role}` → `204`; demoting the last active admin → `409` |
| POST | `/api/me/password` | `{currentPassword, code, newPassword}` → `204`; other sessions end, this one stays (PD-38). Wrong password or code → `422`; rate-limited |
| POST | `/api/me/totp` | `{currentPassword, code}` → `{secret, provisioningUri}` of the new device (`no-store`); rate-limited |
| POST | `/api/me/totp/confirm` | `{code}` from the new device → `204`; other sessions end, this one stays |
| GET | `/api/supermarkets` | enabled supermarkets, in `ENABLED_SUPERMARKETS` order: `[{id, name}]` |
| GET | `/api/products?q=&supermarket=&page=` | search available products in Spanish or Catalan (PD-101), grouped by unit and ranked by unit price (PD-33), 20 per page, with `approximate` when they come from the typo fallback (PD-103, PD-104). `q` (≥ 2 characters after trimming) is required; `page` ≥ 1 defaults to 1; `supermarket` must be enabled. Invalid input → `422`; Typesense down → `503` (PD-105) |
| GET | `/api/products/{id}` | product detail with `available`, also for unavailable products (PD-22). Unknown or malformed id → `404` |
| GET | `/api/products/{id}/price-history?from=&to=` | price snapshots of the product, oldest first, also for unavailable products: `{productId, points: [{capturedAt, priceCents, unitPrice}]}`. `from`/`to` are optional `YYYY-MM-DD` days in Europe/Madrid, both inclusive (PD-47). Malformed date or `from` after `to` → `422`; unknown or malformed id → `404` |
| GET | `/api/lists` | Lists the current user owns or is a member of: `[{id, name, role, ownerUsername, itemCount, checkedCount, updatedAt}]` (`role` is `owner` or `member`; `checkedCount` is how many of the `itemCount` items are checked, PD-160), most recently updated first |
| POST | `/api/lists` | `{name}` (PD-45) → `201 {id}`; the current user is the owner. Invalid name → `422` |
| POST | `/api/lists/join/{shareToken}` | Join a list through its secret link → `200 {id}` (idempotent; the owner joining is a no-op). Unknown, malformed or revoked token → `404` |
| GET | `/api/lists/{id}` | The list (shape below), with `ETag: "<version>"`; `If-None-Match` with the current ETag → `304` |
| PATCH | `/api/lists/{id}` | Owner — `{name}` → `204` |
| DELETE | `/api/lists/{id}` | Owner — delete the list for everyone (PD-44) → `204` |
| POST | `/api/lists/{id}/share-token` | Owner — regenerate the secret link → `200 {shareToken}`; the old token stops working, members stay |
| DELETE | `/api/lists/{id}/members/{userId}` | Owner — remove a member → `204`; a user who is not a member → `404` |
| POST | `/api/lists/{id}/leave` | Member — leave the list (PD-44) → `204`; the owner → `409` |
| POST | `/api/lists/{id}/items` | `{type: "text", text, quantity?}` or `{type: "product", productId, quantity?}` (PD-45) → `201 {id}`. A product already in the list and unchecked gets the quantity added instead (`201` with that item's id). Unknown or unavailable product, invalid text or quantity → `422` |
| PATCH | `/api/lists/{id}/items/{itemId}` | Any of `{quantity, checked, position, section}` → `204`. `position` is the 0-based index to move the item to. `section` is a section id that sets the item's section by hand, or `null` that removes the choice (PD-92, PD-96); a checked item accepts it too (PD-118). Unknown section id → `422`. Unknown item → `404` |
| DELETE | `/api/lists/{id}/items/{itemId}` | Remove item → `204`; unknown item → `404` |
| DELETE | `/api/lists/{id}/items?checked=true` | Clear checked items → `204` |
| POST | `/api/lists/{id}/receipts` | Multipart `supermarketId` + `photo` (JPEG, PNG or WebP up to 10 MB, PD-68) → `202 {id}`, the receipt being read (PD-65). Not enabled supermarket, other file type, bigger file or missing field → `422` |
| GET | `/api/lists/{id}/receipts` | `{pending: [receipt], confirmed: [receipt]}`; `pending` (reading and draft) newest upload first, `confirmed` newest date first. A receipt: `{id, status, supermarketId, supermarketName, date, totalCents, uploader: {id, username}, uploadedAt}` |
| GET | `/api/lists/{id}/spending` | Confirmed receipts only: `{months: [{month: "YYYY-MM", totalCents, supermarkets: [{supermarketId, supermarketName, totalCents}]}]}`, newest month first, supermarkets by name (PD-70) |
| GET | `/api/lists/{id}/receipts/{receiptId}` | The receipt above plus `differenceCents` (products − discounts − total, `null` without a total) and `lines: [{id, kind: "product"|"discount", text, unit: "units"|"kg"|null, quantity, amountCents, linkedProduct, suggestedProduct}]`; a product is `{id, name, brand, available}` with `name: null` when the catalog no longer knows it. `readBy` is not returned (PD-114) |
| GET | `/api/lists/{id}/receipts/{receiptId}/photo` | The stored image with its detected type, `Cache-Control: private`, `X-Content-Type-Options: nosniff` |
| PATCH | `/api/lists/{id}/receipts/{receiptId}` | `{date?, totalCents?}` → `204`. A date in the future or a total of 0 → `422`; while reading → `409` |
| POST | `/api/lists/{id}/receipts/{receiptId}/lines` | `{kind, text, unit?, quantity?, amountCents}` → `201 {id}`. A product line needs `unit` and `quantity`; a discount line has neither |
| PATCH | `/api/lists/{id}/receipts/{receiptId}/lines/{lineId}` | Any of `{text, unit + quantity, amountCents}` → `204`; a new text links or suggests again (PD-128) |
| DELETE | `/api/lists/{id}/receipts/{receiptId}/lines/{lineId}` | Remove the line → `204` |
| PUT | `/api/lists/{id}/receipts/{receiptId}/lines/{lineId}/product` | `{productId}` of the receipt's supermarket → `204`; another supermarket's or an unknown product, or a discount line → `422` |
| DELETE | `/api/lists/{id}/receipts/{receiptId}/lines/{lineId}/product` | Leave the line unlinked (also drops the suggestion) → `204` |
| POST | `/api/lists/{id}/receipts/{receiptId}/confirm` | Confirm (again, PD-130) and remember the linked lines → `204`; without date or total → `422` |
| DELETE | `/api/lists/{id}/receipts/{receiptId}` | Delete the receipt and its photo, in any status (PD-129) → `204` |
| GET | `/api/recipes` | The recipe book: `{mine: [summary], shared: [summary]}`, each ordered by name ignoring case and accents (PD-132). A summary: `{id, name, ingredientCount, ownerUsername, lists: [{id, name}]}`; `lists` are the viewer's lists the recipe is linked to (for `shared`, the ones it arrives through, PD-139) |
| POST | `/api/recipes` | `{name}` (1–80 characters, PD-132) → `201 {id}`; the current user is the owner. Invalid name → `422` |
| POST | `/api/recipes/join/{shareToken}` | Follow a recipe through its link → `200 {id}` (idempotent; the owner is a no-op). Unknown, malformed or regenerated token → `404` (PD-136) |
| GET | `/api/recipes/{id}` | The recipe (shape below), with `ETag: "<version>"`; `If-None-Match` with the current ETag → `304` (PD-174) |
| PATCH | `/api/recipes/{id}` | Owner, recipient or list user — `{name}` → `204` |
| DELETE | `/api/recipes/{id}` | Owner — delete it for everyone (PD-137) → `204` |
| POST | `/api/recipes/{id}/share-token` | Owner — regenerate the link → `200 {shareToken}`; recipients stay |
| DELETE | `/api/recipes/{id}/recipients/{userId}` | Owner — remove a recipient → `204`; someone who is not a recipient → `404` |
| POST | `/api/recipes/{id}/leave` | Recipient — stop following → `204`; the owner, or a user who reaches it only through a list → `409` |
| POST | `/api/recipes/{id}/duplicate` | Owner, recipient or list user — copy it into an unshared recipe of their own with the same name and ingredients (PD-171) → `201 {id}` |
| PUT | `/api/recipes/{id}/lists/{listId}` | Owner — link it to a list they own or have joined (PD-139) → `204` (idempotent); any other list → `404` |
| DELETE | `/api/recipes/{id}/lists/{listId}` | Owner — unlink it → `204` (idempotent) |
| POST | `/api/recipes/{id}/ingredients` | `{type: "text", text, quantity?}` or `{type: "product", productId, quantity?}` (PD-133) → `201 {id}`. A product already in the recipe gets the quantity added (`201` with that ingredient's id); above 99, the 51st ingredient, an unknown or unavailable product → `422` |
| PATCH | `/api/recipes/{id}/ingredients/{ingredientId}` | `{quantity}` (1–99) → `204`; unknown ingredient → `404` |
| DELETE | `/api/recipes/{id}/ingredients/{ingredientId}` | Remove the ingredient → `204`; unknown ingredient → `404` |
| POST | `/api/recipes/{id}/add-to-list` | `{listId}` of a list the user owns or has joined → `200 {added, alreadyInList, unavailable}` (PD-135); any other list → `404` |

Receipt routes answer `409` to any edit or confirmation of a receipt still being read, and `404` for an unknown receipt or line or one of another list. List routes (`/api/lists/{id}…`) answer `404` to anyone who is neither owner nor member, and owner-only routes also answer `404` to members (same rule as admin areas, PD-15). Every change increments the list `version`.

`GET /api/lists/{id}` returns:

```json
{
  "id": "0193…", "name": "Compra semanal", "role": "owner", "version": 7,
  "shareToken": "kq3…",
  "owner": { "id": "0192…", "username": "maria" },
  "members": [{ "id": "0192…", "username": "joan" }],
  "items": [
    { "id": "0193…", "position": 0, "quantity": 2, "checked": false, "type": "text", "text": "pan", "product": null,
      "section": "bakery", "sectionOverride": "bakery" },
    { "id": "0193…", "position": 1, "quantity": 1, "checked": true, "type": "product", "text": null,
      "product": { "id": "0191…", "name": "Leche entera", "brand": "Hacendado", "supermarketId": "mercadona", "priceCents": 125, "imageUrl": null, "available": true, "section": "dairy-and-eggs" },
      "section": "dairy-and-eggs", "sectionOverride": null }
  ],
  "totals": [{ "supermarketId": "mercadona", "supermarketName": "Mercadona", "totalCents": 125, "itemCount": 1 }]
}
```

`shareToken` is `null` for members. Items come in `position` order (the SPA groups the unchecked ones by section and shows the checked ones at the end, PD-93). Each item's `section` is the section it is shown in: `sectionOverride` (the one chosen by hand, PD-92) if set, else the catalog section of its product, else `other`; `product.section` is always the catalog section (`other` for a product the catalog no longer knows), which the selector names in "Automática (…)" (PD-96, PD-119). Section ids are those of PD-90. `totals` has one entry per supermarket with at least one available product item, ordered by supermarket name, and counts only the unchecked ones: a fully checked supermarket stays with `totalCents` 0 and `itemCount` 0 (PD-120, PD-121); unavailable products are flagged and left out (PD-22). A product the catalog no longer knows is shown as unavailable with `name: null`.

Recipe routes (`/api/recipes/{id}…`) answer `404` to anyone who is neither the owner, a recipient nor a user of a linked list, and owner-only routes answer `404` to everyone else too (PD-15, PD-139). `GET /api/recipes/{id}` returns:

```json
{
  "id": "0193…", "name": "Lentejas", "role": "owner", "version": 4,
  "owner": { "id": "0192…", "username": "maria" },
  "ingredients": [
    { "id": "0194…", "quantity": 2, "type": "text", "text": "sal", "product": null },
    { "id": "0194…", "quantity": 1, "type": "product", "text": null,
      "product": { "id": "0191…", "name": "Lentejas pardinas", "brand": "Hacendado", "supermarketId": "mercadona", "supermarketName": "Mercadona", "priceCents": 189, "imageUrl": null, "available": true } }
  ],
  "shareToken": "kq3…",
  "recipients": [{ "id": "0192…", "username": "joan" }],
  "linkedLists": [{ "id": "0193…", "name": "Compra semanal" }]
}
```

`role` is `owner`, `recipient` or `list`. `shareToken` is `null`, and `recipients` and `linkedLists` are empty, for anyone but the owner. A product the catalog no longer has keeps only its `id`, with `available: false` (PD-22).

A list the user cannot access returns `404` (never `403`), and so do unknown, invalid or revoked share and activation tokens. The API never reveals whether a resource exists.

## Persistence

Tables (draft, finalized in migrations):

| Table | Key columns |
| --- | --- |
| `supermarket` | `id` (slug PK), `name` — seeded with `mercadona`, `bonpreu`, `aldi` |
| `product` | `id` (BINARY(16)), `supermarket_id`, `external_id`, `name`, `brand`, `category` (`A > B`), `image_url`, `package_quantity` (thousandths), `package_unit`, `price_cents`, `unit_price_cents`, `unit_price_unit`, `available`, `last_seen_at` — UNIQUE(`supermarket_id`, `external_id`), INDEX(`supermarket_id`, `available`, `last_seen_at`), FULLTEXT(`name`, `brand`) |
| `price_snapshot` | `id` (auto-increment), `product_id`, `price_cents`, `unit_price_cents`, `unit_price_unit`, `captured_at` — INDEX(`product_id`, `captured_at`) |
| `ingestion_run` | `id`, `supermarket_id`, `started_at`, `finished_at`, `status`, `products_seen`, `products_skipped`, `products_marked_unavailable`, `error` |
| `setup_code` | `code_hash`, `created_at` — at most one row, deleted when the first admin is created |
| `user` | `id`, `username` UNIQUE, `role`, `status`, `password_hash`, `totp_secret_encrypted`, `totp_confirmed_at`, `pending_totp_secret_encrypted`, `activation_token_hash` UNIQUE, `activation_expires_at`, `session_version`, `totp_last_used_step`, `created_at`, `created_by` (FK to `user`) |
| `setup_code` | `id` (always 1), `code_hash`, `created_at` — the current first-admin setup code (PD-14) |
| `shopping_list` | `id` (BINARY(16)), `owner_id`, `share_token` (ascii_bin, case-sensitive) UNIQUE, `name` (80), `version`, `created_at`, `updated_at` — INDEX(`owner_id`) |
| `list_member` | `list_id`, `user_id`, `joined_at` — PK(`list_id`, `user_id`), INDEX(`user_id`), FK `list_id` ON DELETE CASCADE |
| `list_item` | `id`, `list_id`, `type` (`free_text`/`product`), `text` (120), `product_id`, `quantity`, `checked`, `section` (the section chosen by hand, PD-92; `NULL` follows the catalog, so existing rows needed no migration, PD-94), `position` (0-based) — INDEX(`list_id`, `position`), FK `list_id` ON DELETE CASCADE. `owner_id`, `user_id` and `product_id` belong to other contexts and have no foreign key |
| `receipt` | `id` (BINARY(16)), `list_id`, `supermarket_id`, `uploader_id`, `photo_type` (`jpeg`/`png`/`webp`), `uploaded_at`, `status` (`reading`/`draft`/`confirmed`), `read_by` (`ai`/`ocr`/`none`, `NULL` while reading), `receipt_date` (DATE), `total_cents`, `version` — INDEX(`list_id`). `list_id`, `uploader_id` and `supermarket_id` belong to other contexts and have no foreign key; a deleted list's receipts are removed through `ShoppingListDeleted` |
| `receipt_line` | `id`, `receipt_id`, `position`, `kind` (`product`/`discount`), `text` (120), `quantity_unit` (`units`/`kg`), `quantity` (units or thousandths of a kg), `amount_cents`, `linked_product_id`, `suggested_product_id` — INDEX(`receipt_id`, `position`), FK `receipt_id` ON DELETE CASCADE |
| `receipt_product_link` | PK(`supermarket_id`, `normalized_text` (utf8mb4_bin)), `product_id`, `remembered_at` — the shared "text → product" memory (PD-67) |
| `recipe` | `id` (BINARY(16)), `owner_id`, `share_token` (ascii_bin) UNIQUE, `name` (80), `version`, `created_at`, `updated_at` — INDEX(`owner_id`) |
| `recipe_recipient` | `recipe_id`, `user_id`, `joined_at` — PK(`recipe_id`, `user_id`), INDEX(`user_id`), FK `recipe_id` ON DELETE CASCADE |
| `recipe_ingredient` | `id`, `recipe_id`, `type` (`free_text`/`product`), `text` (120), `product_id`, `quantity`, `position` (0-based) — INDEX(`recipe_id`, `position`), FK `recipe_id` ON DELETE CASCADE |
| `recipe_list` | `recipe_id`, `list_id`, `position` (link order) — PK(`recipe_id`, `list_id`), INDEX(`list_id`), FK `recipe_id` ON DELETE CASCADE; no FK to `shopping_list`, which belongs to another context (PD-139) |
| `messenger_messages` | The Doctrine Messenger queue (`queue_name` `receipts` and `failed`), created by a migration (`auto_setup=0`) |

Charset and collation: `utf8mb4` / `utf8mb4_0900_ai_ci`.

## Testing strategy

| Level | Scope | Tooling | I/O |
| --- | --- | --- | --- |
| Unit | Domain and application (use cases with in-memory port fakes) | PHPUnit / Vitest | None |
| Integration | DBAL repositories, supermarket adapters (recorded fixtures), FE API clients (MSW) | PHPUnit + MySQL test DB / Vitest + MSW | Real DB, fake HTTP |
| Functional | HTTP API end to end through the Symfony kernel | PHPUnit `WebTestCase` | Real DB |
| Component | Presentational and container components | Vitest + Testing Library | MSW |
| E2E | Critical journeys (activation → login with 2FA → search → product page with price history → add to list → join through link) | Playwright (TOTP codes computed from the secret the API returns, `e2e/support/totp.ts`) | Full stack in Docker |
| Shell scripts | `deploy/` scripts against temporary git repositories (bare `origin.git` reached through `url.<path>.insteadOf`, a `dev` clone that pushes "merges", a `server` clone that deploys), with fake `docker`, `gh` and `curl` on the `PATH` (PD-51); the root `Makefile` (`deploy/tests/makefile.bats`) in a temporary copy with fake `docker` and `npm` | bats-core 1.11.1 (`docker/bats`) + ShellCheck 0.10.0, run by `deploy/test.sh` | Temporary folders |
| Architecture | Layer dependency rules | Deptrac (BE), ESLint import rules (FE) | — |

Playwright runs four projects in order:

1. `onboarding` (`e2e/onboarding.spec.ts`, E3.29): on a fresh instance it goes through `/setup` with a code from `docker compose exec php bin/console app:setup:ensure-code` (the command the php container runs at startup), activates `e2e-admin` through the UI and saves its credentials. On an instance an earlier run set up, it logs in as that admin instead. Then the admin creates a user, the user activates the account in another browser, logs out and logs in again with a TOTP code. Codes are single-use, so a login right after an activation waits for the next 30-second step (`nextUnusedCode`).
2. `session` (`e2e/session.setup.ts`): leaves a logged-in admin session (`storageState`) for the other tests. It reuses the saved session, or logs in with the saved credentials (and creates the admin through the API if no onboarding ran first).
3. `chromium`: every other journey, starting logged in, on a desktop viewport. Tests that need no session reset `storageState`.
4. `mobile` (E22.22, PD-161): a 360 × 800 phone viewport (Pixel 7 device settings) with the same session, running **only** the tests tagged `@mobile` (`test(name, { tag: '@mobile' }, …)`; `grep: /@mobile/`). Today these are the journeys of `redesign.spec.ts` (E22.23: navigation with the bottom bar, the user menu with theme and log out, create a list / add / check / pending total, the row menu, search and add to a list); `chromium` runs them too, with the top bar. The log-out journey uses a throw-away user (`e2e/support/users.ts`) so the shared session stays valid.

The session and the credentials live in the system temp folder (`jolo-market-e2e/<base URL>/`, outside the repository), so later runs against the same instance reuse them. TOTP codes are computed from the secret (`e2e/support/totp.ts`).

The TDD workflow is defined in [`AGENTS.md`](../AGENTS.md).

## Runtime and deployment

```mermaid
flowchart LR
    browser["Browser<br/>(React SPA)"]
    proxy["User's reverse proxy<br/>TLS termination<br/>(outside this stack)"]

    subgraph compose["Docker Compose"]
        nginx["<b>nginx</b><br/>Serves the SPA build (static files)<br/>Proxies /api → php"]
        php["<b>php</b><br/>php-fpm + Symfony API"]
        scheduler["<b>scheduler</b><br/>Same image as php<br/>messenger:consume scheduler_default"]
        worker["<b>worker</b><br/>Same image as php<br/>messenger:consume receipts"]
        receipts[("receipts<br/>named volume<br/>photos")]
        mysql[("<b>mysql</b><br/>MySQL 9.7")]
        volume[("mysql-data<br/>named volume")]
        typesense[("<b>typesense</b><br/>Typesense 30<br/>search index")]
    end

    stores["Supermarket online stores<br/>Mercadona · Bonpreu i Esclat · Aldi"]

    browser -->|HTTPS| proxy
    proxy -->|HTTP| nginx
    nginx -->|FastCGI /api| php
    php -->|SQL| mysql
    scheduler -->|SQL| mysql
    php -->|HTTP search| typesense
    scheduler -->|HTTP reindex| typesense
    scheduler -->|HTTPS catalog ingestion| stores
    worker -->|SQL queue, receipts| mysql
    php --- receipts
    worker --- receipts
    mysql --- volume
```

| Service | Role |
| --- | --- |
| `nginx` | Serves the frontend build and proxies `/api` to php-fpm. It is the only exposed port. |
| `php` | Symfony API (php-fpm). It never calls supermarkets during a request. |
| `scheduler` | Runs scheduled jobs (catalog ingestion). It uses the same image and code as `php`. |
| `worker` | Consumes the `receipts` Messenger transport (Doctrine, `messenger_messages`): reads uploaded receipts (PD-65) and removes the receipts of deleted lists (PD-63). Same image and code as `php`; it mounts the `receipts` volume and restarts every hour (`--time-limit=3600`). Failed messages are retried 3 times, then kept in the `failed` transport. It reads with the optional local AI of PD-112 and PD-113 (`RECEIPT_AI_*`, an OpenAI-compatible server such as Ollama or Open WebUI) and with Tesseract and ImageMagick, which the php image installs (E10.17). |
| `mysql` | Database, persisted in a named volume. Not exposed outside the Compose network. |
| `typesense` | Product search index (PD-100), rebuilt from MySQL after every ingestion run and on start when it is missing or empty. Data in the `typesense-data` named volume (fast restarts); derived data, so not backed up. Not exposed outside the Compose network; php and scheduler wait for its health check (`GET /health`). |

In development, a `frontend` service runs the Vite dev server (HMR), and nginx proxies to it instead of serving the static build.

Configuration lives in `.env` (`APP_SECRET`, `DATABASE_URL`, `INSTANCE_POSTAL_CODE`, `ENABLED_SUPERMARKETS`, `INGESTION_SCHEDULE`, `PRICE_HISTORY_RETENTION_MONTHS`, `PRICE_HISTORY_PRUNE_SCHEDULE`, `TOTP_ENCRYPTION_KEY`, `TYPESENSE_URL`, `TYPESENSE_API_KEY`, `RECEIPT_STORAGE_DIR`, `RECEIPT_AI_BASE_URL`, `RECEIPT_AI_MODEL`, `RECEIPT_AI_API_KEY`, `RECEIPT_AI_TIMEOUT_SECONDS`).

Receipt photos (E10) live in the `receipts` named volume, mounted at `/var/receipts` (`RECEIPT_STORAGE_DIR`, default `/var/receipts`; the tests use `/tmp/jolo-market-test-receipts`) in `php` and `worker`. The image creates the mount point owned by `www-data`, so a new volume is writable. nginx accepts request bodies up to 12 MB and PHP uploads up to 11 MB, so the 10 MB limit of PD-68 is the use case's own.

### Production stack

`compose.prod.yaml` (E6) has the same project name (`jolo-market`) and `mysql-data` volume as `compose.yaml`, so switching stacks keeps the database. Every service restarts `unless-stopped`.

- Images are built from the repository root (`.dockerignore` keeps out `.git`, `vendor/`, `node_modules/`, the root `.env`, `backend/.env.local` and the public keys of `backend/.env.dev` and `backend/.env.test`). `docker/php/Dockerfile` has a `dev` target (`compose.yaml`) and a `prod` target: Composer dependencies without dev packages and an authoritative classmap, code owned by root and read-only for php-fpm, `var/` writable, `APP_ENV=prod`, the Symfony cache warmed at build time and OPcache without timestamp checks (`docker/php/prod.ini`). `docker/nginx/Dockerfile` builds the SPA with Node (`npm run build`) and copies `dist/` into nginx.
- Configuration comes from the root `.env` only: the code is baked into the image, so `backend/.env.local` is not used. Compose passes `APP_SECRET` and `TYPESENSE_API_KEY` (both required: Compose refuses to start without them; the same key starts the `typesense` service), `DATABASE_URL` (built from the MySQL variables), and `DEFAULT_URI`, `INSTANCE_POSTAL_CODE`, `ENABLED_SUPERMARKETS`, `TOTP_ENCRYPTION_KEY`, `TYPESENSE_URL`, `CATALOG_HTTP_USER_AGENT`, `INGESTION_SCHEDULE`, `PRICE_HISTORY_RETENTION_MONTHS`, `PRICE_HISTORY_PRUNE_SCHEDULE` and `SYMFONY_TRUSTED_PROXIES` only when the `.env` sets them; otherwise the defaults of `backend/.env` apply.
- `docker/php/entrypoint.sh` (php and scheduler) first runs `bin/console app:config:check`, which stops the container with one message per missing or invalid variable (E6.4): `INSTANCE_POSTAL_CODE` (a valid Spanish postal code), `ENABLED_SUPERMARKETS` (slugs, each with a catalog adapter), `TOTP_ENCRYPTION_KEY` (32 bytes in base64), `TYPESENSE_URL` (an http or https URL) and `TYPESENSE_API_KEY` (not empty). Each context implements `Shared\Infrastructure\Configuration\ConfigurationCheck` (`CatalogConfigurationCheck`, `SearchConfigurationCheck`, `IdentityConfigurationCheck`), reusing the parsing and validation of `EnvIngestionSettings` and `SodiumSecretEncrypter`. For `php-fpm` it then waits up to 60 s for MySQL (`dbal:run-sql "SELECT 1"`), runs `doctrine:migrations:migrate --allow-no-migration`, `app:setup:ensure-code` (PD-14) and `app:catalog:reindex-search --if-empty` (builds the search index when it is missing or empty, PD-100; a failure is reported but does not stop php-fpm, PD-105) before starting php-fpm.
- Sessions: Symfony uses PHP's native handler (no `handler_id` or `save_path`), so `docker/php/prod.ini` points `session.save_path` to `var/sessions`, the mount point of the `php-sessions` volume: a deploy keeps users logged in (PD-37). The rate limiter counters live in the `cache.app` pool inside the container and start from zero after each deploy.
- Health checks: mysql (`mysqladmin ping`), typesense (`GET /health` through bash, since the image has no curl), php (php-fpm accepts connections on port 9000, which only happens after the migrations) and nginx (`GET /`). nginx, the scheduler and the worker start once php is healthy; the worker also mounts the `receipts` volume.
- nginx (`docker/nginx/prod.conf`): `/api` goes to Symfony's front controller in the php container; files under `/assets/` (hashed by Vite) are cached for a year (`immutable`); any other path falls back to `index.html` with `Cache-Control: no-cache`; any other `.php` path is a 404. It appends the client address to `X-Forwarded-For`, so with `SYMFONY_TRUSTED_PROXIES=private_ranges` Symfony sees the real client IP (login rate limit) and the `https` scheme of a TLS proxy (secure cookies).
- Backups (E6.6, E10.30): `deploy/backup.sh [directory]` writes `jolo-market-<UTC timestamp>.sql.gz` (default `backups/`, git-ignored) with `mysqldump --single-transaction --set-gtid-purged=OFF --routines --triggers` run as root inside the mysql container (the application user lacks the `RELOAD`/`FLUSH_TABLES` privilege it needs), and `jolo-market-<same timestamp>-receipts.tar.gz` with the receipt photos (`tar -czf - -C /var/receipts .` in the php container, PD-69). When either fails, neither file is left and it exits `1`. Restore: see the README.
- CI job "Production images" builds `compose.prod.yaml` on every push to `main` (E6.8). TLS is terminated by the user's own reverse proxy.

### Development environment

`compose.yaml` runs `nginx`, `php` (php-fpm, built from `docker/php/Dockerfile`), `scheduler` (same image, Messenger worker for scheduled jobs), `worker` (same image, `messenger:consume receipts`, E10), `mysql`, `typesense` (search index, key `dev-only-public-typesense-key` of `backend/.env.dev`) and `frontend` (Vite dev server on Node 26, `npm ci` on start, `node_modules` in the `frontend-node-modules` named volume).

| Variable (root `.env`, documented in `.env.example`) | Purpose |
| --- | --- |
| `HTTP_PORT` | Host port published by nginx (default `8080`). |
| `MYSQL_ROOT_PASSWORD`, `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD` | MySQL credentials. Compose builds the backend `DATABASE_URL` from them, which overrides the default in `backend/.env`. |
| `UID`, `GID` | Host user and group the php container runs as, so files written through the bind mount stay yours. |
| `INSTALL_XDEBUG` | Build argument: `true` installs Xdebug in the php image (rebuild after changing it). |
| `XDEBUG_MODE` | Xdebug mode at runtime (`off`, `debug`, `coverage`, `develop`). |
| `COMPOSE_FILE` | Compose files to use. `compose.prod.yaml` selects the production stack; auto-deploy requires it (PD-52) and every `make` target that runs Docker refuses it (PD-60). |
| `APP_SECRET`, `DEFAULT_URI`, `INSTANCE_POSTAL_CODE`, `ENABLED_SUPERMARKETS`, `TOTP_ENCRYPTION_KEY`, `TYPESENSE_URL`, `TYPESENSE_API_KEY`, `CATALOG_HTTP_USER_AGENT`, `INGESTION_SCHEDULE`, `PRICE_HISTORY_RETENTION_MONTHS`, `PRICE_HISTORY_PRUNE_SCHEDULE`, `SYMFONY_TRUSTED_PROXIES` | Production stack only: passed to the php and scheduler containers (see [Production stack](#production-stack)). In development they live in `backend/.env.local`. |
| `AUTO_DEPLOY` | `true` turns on the auto-deploy of `deploy/` (E7, PD-50); anything else, or unset, keeps it off. Default `false`. Read by the scripts, not by Compose. |

Symfony variables (`backend/.env`, committed with non-secret defaults; real values in `backend/.env.local`):

| Variable | Purpose |
| --- | --- |
| `APP_ENV` | Symfony environment (`dev` by default). |
| `APP_SECRET` | Framework secret. Empty in `backend/.env`; public placeholders in `.env.dev` and `.env.test`. Required in production. |
| `DATABASE_URL` | MySQL connection. Overridden by Compose in development. |
| `DEFAULT_URI` | Base URI for absolute URLs generated outside HTTP requests (console commands). Default `http://localhost`. |
| `INSTANCE_POSTAL_CODE` | Spanish postal code whose prices are imported (PD-5). Empty in `backend/.env`: set it in `backend/.env.local`. `backend/.env.dev` sets `08001` (PD-53; override it in `backend/.env.dev.local`, PD-72). `app:catalog:ingest` refuses to run without a valid one. |
| `CATALOG_SOURCES` | Development only (PD-53): `dummy` (default, set in `backend/.env.dev`) ingests the offline dummy catalog, `real` the real adapters. Set it in `backend/.env.dev.local` (PD-72). Any other value fails the ingestion. Ignored in `prod` and `test`. |
| `ENABLED_SUPERMARKETS` | Comma-separated slugs of the supermarkets to import and show (PD-24). Default `mercadona,aldi,bonpreu` (PD-31, PD-32). |
| `CATALOG_HTTP_USER_AGENT` | User-Agent sent to the supermarkets (PD-26). |
| `INGESTION_SCHEDULE` | Cron expression for catalog ingestion, evaluated in Europe/Madrid (PD-27). Default `0 5 * * *`. |
| `PRICE_HISTORY_RETENTION_MONTHS` | Price snapshots older than this many months are deleted, except the latest of each product (PD-46). Default `24`; below 1 the prune command refuses to run. |
| `PRICE_HISTORY_PRUNE_SCHEDULE` | Cron expression for `app:catalog:prune-history`, evaluated in Europe/Madrid (PD-46). Default `30 4 * * *`. |
| `TYPESENSE_URL` | Address of the Typesense service (PD-100). Default `http://typesense:8108`. |
| `TYPESENSE_API_KEY` | API key of the Typesense service. Empty in `backend/.env`: required in production (`openssl rand -hex 32`); the public placeholder `dev-only-public-typesense-key` in `.env.dev` and `.env.test`, matching `compose.yaml`. The index is derived data, so the key can change at any time. |
| `TOTP_ENCRYPTION_KEY` | 32 random bytes in base64 that encrypt TOTP secrets at rest (libsodium secretbox). Empty in `backend/.env`: required in production (`php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"`); public placeholders in `.env.dev` and `.env.test`. Changing it makes every enrolled TOTP device unreadable, so every user must then be reset. |

- `Makefile` (E9, PD-58 to PD-60, PD-73): shortcuts for the development lifecycle and the checks; `make` (target `help`) lists every target with the description after its `##`. `init` (creates `.env` from `.env.example` and an empty `backend/.env.local` only when missing, `npm ci` in `frontend/` when `npm` is on the `PATH`, else a warning, then `up -d --build --wait`, `composer install` and the migrations), `start` (`docker compose up -d --build --wait`), `stop` (`docker compose down`, never `-v`), `restart` (`stop` then `start`), `logs` (`docker compose logs -f $(s)`), `shell` (`sh` in php), `migrate`, `check-backend` (`composer check` in php), `test-unit` (`composer test:unit`), `check-frontend` (`npm run check` in `frontend/` on the host; fails when `npm` is missing), `test-deploy` (`deploy/test.sh`), `unmapped-categories`, `reindex` (`app:catalog:reindex-search`, PD-100) and `check` (the three checks, all of them run, fails when any failed). Every target that runs Docker depends on `dev-stack-only`, which fails before anything runs when an uncommented `COMPOSE_FILE` line of the root `.env` lists `compose.prod.yaml`; `check-frontend` does not use Docker and skips it.
- nginx routes `/api` to Symfony (`backend/public/index.php`) and every other path to the Vite dev server (`frontend:5173`), including the HMR websocket. The SPA and the API share the origin `http://localhost:${HTTP_PORT}`.
- MySQL starts with `utf8mb4` / `utf8mb4_0900_ai_ci`, and DBAL creates tables with the same default. On the first start of the `mysql-data` volume, `docker/mysql/init/01-create-test-database.sh` creates `<MYSQL_DATABASE>_test`. The test environment uses that database (Doctrine `dbname_suffix: _test`).
- CI (`.github/workflows/ci.yml`, GitHub Actions) runs on every push: the backend `composer check` inside the Compose php and mysql containers, the frontend `npm run check`, and then the Playwright suite against the stack (without the scheduler) loaded with the e2e catalog. A first `changes` job (E12, PD-107 to PD-110) checks out the whole history and runs `deploy/ci-scope.sh origin/main`, which lists the files changed since the merge-base with `HEAD` (`git diff --name-only --no-renames`, so a rename counts both paths) and prints `backend=`, `frontend=`, `e2e=` and `deploy=` (`true`/`false`) into `$GITHUB_OUTPUT`; on `refs/heads/main` the job sets all four to `true` without running it. Backend check, Frontend check and Deploy scripts run only when their output is `true`; End-to-end needs `changes`, `backend` and `frontend` and runs when `e2e` is `true` and neither check failed or was cancelled (`!cancelled() && !failure()`, so a skipped check does not block it). Production images keeps its `main`-only condition. The script tests documentation first (nothing), then `.github/workflows/**` and itself (everything), then each area; a file no rule matches, or a missing merge-base, runs everything. Its bats tests are `deploy/tests/ci-scope.bats`; `make ci-scope` runs it on the host (PD-111). Skipped jobs count as passed for auto-deploy, which only ever sees `main`.
- Issue status (PD-115, `.github/workflows/issue-status.yml`): a separate workflow on `create` (branches) and `pull_request: opened` with `permissions: issues: write`. It checks out the branch and runs `deploy/issue-status.sh branch-created <branch>` or `pull-request-opened <branch> <body> [<title>]`, which (PD-123: for a branch that is not an epic branch, the epic and the kind come from the PR title) finds the epic file whose lowercase name matches the branch slug, reads its `Requested in issue #m` link and calls `gh api -X PATCH repos/<repo>/issues/<m>` with `{"status": "<name>"}` (a JSON string). The branch name and the PR body reach the script through environment variables. GitHub runs `create` workflows from the default branch, so `In progress` only works once the workflow is on `main`. Tests: `deploy/tests/issue-status.bats`, with `deploy/tests/fakes/gh` recording the PATCH body.
- End-to-end tests (Playwright, `frontend/e2e/`) run against the running stack: `npm run test:e2e` in `frontend/`. `E2E_BASE_URL` overrides the target (default `http://localhost:8080`).
- The journeys need a known catalog and must never reach the real supermarkets, so the e2e stack runs without the `scheduler` service and, after `doctrine:migrations:migrate`, loads the SQL fixture `backend/tests/Fixtures/e2e/catalog.sql` with the `mysql` client of the `mysql` container, then runs `app:catalog:reindex-search` (the php container built an empty index when it started, before the fixture). Its products are in the category "Lácteos y huevos", which the dummy section mapping puts in Lácteos y huevos (PD-116), so the sections journey of `lists.spec.ts` (E14.13) sees them under that header. It adds no production code. The fixture deletes and inserts only its own rows (external ids `e2e-…`), so it can be loaded again. Locally it goes into a separate Compose project (`COMPOSE_PROJECT_NAME`, `HTTP_PORT`), never the development database (README → End-to-end tests). The search journey (`search.spec.ts`) searches "leche" and checks the PD-33 order: the L group by ascending unit price (Bonpreu's Catalan "Llet sencera" among them, PD-101), then kg, then unit, then the product without a unit price; the cheapest of each group highlighted; the unavailable product absent. It also searches "pa" (Mercadona's "Pan de molde" and Bonpreu's "Pa de pagès") and "lece" (the approximate notice, PD-104), and `lists.spec.ts` types "llet" in "Qué necesitas" and gets the Mercadona milk. The product journey (`product.spec.ts`, E5) opens "Leche entera" from the search results and checks its page: "Añadir a una lista", the 6-month period selected, the chart and the minimum, maximum and current price of the snapshots the fixture adds (dated relative to now, so they stay within the period).
- Frontend quality commands run in `frontend/` with Node 26 (`npm ci` first): `npm run test`, `npm run typecheck`, `npm run lint`, `npm run format:check` and `npm run check` (runs all of them; `make check-frontend`).
- Schema changes are Doctrine migrations in `backend/migrations/` (raw SQL, UTC `DATETIME(6)`, UUIDs as `BINARY(16)`). Apply them with `bin/console doctrine:migrations:migrate`. `composer test` first runs `composer db:test`, which migrates the test database.
- Product search index (E16, PD-100): `bin/console app:catalog:reindex-search [--if-empty]` (`ReindexProductSearchHandler`; `make reindex`) rebuilds the Typesense index from MySQL and reloads `backend/config/search/synonyms.yaml`, printing how many products it indexed; search keeps answering from the previous collection meanwhile. `--if-empty` only builds a missing or empty index: the dev php command of `compose.yaml` and the production entrypoint run it on start. Exit `0`, or `1` when Typesense fails or the dictionary is invalid (the current index is kept). The tests use their own aliases (`products_test`, `products_it` for the adapter tests, `products_dev_test` for `DevKernel`) on the same Typesense service, so they never touch the development index.
- Catalog ingestion: `bin/console app:catalog:ingest [--supermarket=<slug>]`. It prints one row per run (status, seen, skipped, marked unavailable, duration, error), then rebuilds the search index. Exit code `0` when every run succeeded and the index was rebuilt, `1` when any run or the rebuild failed, `2` for invalid input or configuration (unknown or disabled `--supermarket`, invalid `INSTANCE_POSTAL_CODE`), in which case nothing is ingested. Supermarket adapters implement `SupermarketCatalogSource` and are collected through the `catalog.supermarket_source` tag (`_instanceof` in `config/services/catalog.yaml`). In the test environment two `ConfigurableCatalogSource` fakes replace them.
- Scheduling (E1.21, E5.4): `Catalog\Infrastructure\Scheduler\CatalogSchedule` (Symfony Scheduler, schedule `default`) sends `app:catalog:ingest` as a `RunCommandMessage` on `INGESTION_SCHEDULE` and `app:catalog:prune-history` on `PRICE_HISTORY_PRUNE_SCHEDULE`. A failing command does not throw (it is already recorded and logged), so Messenger never retries a whole ingestion or prune. The schedule is stateful (cache): if the worker was down at the scheduled time, it runs once when it comes back. The `scheduler` Compose service runs `messenger:consume scheduler_default --time-limit=3600` and restarts after each hour. `bin/console debug:scheduler` shows the next run.
- Supermarket HTTP (E1.19): adapters use the `catalog.http_client` service built by `CatalogHttpClientFactory` on Symfony HttpClient. It sends the PD-26 User-Agent, uses a 10 s idle timeout and a 30 s maximum per request, leaves at least 1 s between the start of two requests (`PoliteHttpClient`, with an injected `Sleeper` so tests never sleep) and retries `429`/`5xx` up to 3 times with exponential backoff from 1 s (a `Retry-After` header wins). The numbers are arguments of `CatalogHttpOptions` in `config/services/catalog.yaml`; the spikes may tune them per chain.
- Mercadona adapter (E1.14, PD-28): `Catalog\Infrastructure\Source\Mercadona\MercadonaCatalogSource`. It turns the postal code into a warehouse (`PUT /api/postal-codes/actions/change-pc/`, header `x-customer-wh`), lists the categories and reads every leaf category with `?wh=`. Packaging text is `unit_size` + `size_format` (already the total size of a pack); approximate sizes pass Mercadona's `reference_price` instead (PD-29). Prices are converted from decimal strings with `DecimalCents` (no floats). A full run is about 150 requests and 2.5 minutes. Tests use recorded fixtures in `backend/tests/Fixtures/Mercadona/`; in the test container `ConfigurableCatalogSource` decorates the adapter so it is never called.
- Logging: Monolog. Ingestion logs go to the `ingestion` channel through the `IngestionLogger` application port (`PsrIngestionLogger`): a warning per skipped product and one record per finished run (`info` on success, `error` on failure) with `run_id`, `supermarket`, `status`, counts, `duration_ms` and `error` in the context. In `prod` this channel is written as JSON to stderr at `info` level, outside the `fingers_crossed` buffer.
- Identity adapters (E3.16): `DbalUserRepository` (insert or update by id; never `ON DUPLICATE KEY UPDATE`, which would also fire on the unique username), `SymfonyPasswordHasher` (Symfony `NativePasswordHasher`, the "auto" algorithm; cost 4 in the test environment), `OtphpTotpService` (`spomky-labs/otphp`: SHA-1, 6 digits, 30 s, 160-bit secrets, 15 s of tolerated clock drift), `SodiumSecretEncrypter` (base64 of nonce + ciphertext, `TOTP_ENCRYPTION_KEY`) and `RandomActivationTokenGenerator` (256 random bits, base64url, 43 characters). `BinaryUuid` and `DbalDateTime` live in `Shared\Infrastructure\Persistence\Dbal`.
- First-admin setup (E3.22, PD-14): the `php` service runs `bin/console app:setup:ensure-code` before `php-fpm`. While there are no users it stores the SHA-256 of a new code in `setup_code` (one row, replaced on each start) and prints `Setup code: XXXX-XXXX-XXXX-XXXX` (Crockford base32, 80 bits; case, spaces and hyphens are ignored when typed). Once a user exists it prints nothing useful and removes any old code. A failure (no `vendor/` or migrations yet) never stops `php-fpm`.
- Price history prune (E5.4, PD-46): `bin/console app:catalog:prune-history` → `PrunePriceHistoryHandler` (`PrunePriceHistoryCommand` with `PRICE_HISTORY_RETENTION_MONTHS`, at least 1, else `InvalidRetentionPeriod`). The cutoff is the same instant N months before now (UTC), moved to the last day of a shorter month (31 May − 3 months → 28 February). `DbalPriceSnapshotRepository::deleteCapturedBefore` runs one `DELETE … JOIN (SELECT product_id, MAX(captured_at) …)` that keeps every row at the latest instant of its product. It prints the count and the cutoff; exit code `0`, or `2` for an invalid retention (nothing deleted).
- Unmapped categories (E14.6, PD-95): `bin/console app:catalog:unmapped-categories` (`make unmapped-categories`) → `FindUnmappedCategoriesHandler` over the `StoredCategories` port (`DbalStoredCategories`: every distinct `product.category` per supermarket with its product count, available or not; products without a category are left out) and `SectionMapping`. It prints one table per supermarket (by id) of the paths that map to `other`, most products first, or "Every stored category maps to a section." It changes nothing; its output is the input for extending the mapping in a pull request. Exit code `0`.
- User reset (PD-35): `bin/console app:user:reset <username>` sends the user back to activation, ends their sessions and prints a new activation link built on `DEFAULT_URI` (`<DEFAULT_URI>/activate/<token>`), shown only once. Exit code `0` on success, `1` for an unknown user or one that cannot be reset (disabled).
- Auto-deploy (E7, PD-50): `deploy/auto-deploy.sh` exits at once unless the root `.env` has `AUTO_DEPLOY=true` (read with `grep`, never sourced). It takes a `flock` on `.git/auto-deploy.lock`, requires the `main` branch, no uncommitted changes in tracked files and no local commits, fetches `origin/main` and asks GitHub for the CI of the new commit (`gh api` when `gh` is logged in, otherwise anonymous `curl` + `jq`): check runs that are all `success`, `neutral` or `skipped` and no failed commit status. No check yet or one still running is pending (next run); a failure skips the commit. It also exits with `1`, before fetching, unless `COMPOSE_FILE` in the root `.env` lists `compose.prod.yaml` and not `compose.yaml` (PD-52). Then `git merge --ff-only` and `docker compose up -d --build --remove-orphans --wait --wait-timeout 600`: the php container migrates on start and `--wait` waits for every health check. Until that succeeds the commit stays in `.git/auto-deploy.pending` and every run retries it. Exit code `0` when it deployed or had nothing to do, `1` on a failure. Its tests and ShellCheck run with `deploy/test.sh` (CI job "Deploy scripts"). `deploy/install-auto-deploy.sh [install|uninstall]` writes the user units `jolo-market-deploy.service` (oneshot, the absolute path of the copy) and `jolo-market-deploy.timer` (`OnBootSec=2min`, `OnUnitInactiveSec=$AUTO_DEPLOY_INTERVAL`, 5min by default) to `~/.config/systemd/user`, enables the timer and warns when lingering is off or `AUTO_DEPLOY` is not `true`.
- Development data (E8, PD-53 to PD-57, PD-72). Every class of it lives in a `Dev` folder (`Catalog\Infrastructure\Dev`, `Identity\Infrastructure\Dev`, `ShoppingList\Infrastructure\Dev`, `Shared\Infrastructure\Dev`) or in `Catalog\Infrastructure\Source\Dummy`. The `config/services/*.yaml` resources exclude them and register them under `when@dev` only, so they do not exist in `prod` or `test`.
  - Dummy sources: `DummyCatalogSource` (one service per chain, `catalog.dev.dummy_source.<slug>`, not tagged) returns `DummyCatalog::forSupermarket()`: one hand-written list of 40 products shared by the three chains, each with its own price, sold by one, two or three of them (37 to 38 per chain), plus one malformed product per chain (blank name). It covers kg, L, unit, packs (`6 x 1,5 L`, `pack 6 x 33 cl`), packaging we cannot parse (no unit price), approximate sizes with a reference price per kg (PD-29) and no image URLs. It depends only on the UTC day: `daily` products cycle through ±3 % and ±6 % of their price every day, `weekly` ones every week, and each `intermittent` product (one or two per chain) is missing one day out of five. `catalog.dev.sources` (`DevCatalogSources`) gives `IngestCatalogHandler` the dummy sources, or the tagged real adapters when `CATALOG_SOURCES=real`, read at runtime. The dummy sources read the time from `SettableClock`.
  - `app:dev:catalog:backfill [--days=180]` (`BackfillCatalogConsoleCommand`): for each day from N−1 days ago to today and each enabled chain without a run that UTC day (`DbalIngestionRunDays`), it sets `SettableClock` (a `Clock` that tells the wrapped clock's time until it is set) to now minus that many days and runs `catalog.dev.backfill_handler`, an `IngestCatalogHandler` with the dummy sources and that clock, so runs and snapshots carry the day. Those runs skip the search index; it is rebuilt once at the end ("Indexed N products."). Exit `0`, `1` when a run or the rebuild failed, `2` when `--days` is not 1 to 730 (nothing ingested).
  - `app:dev:users` (`DevUsers`): creates `admin` (`ADMIN`) and `usuario` (`USER`) through the real activation steps (`createPending`, password `Dev-password-1` hashed by `PasswordHasher`, fixed base32 secrets encrypted by `SecretEncrypter`, `confirmTotp`); a user with either name is left untouched. `app:dev:totp <username>` prints the current code (OTPHP with the `OtphpTotpService` settings) and the seconds left; exit `1` for an unknown or not active user.
  - Reset commands, one per context, each deleting only its own tables in a transaction: `app:dev:catalog:reset` (`price_snapshot`, `product`, `ingestion_run`), `app:dev:users:reset` (`setup_code`, `user`; every session ends because a session's user no longer exists and new users get new ids) and `app:dev:lists:reset` (`list_item`, `list_member`, `shopping_list`). They confirm through `ResetConfirmation`: `--force` skips the question, without interaction they refuse with exit `1`.
  - `app:dev:seed [--reset] [--force]` (`SeedConsoleCommand`) runs, by name, the three resets (with `--reset`, after its own confirmation, lists first), `app:dev:users` and `app:dev:catalog:backfill`. Exit `1` when the reset is not confirmed or a step fails.
  - DBAL profiling is off in `dev` (no web profiler is installed), so a full seed (about 40 000 queries) fits in memory.
  - Tests: `tests/Support/Dev/DevKernel` boots `dev` with the test database (`dbname_suffix: _test`), `var/cache/dev_test`, mock sessions and a `FixedClock` frozen at boot (`test.dev.clock`); `DevEnvironment` makes test classes use it and enables the three chains. `DevOnlyCodeTest` boots `dev`, `test` and `prod` (`IsolatedKernel`, own cache) and checks that only `dev` has the `app:dev:*` commands and the dev classes in its container.
- Backend quality commands run inside the php container: `composer db:test`, `composer test`, `composer test:unit`, `composer analyse`, `composer deptrac`, `composer cs` and `composer check` (runs all of them; `make check-backend`, and `make test-unit` for `composer test:unit`).

## Open questions

These have **not** been decided. Implementation must stop and ask before coding any of them.

- **OQ-13: what to import if Lidl publishes only rotating weekly offers or a partial catalog?** (Raised in [E19](epics/E19-lidl-catalog.md).) Affects what is ingested, how PD-22 and PD-25 apply (offers that vanish every week, runs with zero products) and what the comparison shows. Ask it when the spike (E19.1) has found the source.
- **OQ-14: what to import if La Sirena publishes only rotating offers or a partial catalog?** (Raised in [E20](epics/E20-lasirena-catalog.md).) Affects what is ingested, how PD-22 and PD-25 apply (offers that vanish, runs with zero products) and what the comparison shows. Ask it when the spike (E20.1) has found the source.
- **OQ-15: what to import if Carrefour publishes only offers or a partial catalog, or prices that change by postal code or store?** (Raised in [E21](epics/E21-carrefour-catalog.md).) Affects what is ingested, which price is used (PD-31 and PD-32 used one price for every postal code), how PD-22 and PD-25 apply (offers that vanish, runs with zero products) and what the comparison shows. Ask it when the spike (E21.1) has found the source.

Once answered, move each item to [Product decisions](#product-decisions) with a new `PD-n` id.
