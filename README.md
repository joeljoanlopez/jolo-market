# jolo-market

Self-hosted supermarket price comparator and shared shopping list, inspired by [quefalta.es](https://quefalta.es/).

> **Status:** foundation done (backend and frontend skeletons, Docker dev stack and CI). Feature work starts with E1. Progress is tracked in [`docs/epics/`](docs/epics/README.md).

## What it does

- **Compare prices** across supermarkets by searching a product (e.g. "leche entera") and ranking every result by **unit price** (€/kg, €/L or €/unit).
- **Search in Spanish or Catalan**: Bonpreu i Esclat names its products in Catalan, Mercadona in Spanish and Aldi in both, so a Spanish ↔ Catalan dictionary makes "leche" also find "llet" and "pa" also find "pan". A typo ("lece") still finds something: when nothing matches exactly, the search shows similar results and says so.
- **Shared shopping lists**: share a list through a secret link. Whoever opens it while logged in joins the list, and the owner manages its members.
- **Add products from inside a list**: the "Qué necesitas" field of a list suggests catalog products while you type (name, brand, supermarket and prices). Pick one with a click or the arrow keys and Enter, or add the text as a free-text item. "Ver todos los resultados" opens the search, which then adds straight to that list.
- **Private instance**: users are created by an admin, activate their account through a one-time link, and log in with mandatory TOTP 2FA.
- **Product images in lists**: each product of a list, and each product suggested while you type, shows its catalog image. Tapping the image in a list opens the product page. A product without an image, or with one that no longer loads, shows a grey "Sin imagen" box instead.
- **Pending totals** per supermarket for list items linked to a concrete product: checking an item as bought lowers its supermarket's total, so it shows what is still to buy.
- **Lists grouped by section**: a list shows its pending items under store sections (Fruta y verdura, Panadería, Lácteos y huevos… and "Otros" last), always in the same order, so you can shop section by section; checked items go to one block at the end. A product's section comes from its catalog category, and any member can move any pending item to another section with "Cambiar de sección" in the "⋯" menu of its row ("Automática" sends a product back to its catalog section).
- **Filter a list by supermarket**: chips above the items show only the products of one chain, with its estimated total, so you know what to buy in each store. The filter is your own view (it never changes the list) and lives in the URL (`?supermarket=`), so it survives a reload.
- **Price history**: every catalog refresh stores a dated price snapshot. Each product has a page (`/product/:id`, linked from search results and lists) with a chart of its price over the last 30 days, 6 months, year or all of it, and its minimum, maximum and current price.
- **Receipts and spending**: in "Tickets", any user uploads the photo of a Mercadona, Bonpreu i Esclat or Aldi receipt (JPEG, PNG or WebP up to 10 MB) and picks its supermarket; the receipt is theirs. They review it (date, total, product and discount lines), link each line to a product of that supermarket (accepting the suggestion, searching another one or leaving it unlinked) and confirm it. They share it with a secret link or link it to their lists, whose members then see and edit it, and anyone who sees it can duplicate it. "Tickets" shows every receipt the user reaches and their total spent each month per supermarket; a list's "Tickets" link shows only the receipts linked to it and the list's spending. A printed text linked once is linked by itself on the next receipts. The photo is read on the server: by your own local vision AI when you configure one, and otherwise (or when it fails) by Tesseract OCR with a parser per chain, so every receipt starts as a draft with what could be read. With the vision AI configured, "Volver a leer" reads a draft's photo again and replaces it with the new reading.
- **Recipes**: each user keeps a recipe book ("Recetas") of meals with their ingredients, each one free text or a catalog product picked while typing, with a quantity changed with − / +. A recipe is shared with a secret link (whoever opens it gets it in "Compartidas conmigo" and can edit it) or with the members of lists its owner links it to; anyone who reaches it can duplicate it. "Añadir a la lista" copies the ingredients to a list you pick, skipping what the list already has unchecked and the unavailable products, and says how many were added and skipped. The "Recetas" link of a list opens the recipe book with that list chosen and its recipes first.
- **Suggestions** (optional): with a GitHub token configured, every user has "Sugerencias" in the user menu. They write a suggestion (10 to 5000 characters), or dictate it with a voice note of up to 3 minutes when a transcription AI is configured, optionally say whether it is a new feature, a change or a bug, and send it: it opens an issue of the project's GitHub repository at once, without their name, and a local AI can rewrite it in the format of the issue templates. "Mis sugerencias" shows each one as Activa or Cerrada, read live from GitHub; when the AI could not rewrite an active one, its author (or an admin) can press "Reintentar". Admins see every suggestion issue of the repository, including those opened by hand on GitHub, in Administración → Sugerencias, with the author of those sent from the app. See [Suggestions](#suggestions-optional).
- **Navigation that fits the device**: a bottom bar (Listas, Recetas, Buscar, Perfil) on a phone and a top bar with a search field on a computer. The avatar opens the user menu with the theme, Perfil, Administración (admins) and Salir. Cards and buttons are at least 44 px high on a phone.
- **Home with progress**: each list is a card with its role and "x de y comprados" with a progress bar ("Lista vacía" without items, a "Completa" badge when everything is bought). "Nueva lista" reveals the create form.
- **Dark mode**: the app follows the light or dark theme of your device, and the "Tema" choice of the user menu (the avatar) forces Claro or Oscuro. The choice is remembered in your browser.

### MVP scope

| Area | Decision |
| --- | --- |
| Supermarkets | Mercadona, Bonpreu i Esclat, Aldi |
| Location | One postal code per instance, configured in `.env` |
| Comparison | Free-text search + unit price ranking (no cross-chain product matching) |
| Users | Created by an admin. Username login, password set through a one-time activation link, mandatory TOTP 2FA |
| Instance access | Closed: everything requires login |
| Sharing | Secret link; opening it while logged in makes you a member. The owner can remove members and regenerate the link |
| List items | Free text **or** a concrete product from a supermarket |
| Collaboration | Polling every few seconds while a list is open |
| Price history | Stored on every refresh |
| UI language | Spanish, with i18n ready for more languages |
| Theme | Light and dark; follows the system by default, with a per-browser choice in the header |
| Receipts | One photo per receipt, owned by whoever uploads it, shared by link or through lists, reviewed, confirmed and duplicated by whoever sees it; personal and per-list monthly spending per supermarket of the confirmed ones |

The full list of product decisions lives in [`docs/architecture.md`](docs/architecture.md#product-decisions).

## Stack

| Layer | Technology |
| --- | --- |
| Backend | PHP 8.5 + Symfony 7.4 LTS (API only) |
| Persistence | MySQL 9.7 LTS, Doctrine DBAL + Doctrine Migrations |
| Search | Typesense 30 (self-hosted search index, rebuilt from MySQL) |
| Frontend | TypeScript + React + Vite (SPA), Tailwind CSS |
| Backend tests | PHPUnit, PHPStan (max level), Deptrac, PHP-CS-Fixer |
| Frontend tests | Vitest, Testing Library, MSW, Playwright |
| Runtime | Docker Compose (nginx, php-fpm, mysql, typesense, scheduler) |

Rationale for each choice and exact pinned versions: [`docs/architecture.md`](docs/architecture.md#stack).

## Repository layout

```text
jolo-market/
├── .github/            # CI workflow and issue forms (feature, change, bug)
├── backend/            # Symfony API, hexagonal architecture
├── frontend/           # React + TypeScript SPA (Vite)
├── deploy/             # Backup script (database and receipt photos), optional auto-deploy (systemd timer) and their bats tests
├── docker/             # Dockerfiles, nginx config and the bats test image
├── docs/
│   ├── architecture.md # Stack, architecture, domain model, decisions
│   └── epics/          # Epics with task checklists (progress tracking)
├── compose.yaml        # Development stack: nginx, php-fpm, scheduler, worker, mysql, typesense, Vite dev server
├── compose.prod.yaml   # Production stack: nginx with the built SPA, php-fpm, scheduler, worker, mysql, typesense
├── .env.example        # Documented Compose variables (copy to .env)
├── Makefile            # `make` targets for the development stack and its checks (`make` lists them)
└── AGENTS.md           # Rules for AI assistants (TDD, hexagonal, English code)
```

## Getting started (development)

Requirements: Docker with Docker Compose v2, and `make`. Node 26 (see `frontend/.nvmrc`) only if you will run the frontend tooling on your machine (checks, Playwright).

With an AI assistant, ask it to set the project up (Claude Code: `/setup-dev`; other assistants: [`.claude/skills/setup-dev/SKILL.md`](.claude/skills/setup-dev/SKILL.md)). It checks your machine, writes a script for you to run with `sudo` when something is missing (Docker on Ubuntu or Debian, the `docker` group), runs the steps below, loads the development data, checks that it works and can configure the optional integrations; you paste any token or API key into `backend/.env.local` yourself (PD-222).

1. Set up the clone. `make init` creates the root `.env` from `.env.example` and an empty `backend/.env.local` (only when they are missing: it never overwrites them), installs the frontend dependencies on your machine when Node is installed, starts the stack, installs the backend dependencies and applies the migrations:

   ```sh
   make init
   ```

   Then review the values of `.env` (passwords, `UID`/`GID`, port) and run `make restart` if you changed any. Running `make init` again is safe: it changes nothing that is already set up.

   Backend secrets and machine-specific overrides go in `backend/.env.local`, which git ignores. `backend/.env` is committed and holds only non-secret defaults. Outside `dev` and `test`, set at least `APP_SECRET` there, for example `echo "APP_SECRET=$(openssl rand -hex 32)" >> backend/.env.local`. Development overrides of `backend/.env.dev` go in `backend/.env.dev.local` (see [Development data](#development-data)).

   <details>
   <summary>What <code>make init</code> runs, to do it by hand</summary>

   ```sh
   cp .env.example .env                 # only when missing
   touch backend/.env.local             # only when missing
   (cd frontend && npm ci)              # when Node is installed
   docker compose up -d --build --wait
   docker compose exec php composer install
   docker compose exec php bin/console doctrine:migrations:migrate --no-interaction
   ```

   The frontend dependencies are installed **before** the first `docker compose up`. Otherwise Docker creates `frontend/node_modules` as root (it is the mount point of the container's own `node_modules` volume) and `npm ci` fails with `EACCES` (fix it with `sudo chown -R "$(id -u):$(id -g)" frontend/node_modules`). The `frontend` service installs its own dependencies with `npm ci` on start.

   </details>

   Run `make migrate` whenever you pull new migrations. `composer test` migrates the test database by itself.

2. Load the development data: two users and a dummy catalog of the three chains with 180 days of price history. It needs no internet and no configuration (see [Development data](#development-data)):

   ```sh
   docker compose exec php bin/console app:dev:seed
   ```

   Log in as `admin` (admin) or `usuario` (user) with the password `Dev-password-1`. Two-factor authentication stays on: get the current code with

   ```sh
   docker compose exec php bin/console app:dev:totp admin
   ```

3. Check that it works:

   ```sh
   curl http://localhost:8080/api/health   # {"status":"ok"}
   ```

   Open <http://localhost:8080> for the SPA. nginx serves `/api` from Symfony and everything else from the Vite dev server, with hot reload.

The MySQL test database (`<MYSQL_DATABASE>_test`) is created automatically the first time the `mysql-data` volume is initialised. If you created the volume before that script existed, recreate it with `docker compose down -v`.

### Development data

The development environment (`APP_ENV=dev`) works offline (PD-53 to PD-57). These commands exist only there:

| Command | What it does |
| --- | --- |
| `app:dev:seed [--reset] [--force]` | Creates the dummy users that are missing and runs the backfill. Safe to run again: it never touches existing users and adds nothing that is already there. |
| `app:dev:users` | Creates `admin` (`ADMIN`) and `usuario` (`USER`), active, with the password `Dev-password-1` and fixed TOTP secrets. A user with either name is left as it is. |
| `app:dev:totp <username>` | Prints the current TOTP code of an active user and how many seconds it is still valid. Exits with `1` for an unknown or not active user. |
| `app:dev:catalog:backfill [--days=180]` | Runs the dummy ingestion once per day for the last N days (1 to 730, today included), with the clock on that day, so products have a price history. Days that already have a run are skipped. It rebuilds the search index once at the end. Exits with `2` for an invalid `--days`. |
| `app:dev:catalog:reset`, `app:dev:users:reset`, `app:dev:lists:reset` | Empty the tables of one context: the catalog (products, snapshots, runs), the users (with the setup code, which ends every session) or the shopping lists. They ask first; `--force` skips the question, and without interaction they refuse (exit `1`) unless forced. |

**Dummy catalog.** `app:catalog:ingest` and the `scheduler` use dummy sources of Mercadona, Bonpreu i Esclat and Aldi instead of the real stores. Each chain has 30 to 40 products in several categories, many of them sold by the three chains at different prices (milk, olive oil, eggs…), with every case the app handles: prices per kg, L and unit, packs, products without a unit price, approximate sizes priced by the store's reference price and one malformed product that is skipped. The data depends only on the day: a few prices change from one day to the next or weekly, and one or two products per chain are missing one day out of five, so they become unavailable and come back.

**Start again** from only the dummy data (it asks for confirmation):

```sh
docker compose exec php bin/console app:dev:seed --reset
```

**Use the real stores** in development: set `CATALOG_SOURCES=real` in `backend/.env.dev.local` (dev loads it after `backend/.env.dev`, which sets `CATALOG_SOURCES=dummy` and `INSTANCE_POSTAL_CODE=08001`; values in `backend/.env.local` do not override those two). The backfill always uses the dummy catalog. Production always uses the real stores.

The dummy password and TOTP secrets are public: never use them outside development. Every SQL query is logged at debug level in `backend/var/log/dev.log`, so a full seed adds about 100 MB to it.

### Catalog ingestion

`app:catalog:ingest` imports the catalog of every supermarket in `ENABLED_SUPERMARKETS` (`mercadona`, `aldi` and `bonpreu` have an adapter) for `INSTANCE_POSTAL_CODE` (both in `backend/.env`, override them in `backend/.env.local`). In development it uses the [dummy catalog](#development-data) unless `CATALOG_SOURCES=real`:

```sh
docker compose exec php bin/console app:catalog:ingest                         # every enabled supermarket
docker compose exec php bin/console app:catalog:ingest --supermarket=mercadona # only one
```

Requests to the stores identify themselves with `CATALOG_HTTP_USER_AGENT`, wait at least 1 s between each other and retry rate limits and server errors.

The `scheduler` service runs it automatically on `INGESTION_SCHEDULE` (daily at 05:00 Europe/Madrid by default; `docker compose exec php bin/console debug:scheduler` shows the next run).

It prints a summary per supermarket, then rebuilds the [search index](#product-search), and exits with `0` when every run succeeded and the index was rebuilt, `1` when any run or the rebuild failed (the catalog stays imported) and `2` for invalid input or configuration. Each run is stored in the `ingestion_run` table and logged on the `ingestion` channel.

### Product search

Search runs on a Typesense index (the `typesense` service), built from the products in MySQL. It is rebuilt after every ingestion run, and on start when it is missing or empty (a fresh stack, a new dummy catalog). To rebuild it by hand, for example after changing the dictionary:

```sh
make reindex   # docker compose exec php bin/console app:catalog:reindex-search
```

It prints how many products it indexed and exits with `0`, or `1` when Typesense fails or the dictionary is invalid; search keeps answering from the previous index meanwhile. When Typesense is down, search answers `503` and the app shows its search error with "Reintentar"; lists keep working.

**The dictionary** lives in [`backend/config/search/synonyms.yaml`](backend/config/search/synonyms.yaml): each line is a group of equivalent words, such as `- [leche, leches, llet, llets]`. When a searched word is a whole word of a group, the others are searched too, as the start of a word ("pa" finds "Pan de molde"; "lec" gets no equivalent). To add words, add a group or extend one, with singular and plural forms, in a pull request; the change applies at the next reindex. A group needs two or more single words (no spaces or hyphens) and a word may be in one group only; case and accents do not matter. An invalid file stops the reindex with a message that names the problem.

### Price history retention

Every run stores a price snapshot per product. Snapshots older than `PRICE_HISTORY_RETENTION_MONTHS` (default `24`) are deleted, except the latest one of each product, so an unavailable product keeps its last known price (PD-46). The `scheduler` service does it on `PRICE_HISTORY_PRUNE_SCHEDULE` (daily at 04:30 Europe/Madrid by default), and you can run it by hand:

```sh
docker compose exec php bin/console app:catalog:prune-history
```

It prints how many snapshots it deleted and the cutoff, and exits with `0`, or `2` when `PRICE_HISTORY_RETENTION_MONTHS` is below 1 (nothing is deleted).

### Categories without a section

A list puts each product in the section its catalog category maps to; the mapping lives in the code (`Catalog\Domain\Service\SectionMapping`), and a category it does not know lands in "Otros". To see which stored categories still do, per supermarket and with the most products first:

```sh
make unmapped-categories   # docker compose exec php bin/console app:catalog:unmapped-categories
```

It changes nothing. Its output is what a pull request that extends the mapping starts from.

### Auto-deploy (optional)

The server can update itself when a pull request is merged into `main`, without opening ports or installing a GitHub runner: a user systemd timer runs `deploy/auto-deploy.sh` every 5 minutes. When `origin/main` has a new commit whose CI is green, the script fast-forwards to it and runs `docker compose up -d --build --wait` on the [production stack](#self-hosting-production): the new images are built, the php container applies the database migrations when it starts, and the deploy succeeds once every health check passes. A CI that is still running is checked again on the next run, and a red one is not deployed. It never touches a copy on another branch, with uncommitted changes in tracked files or with commits that are not in `origin/main`: it logs why and exits.

It is off by default. To turn it on, on the server:

```sh
# 1. In the root .env (auto-deploy only deploys the production stack)
AUTO_DEPLOY=true
COMPOSE_FILE=compose.prod.yaml

# 2. Install and start the timer (no sudo; AUTO_DEPLOY_INTERVAL=10min changes the interval)
deploy/install-auto-deploy.sh

# 3. Let the timer run without an open session
loginctl enable-linger "$USER"
```

Requirements: your user can run `docker` without sudo, and either `gh` is installed and logged in or `curl` and `jq` are (the repository is public, so the API is read without a token). The service runs with systemd's default `PATH`; tools installed only in your home folder are not found.

```sh
systemctl --user list-timers jolo-market-deploy.timer   # next run
journalctl --user -u jolo-market-deploy.service -f      # logs
systemctl --user start jolo-market-deploy.service       # check now
deploy/install-auto-deploy.sh uninstall                 # remove it
```

With `AUTO_DEPLOY` other than `true` the timer keeps running and does nothing. If `COMPOSE_FILE` does not list `compose.prod.yaml`, or also lists `compose.yaml`, it logs why and fails without merging anything. A stack that is not healthy after 10 minutes fails the run. If anything fails after the merge (a build, the configuration check or a migration), it is retried on every run until it succeeds. Other Compose files in `COMPOSE_FILE` (for example `compose.prod.yaml:compose.override.yaml`) are deployed too.

### First admin

A fresh instance has no users. The `php` container prints a one-time setup code in its logs on every start until the first user exists:

```sh
docker compose logs php | grep "Setup code"
```

Open the app, go to `/setup`, enter the code and a username: that creates the first admin, who then sets a password and enrolls a TOTP device through the activation link. After that, `/setup` is gone for good.

In development, `app:dev:seed` creates the [dummy users](#development-data) instead, so `/setup` is never needed there.

### User reset

If a user, for example the only admin, loses their password or their two-factor device, the server operator resets them. The command ends their sessions and prints a new activation link (valid 72 hours, shown once) to set a new password and enroll a new device:

```sh
docker compose exec php bin/console app:user:reset <username>
```

The link starts with `DEFAULT_URI` (`backend/.env`), so set it to the public address of the instance. TOTP secrets are encrypted with `TOTP_ENCRYPTION_KEY`: development and tests use a public key from `backend/.env.dev` and `backend/.env.test`; production must set its own in `backend/.env.local`:

```sh
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

### Authentication API

The instance is closed: every `/api` route except health, login and activation needs a session opened with the password **and** a TOTP code. State-changing requests must send `X-Requested-With: XMLHttpRequest`.

```sh
curl -c jar -H 'Content-Type: application/json' -H 'X-Requested-With: XMLHttpRequest' \
  -d '{"username":"maria","password":"…"}' http://localhost:8080/api/auth/login   # 202
curl -b jar -c jar -H 'Content-Type: application/json' -H 'X-Requested-With: XMLHttpRequest' \
  -d '{"code":"123456"}' http://localhost:8080/api/auth/2fa                        # 200 {id, username, role}
curl -b jar http://localhost:8080/api/auth/me
```

Failed logins answer the same `401`, and repeated attempts get `429`. The full list of endpoints is in [docs/architecture.md](docs/architecture.md#http-api-draft).

### Catalog API

Search and product endpoints. They need a logged-in session, like every other route (use the cookie jar of the login above). Full shapes in [`docs/architecture.md`](docs/architecture.md#2-search-and-compare):

```sh
curl -b jar 'http://localhost:8080/api/supermarkets'                                 # enabled supermarkets
curl -b jar 'http://localhost:8080/api/products?q=leche%20entera&supermarket=aldi&page=1'  # search, 20 per page
curl -b jar 'http://localhost:8080/api/products/<id>'                                 # product detail
curl -b jar 'http://localhost:8080/api/products/<id>/price-history?from=2026-10-01&to=2026-11-12'  # price snapshots, oldest first; from/to optional
```

### Shopping list API

Lists, joining through the secret link and items. Writes need `X-Requested-With: XMLHttpRequest`. Full table and the `GET /api/lists/{id}` shape in [`docs/architecture.md`](docs/architecture.md#http-api-draft):

```sh
H='X-Requested-With: XMLHttpRequest'
curl -b jar 'http://localhost:8080/api/lists'                                           # my lists
curl -b jar -H "$H" -H 'Content-Type: application/json' -d '{"name":"Compra"}' http://localhost:8080/api/lists   # 201 {id}
curl -b jar -H "$H" -X POST http://localhost:8080/api/lists/join/<shareToken>           # 200 {id}
curl -b jar -i 'http://localhost:8080/api/lists/<id>'                                   # list + ETag; If-None-Match → 304
curl -b jar -H "$H" -H 'Content-Type: application/json' -d '{"type":"text","text":"pan"}' http://localhost:8080/api/lists/<id>/items   # 201 {id}
curl -b jar -H "$H" -H 'Content-Type: application/json' -X PATCH -d '{"section":"bakery"}' http://localhost:8080/api/lists/<id>/items/<itemId>   # 204; null follows the catalog again
```

Each item of `GET /api/lists/<id>` carries `section` (where it is shown) and `sectionOverride` (the section chosen by hand, or `null`), and a product item's `product.section` is its catalog section.

### Receipts API

Each user's receipts (E23): their owner, the users who follow one by its link and the members of the lists it is linked to see, edit, confirm and duplicate it; only the owner deletes, shares and links it. Anyone else gets `404`. The upload is multipart; every write needs `X-Requested-With: XMLHttpRequest`. Full table in [`docs/architecture.md`](docs/architecture.md#http-api-draft):

```sh
H='X-Requested-With: XMLHttpRequest'
curl -b jar -H "$H" -F supermarketId=mercadona -F photo=@ticket.jpg -F listId=<listId> http://localhost:8080/api/receipts   # 202 {id}, being read; listId is optional
curl -b jar 'http://localhost:8080/api/receipts'                                # {pending, confirmed}; ?list=<listId> for one list
curl -b jar 'http://localhost:8080/api/receipts/spending'                       # {months: [{month, totalCents, supermarkets}]}; ?list=<listId> for one list
curl -b jar 'http://localhost:8080/api/receipts/<receiptId>'                    # receipt with role, owner, lines and differenceCents
curl -b jar -o ticket.jpg 'http://localhost:8080/api/receipts/<receiptId>/photo'
curl -b jar -H "$H" -H 'Content-Type: application/json' -X PATCH -d '{"date":"2026-11-14","totalCents":2599}' http://localhost:8080/api/receipts/<receiptId>   # 204
curl -b jar -H "$H" -H 'Content-Type: application/json' -d '{"kind":"product","text":"LECHE ENT.","unit":"units","quantity":6,"amountCents":534}' http://localhost:8080/api/receipts/<receiptId>/lines   # 201 {id}
curl -b jar -H "$H" -H 'Content-Type: application/json' -X PUT -d '{"productId":"<productId>"}' http://localhost:8080/api/receipts/<receiptId>/lines/<lineId>/product   # 204
curl -b jar -H "$H" -X POST http://localhost:8080/api/receipts/<receiptId>/confirm   # 204; 422 without date or total
curl -b jar -H "$H" -X POST http://localhost:8080/api/receipts/join/<shareToken>     # 200 {id}, now followed
curl -b jar -H "$H" -X PUT http://localhost:8080/api/receipts/<receiptId>/lists/<listId>   # 204, owner only
curl -b jar -H "$H" -X POST http://localhost:8080/api/receipts/<receiptId>/duplicate       # 201 {id} of your copy
curl -b jar -H "$H" -X POST http://localhost:8080/api/receipts/<receiptId>/reread          # 202, read again; 404 without the receipt AI
```

A receipt is `reading` until the `worker` service reads it (`docker compose logs worker`), then `draft`, then `confirmed`. Edits of a receipt still being read answer `409`. The worker reads with the AI of `RECEIPT_AI_BASE_URL` when it is set (see [Receipt reading with a local AI](#receipt-reading-with-a-local-ai-optional)), and with the OCR otherwise; it logs who read each receipt (`readBy`) and why a reader failed, never the receipt text. A receipt nobody could read becomes an empty draft to fill in by hand. With `RECEIPT_AI_BASE_URL` set, `POST /api/receipts/<receiptId>/reread` (the review's "Volver a leer") sets a draft back to `reading` and the worker replaces its date, total and lines with a new reading; if that reading gives nothing, the previous draft is kept and `lastRereadFailed` is `true` until the next edit.

### Recipes API

Each user's recipe book, shared by its secret link or by linking a recipe to lists (E18). Anyone who is neither the owner, a recipient nor a user of a linked list gets `404`; every write needs `X-Requested-With: XMLHttpRequest`. Full table and the `GET /api/recipes/{id}` shape in [`docs/architecture.md`](docs/architecture.md#http-api-draft):

```sh
H='X-Requested-With: XMLHttpRequest'
curl -b jar 'http://localhost:8080/api/recipes'                                         # {mine, shared}
curl -b jar -H "$H" -H 'Content-Type: application/json' -d '{"name":"Lentejas"}' http://localhost:8080/api/recipes   # 201 {id}
curl -b jar -H "$H" -X POST http://localhost:8080/api/recipes/join/<shareToken>         # 200 {id}
curl -b jar -i 'http://localhost:8080/api/recipes/<id>'                                 # recipe + ETag; If-None-Match → 304
curl -b jar -H "$H" -H 'Content-Type: application/json' -d '{"type":"product","productId":"<productId>","quantity":2}' http://localhost:8080/api/recipes/<id>/ingredients   # 201 {id}
curl -b jar -H "$H" -X PUT http://localhost:8080/api/recipes/<id>/lists/<listId>        # 204, shared with the list's users
curl -b jar -H "$H" -X POST http://localhost:8080/api/recipes/<id>/duplicate            # 201 {id}
curl -b jar -H "$H" -H 'Content-Type: application/json' -d '{"listId":"<listId>"}' http://localhost:8080/api/recipes/<id>/add-to-list   # {added, alreadyInList, unavailable}
```

Adding a recipe to a list skips the ingredients the list already has unchecked and the unavailable products, so adding it twice adds nothing the second time. Deleting a list, or the recipe's owner leaving it, unlinks the recipe without deleting it; the `worker` does it.

### Suggestions API

Users send suggestions, typed or dictated, which become issues of the product's GitHub repository (E25). The routes answer `404` while suggestions are not configured (see [Suggestions](#suggestions-optional)); `GET /api/auth/me` says whether they are (`suggestionsEnabled`, `voiceNotesEnabled`, and `issueRewriteEnabled` when the issue AI is configured too). Full table in [`docs/architecture.md`](docs/architecture.md#http-api-draft):

```sh
H='X-Requested-With: XMLHttpRequest'
curl -b jar -H "$H" -H 'Content-Type: application/json' -d '{"text":"Ordenar las listas por nombre","type":"change"}' http://localhost:8080/api/suggestions   # 201 {id, issueUrl}
curl -b jar 'http://localhost:8080/api/suggestions'                                     # {items: [{id, title, type, createdAt, issueNumber, issueUrl, status, rewriteStatus}]}
curl -b jar -H "$H" -X POST http://localhost:8080/api/suggestions/<id>/retry   # 202: the issue AI rewrites a failed, active suggestion again
curl -b jar -H "$H" -F 'audio=@note.webm;type=audio/webm' http://localhost:8080/api/suggestions/transcriptions   # {text}
curl -b jar 'http://localhost:8080/api/admin/suggestions?state=closed&page=1'           # ADMIN: {items: [{number, title, type, status, createdAt, issueUrl, author, suggestionId, rewriteStatus}], hasMore}
```

A new suggestion opens a plain issue at once; the `worker` then asks the issue AI to rewrite it in the format of the matching issue template (`docker compose logs worker`). Without that AI the issue stays plain. When it fails, the worker tries again after 1, 2 and 4 minutes; after that the suggestion is *failed* and its author, or an admin, can press "Reintentar" (`POST /api/suggestions/<id>/retry`): `404` for anyone else or without the issue AI, `409` when it is not failed or its issue is closed. GitHub failing, or a retry that cannot be queued, answers `502`.

### Make targets

`make` with no target lists them. They are for the **development stack only**: every target that runs Docker refuses to run when `COMPOSE_FILE` in the root `.env` lists `compose.prod.yaml`. Each one runs the command next to it, so you can also run it by hand:

| Target | What it runs |
| --- | --- |
| `make init` | Sets up a fresh clone (see [Getting started](#getting-started-development)). Safe to run again |
| `make start` | `docker compose up -d --build --wait` |
| `make stop` | `docker compose down` (never removes volumes: the database is kept) |
| `make restart` | `make stop`, then `make start` |
| `make logs` | `docker compose logs -f`; `make logs s=php` follows one service |
| `make shell` | `docker compose exec php sh` |
| `make migrate` | `docker compose exec php bin/console doctrine:migrations:migrate --no-interaction` |
| `make check` | `make check-backend`, `make check-frontend` and `make test-deploy`; runs all three and fails when any fails |
| `make check-backend` | `docker compose exec php composer check` |
| `make test-unit` | `docker compose exec php composer test:unit` |
| `make check-frontend` | `cd frontend && npm run check`, on your machine like CI (fails when Node is missing) |
| `make test-deploy` | `deploy/test.sh` |
| `make unmapped-categories` | `docker compose exec php bin/console app:catalog:unmapped-categories`: the catalog categories that map to "Otros" (see [Categories without a section](#categories-without-a-section)) |
| `make reindex` | `docker compose exec php bin/console app:catalog:reindex-search`: rebuilds the search index and reloads the dictionary (see [Product search](#product-search)) |
| `make ci-scope` | `deploy/ci-scope.sh`: prints which CI jobs your branch runs, compared with `origin/main` (see [Continuous integration](#continuous-integration)); no Docker needed |

### Backend checks

`make check-backend` runs `check` and `make test-unit` runs `test:unit`. Run the others inside the php container (`docker compose exec php composer <script>`):

| Script | What it runs |
| --- | --- |
| `db:test` | Applies pending migrations to the test database |
| `test` | `db:test`, then every PHPUnit suite (Unit, Integration, Functional) |
| `test:unit` | Unit suite only, no I/O |
| `analyse` | PHPStan at max level |
| `deptrac` | Hexagonal layer and context rules |
| `cs` | PHP-CS-Fixer in dry-run mode |
| `check` | All of the above. It must pass before a task is done |

### Frontend checks

The frontend needs Node 26 (see `frontend/.nvmrc`). `make init` installs the dependencies (or run `npm ci` inside `frontend/`). `make check-frontend` runs `check`; run the others with `npm run <script>` inside `frontend/`:

| Script | What it runs |
| --- | --- |
| `test` | Vitest (component and unit tests, MSW for HTTP) |
| `typecheck` | `tsc --noEmit` in strict mode |
| `lint` | ESLint, including the feature boundary rules |
| `format:check` | Prettier in check mode (`format` rewrites the files) |
| `check` | All of the above. It must pass before a task is done |

`npm run dev` starts the Vite dev server on port 5173 (the Docker stack already runs it).

### Deploy scripts

The scripts in `deploy/` (backup, auto-deploy) and the production entrypoint are checked with ShellCheck, and they and the root `Makefile` are tested with bats, both in Docker, so nothing needs to be installed:

```sh
make test-deploy                              # everything (deploy/test.sh)
deploy/test.sh                                # the same
deploy/test.sh deploy/tests/auto-deploy.bats  # one file
```

### End-to-end tests

Playwright runs against a running Docker stack that holds a known catalog, [`backend/tests/Fixtures/e2e/catalog.sql`](backend/tests/Fixtures/e2e/catalog.sql). The journeys expect exactly those products, so run them against a **separate Compose project** with its own database: loading the fixture into your development database would mix it with the real catalog (the fixture only replaces its own `e2e-` rows, but real "leche" products would change the results). Leave the `scheduler` service down, so nothing is ingested from the real supermarkets. Start the `worker` after the migrations: the receipt journey needs it to read the uploaded photo. [`compose.e2e.yaml`](compose.e2e.yaml) adds **`fake-services`**, a small Node server ([`docker/e2e-fake-services/server.mjs`](docker/e2e-fake-services/server.mjs)) that stands in for GitHub, the transcription AI, the issue AI and the receipt AI, and points every `SUGGESTIONS_GITHUB_*`, `TRANSCRIPTION_AI_*`, `ISSUE_AI_*` and `RECEIPT_AI_*` variable at it, so no journey reaches the network (PD-213), even when your `backend/.env.local` sets `RECEIPT_AI_BASE_URL`. Its receipt AI fails every Mercadona reading, so the receipt journey reads with the OCR, and fails only the first reading of any other photo, so the re-read journey gets an OCR draft of the Aldi photo and then a canned reading (PD-241). It keeps the issues in memory, starting with one closed issue "opened by hand", until the container stops; its issue AI fails the first 4 rewrites of a suggestion containing `#falla-la-ia`, and the stack retries after seconds instead of minutes (`ISSUE_AI_RETRY_DELAY_SECONDS=1`), so the retry journey runs in seconds. Run these from the repository root; the paths in `COMPOSE_FILE` are absolute so that Playwright, which runs `docker compose` from `frontend/`, finds them too:

```sh
export COMPOSE_PROJECT_NAME=jolo-market-e2e HTTP_PORT=8081 COMPOSE_FILE="$PWD/compose.yaml:$PWD/compose.e2e.yaml"
docker compose up -d --wait nginx
docker compose exec php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql --default-character-set=utf8mb4 -u"$MYSQL_USER" "$MYSQL_DATABASE"' < backend/tests/Fixtures/e2e/catalog.sql
docker compose exec php bin/console app:catalog:reindex-search   # search reads the index, not the database
docker compose up -d --wait worker
```

The receipt journey expects no receipt memory for the e2e products (PD-67); loading the e2e catalog clears it, so load it again before running that journey a second time.

Install the browser once, then run the suite from `frontend/`:

```sh
npx playwright install chromium
E2E_BASE_URL=http://localhost:8081 npm run test:e2e   # E2E_BASE_URL defaults to http://localhost:8080
npm run test:e2e -- --project=mobile   # only the journeys tagged @mobile, on a 360 px phone viewport
```

The suite logs in as its own admin, `e2e-admin`. On an **empty** database the first journey (onboarding) creates it through the `/setup` page, with a code it gets from `docker compose exec php bin/console app:setup:ensure-code` (so run Playwright from a shell with the same `COMPOSE_PROJECT_NAME`). The onboarding journey can take up to a minute: TOTP codes are single-use, so it waits for a new one before logging in again. It keeps the session and the credentials in your system temp folder (`jolo-market-e2e/`), outside the repository, so later runs reuse them. If the database already has users but those files are gone, the run stops and asks for an empty database.

`docker compose down -v` (with the same `COMPOSE_PROJECT_NAME`) removes that stack and its database.

### Xdebug

Set `INSTALL_XDEBUG=true` in `.env`, rebuild with `docker compose build php`, then choose the mode with `XDEBUG_MODE` (for example `debug` or `coverage`) and run `docker compose up -d`.

Production setup: see [Self-hosting (production)](#self-hosting-production).

### Continuous integration

GitHub Actions ([`.github/workflows/ci.yml`](.github/workflows/ci.yml)) runs on every push:

| Job | What it runs |
| --- | --- |
| Changes | `deploy/ci-scope.sh`: which of the jobs below the branch needs |
| Backend check | `composer check` inside the same php and mysql containers as development |
| Frontend check | `npm run check` on the Node version of `frontend/.nvmrc` |
| Deploy scripts | ShellCheck and the bats tests of `deploy/` and the root `Makefile` (`deploy/test.sh`) |
| Production images | `docker compose -f compose.prod.yaml build`, on pushes to `main` only |
| End-to-end | The Docker stack with `compose.e2e.yaml` (its fake GitHub and AIs) and without the scheduler, migrated and loaded with the e2e catalog, plus `npm run test:e2e`, after both checks pass or are skipped |

On `main` every job runs. On any other branch a job runs only when the branch changes, since its merge-base with `origin/main` (every commit of the pull request, not only the last push), a file that affects it; the others show as **skipped** and CI stays green:

| Changed files | Jobs |
| --- | --- |
| Documentation: `docs/**`, any `*.md`, `.claude/**`, `LICENSE` | None |
| `frontend/**` | Frontend check, End-to-end |
| `backend/**`, `compose.yaml`, `.env.example`, `docker/php/**`, `docker/mysql/**` | Backend check, End-to-end |
| `docker/php/entrypoint.sh` | Backend check, End-to-end, Deploy scripts |
| `docker/nginx/**` | End-to-end |
| `deploy/**`, `Makefile`, `docker/bats/**` | Deploy scripts |
| `.github/workflows/**`, `deploy/ci-scope.sh`, or any file not listed above (for example `compose.prod.yaml`, `.gitignore`) | Every job |

`make ci-scope` prints what your branch would run.

A separate workflow, [`issue-status.yml`](.github/workflows/issue-status.yml), keeps the status of the GitHub issue an epic was requested in up to date (PD-115): creating a `<type>/e<n>-<slug>` branch sets `In progress`, opening its pull request sets `In review`, and opening the pull request of a `docs/e<n>-<slug>` branch (a new epic) sets `Todo`. When the pull request's branch is not an epic branch (for example `claude/<random>`), the epic is taken from the `E<n>` in the PR title and the Conventional Commit type decides: `docs…` → `Todo`, anything else → `In review` (PD-123). It runs `deploy/issue-status.sh`.

## Self-hosting (production)

`compose.prod.yaml` runs the production stack on a single host: nginx with the built SPA, php-fpm with OPcache, the scheduler and MySQL in a named volume. Images are built on the host from this repository; there is no registry. Requirements: Docker with Docker Compose v2, `git`, and about 2 GB of RAM to build the images.

### Install

```sh
git clone https://github.com/joeljoanlopez/jolo-market.git && cd jolo-market
cp .env.example .env
echo "COMPOSE_FILE=compose.prod.yaml" >> .env   # then set the rest: see the reference below
docker compose up -d --build --wait
```

`COMPOSE_FILE=compose.prod.yaml` makes every `docker compose` command (including the ones below) use the production stack; without it they start the development stack. Never list `compose.yaml` in it as well: its bind mounts would hide the code inside the production images.

On start the php container checks the configuration, waits for MySQL, applies the database migrations, builds the search index when it is missing or empty and starts php-fpm. A missing or invalid `INSTANCE_POSTAL_CODE`, `ENABLED_SUPERMARKETS`, `TOTP_ENCRYPTION_KEY`, `TYPESENSE_URL` or `TYPESENSE_API_KEY` stops it with a message that names the variable, and `up --wait` reports the container as unhealthy:

```sh
docker compose logs php     # what failed
docker compose exec php bin/console app:config:check   # once running: check the configuration again
```

### `.env` reference

In production every setting lives in the root `.env`: the code is inside the images, so `backend/.env.local` is not used.

| Variable | Required | Purpose |
| --- | --- | --- |
| `COMPOSE_FILE` | recommended | `compose.prod.yaml`. Required by auto-deploy. |
| `HTTP_PORT` | no | Port nginx listens on (default `8080`). Use `127.0.0.1:8080` to accept only connections from the same host, such as a reverse proxy. |
| `MYSQL_ROOT_PASSWORD`, `MYSQL_DATABASE`, `MYSQL_USER`, `MYSQL_PASSWORD` | yes | MySQL credentials. Set them before the first start: MySQL reads them only when it creates its volume. |
| `APP_SECRET` | yes | Symfony secret: `openssl rand -hex 32`. Compose refuses to start without it. |
| `TOTP_ENCRYPTION_KEY` | yes | Encrypts the TOTP secrets: `openssl rand -base64 32`. Keep it with your backups: changing or losing it forces every user to enroll their device again. |
| `TYPESENSE_API_KEY` | yes | API key of the search service: `openssl rand -hex 32`. Compose refuses to start without it. The search index is rebuilt from MySQL, so it is not in the backups and the key can change at any time. |
| `INSTANCE_POSTAL_CODE` | yes | Spanish postal code whose prices are imported, for example `08001`. |
| `DEFAULT_URI` | yes | Public address of the instance, for example `https://market.example.com`. Activation links start with it. |
| `ENABLED_SUPERMARKETS` | no | Supermarkets to import and show (default `mercadona,aldi,bonpreu`). |
| `INGESTION_SCHEDULE`, `PRICE_HISTORY_PRUNE_SCHEDULE` | no | Cron expressions in Europe/Madrid (defaults `0 5 * * *` and `30 4 * * *`). |
| `PRICE_HISTORY_RETENTION_MONTHS` | no | Months of price history kept (default `24`). |
| `CATALOG_HTTP_USER_AGENT` | no | User-Agent sent to the supermarkets. |
| `TYPESENSE_URL` | no | Address of the search service (default `http://typesense:8108`, the `typesense` service). |
| `RECEIPT_STORAGE_DIR` | no | Folder of the receipt photos inside the containers (default `/var/receipts`, where the `receipts` volume is mounted in `php` and `worker`). Leave it as is unless you mount the volume elsewhere. |
| `RECEIPT_AI_BASE_URL` | no | Base URL of an OpenAI-compatible server with a vision model, which reads receipts before the OCR (see [Receipt reading with a local AI](#receipt-reading-with-a-local-ai-optional)). Empty (the default) means OCR only. **Point it only at an AI you run:** the receipt photos are sent there. |
| `RECEIPT_AI_MODEL` | with the AI | Name of the vision model on that server, for example `qwen3.5-vision:2b`. |
| `RECEIPT_AI_API_KEY` | no | Sent as `Authorization: Bearer <key>` when set; Ollama needs none, Open WebUI does. |
| `RECEIPT_AI_TIMEOUT_SECONDS` | no | How long one receipt may take before the OCR reads it instead (default `120`). |
| `SUGGESTIONS_GITHUB_TOKEN` | no | Fine-grained GitHub token with **Issues: read and write** on one repository (see [Suggestions](#suggestions-optional)). Empty (the default) turns suggestions off. |
| `SUGGESTIONS_GITHUB_REPOSITORY` | with the token | `owner/name` of the repository where suggestions become issues. |
| `SUGGESTIONS_GITHUB_API_URL` | no | GitHub API address (default `https://api.github.com`). Change it only for GitHub Enterprise or a test double. |
| `TRANSCRIPTION_AI_BASE_URL` | no | Base URL of an OpenAI-compatible server with a speech-to-text model (`POST <base URL>/audio/transcriptions`). Empty (the default) turns voice notes off. **The audio is sent there.** |
| `TRANSCRIPTION_AI_MODEL`, `TRANSCRIPTION_AI_API_KEY` | with the AI | Model name (for example `whisper-1`) and optional Bearer key. |
| `TRANSCRIPTION_AI_TIMEOUT_SECONDS` | no | How long one transcription may take (default `120`). |
| `ISSUE_AI_BASE_URL` | no | Base URL of an OpenAI-compatible server (`/chat/completions` with `json_schema`) that rewrites suggestions in the format of the issue templates. Empty (the default) leaves the issues plain. **The suggestion text is sent there.** |
| `ISSUE_AI_MODEL`, `ISSUE_AI_API_KEY` | with the AI | Model name and optional Bearer key. |
| `ISSUE_AI_TIMEOUT_SECONDS` | no | How long one rewrite attempt may take (default `300`); it runs in the `worker`, so nobody waits for it. A failed attempt is retried 3 times (after 1, 2 and 4 minutes) and then the suggestion can be retried by hand. |
| `ISSUE_AI_RETRY_DELAY_SECONDS` | no | Wait before the first automatic retry of a failed rewrite (default `60`); each next one waits twice as long, so 1, 2 and 4 minutes by default. |
| `SYMFONY_TRUSTED_PROXIES` | behind a proxy | `private_ranges` when a reverse proxy on the same host forwards to nginx (see below). |
| `AUTO_DEPLOY` | no | `true` turns on [auto-deploy](#auto-deploy-optional). |

### Receipt reading with a local AI (optional)

Receipts are read by Tesseract OCR, inside the php image, with a parser for Mercadona, Bonpreu i Esclat and Aldi. You can also point the instance at a **vision model you run yourself** on any OpenAI-compatible server (`POST <base URL>/chat/completions` with `response_format` `json_schema`): the worker then asks it first and uses the OCR only when the AI is not configured, fails, times out or answers with JSON that breaks the receipt rules, or when its answer does not add up and the OCR's does (PD-112, PD-153). Receipts of other supermarkets can only be read by the AI.

| Server | `RECEIPT_AI_BASE_URL` | `RECEIPT_AI_API_KEY` |
| --- | --- | --- |
| Ollama on the same host | `http://host.docker.internal:11434/v1` | empty |
| Open WebUI in front of Ollama | `https://<your Open WebUI>/api` | an API key from Open WebUI (Settings → Account) |
| llama.cpp, vLLM, LM Studio | its OpenAI-compatible base URL, ending before `/chat/completions` | if the server asks for one |

Set `RECEIPT_AI_MODEL` to a model that accepts images. A small model is fast but makes mistakes the review has to fix; a receipt took 25–50 s with a 2B model on the product owner's server. In development these variables go in `backend/.env.local`; in production, in the root `.env`. Restart `worker` after changing them.

**Privacy:** the receipt photo, resized to 1600 px and without metadata, is sent to that URL. The URL is not checked, so point it only at an AI that runs on hardware you control; a hosted AI would receive every receipt photo.

### Suggestions (optional)

Users can send suggestions from the app, typed or as a voice note, and each one becomes an issue of a GitHub repository (E25). To turn them on:

1. Create a **fine-grained personal access token** on GitHub (Settings → Developer settings → Personal access tokens → Fine-grained tokens) limited to **only the repository** that receives the suggestions, with the repository permission **Issues: Read and write** and nothing else. Put it in `SUGGESTIONS_GITHUB_TOKEN` and the repository in `SUGGESTIONS_GITHUB_REPOSITORY` (`owner/name`).
2. Make sure the repository has the labels `enhancement`, `change`, `bug` and **`suggestion`** (the label of a suggestion with no type yet). GitHub does not create a label when an issue uses it, so create the missing ones in Issues → Labels (this repository already has the first three).
3. Optionally, set `ISSUE_AI_*` so the worker rewrites each new issue in the format of the issue forms of [`.github/ISSUE_TEMPLATE/`](.github/ISSUE_TEMPLATE/) (a failed rewrite is retried 3 times, then shows "Reintentar" in the app), and `TRANSCRIPTION_AI_*` to turn on voice notes. Both use any OpenAI-compatible server, like the receipt AI.
4. Restart `php` and `worker`.

**Privacy:** the suggestion text is sent to GitHub and to `ISSUE_AI_BASE_URL`, and the voice note audio to `TRANSCRIPTION_AI_BASE_URL`. The URLs are not checked; when those AIs are not yours (for example a hosted Whisper), the text and the audio leave your server (PD-206). The audio is never stored. The token and the AI keys are never logged.

### First start

1. Open the app, go to `/setup` and enter the one-time setup code from the logs (it changes on every start of php until the first user exists):

   ```sh
   docker compose logs php | grep "Setup code"
   ```

   That creates the first admin, who then sets a password and enrolls a TOTP device through the activation link. See [First admin](#first-admin).

2. Import the catalogs once instead of waiting for the scheduler. The command prints one row per supermarket with its status, and the runs are also logged as JSON on the `ingestion` channel:

   ```sh
   docker compose exec php bin/console app:catalog:ingest
   docker compose logs scheduler   # scheduled runs, later on
   ```

### Reverse proxy and TLS

The stack speaks plain HTTP. Put a reverse proxy with TLS in front of it, publish nginx only on the loopback interface and let Symfony trust the forwarded headers, so it sees the real client address (login rate limit) and HTTPS (secure cookies):

```sh
# .env
HTTP_PORT=127.0.0.1:8080
DEFAULT_URI=https://market.example.com
SYMFONY_TRUSTED_PROXIES=private_ranges
```

With [Caddy](https://caddyserver.com/), which gets and renews the certificate by itself, the whole `Caddyfile` is:

```caddyfile
market.example.com {
    reverse_proxy 127.0.0.1:8080
}
```

Any other proxy works the same way if it sets `X-Forwarded-For` and `X-Forwarded-Proto`.

### Restricting access

The instance is closed (PD-9): every API route except health, login, activation and first-admin setup needs a user logged in with TOTP, and there is no sign-up. To keep it away from the internet as well:

- Leave it on your LAN or a VPN (WireGuard, Tailscale): keep `HTTP_PORT` on a private address and do not forward the port on your router.
- Or allow only some addresses in the reverse proxy, for example in Caddy:

  ```caddyfile
  market.example.com {
      @blocked not remote_ip 192.168.1.0/24 100.64.0.0/10
      respond @blocked 403
      reverse_proxy 127.0.0.1:8080
  }
  ```

Do the first-admin setup before exposing the instance: until the first user exists, anyone with the setup code from the logs can create the admin.

### Upgrade

```sh
deploy/backup.sh          # first, a backup
git pull --ff-only
docker compose up -d --build --wait
docker image prune -f     # remove the old images
```

The php container applies new migrations when it starts. [Auto-deploy](#auto-deploy-optional) does the same after every merge to `main` with a green CI.

**Upgrading to receipts (E10):** the stack gains a `worker` service, which reads uploaded receipts and removes the receipts of deleted lists, and a `receipts` volume with the photos. Nothing needs to be set: `docker compose up -d --build --wait` creates both. Back up the photos with the database from then on (below).

**Upgrading to personal receipts (E23):** a migration gives every stored receipt an owner (its uploader, or the list's owner when the uploader had left the list) and links it to its list when the list still exists (PD-187, PD-192). Nothing needs to be set. From then on the worker unlinks receipts from deleted lists instead of removing them.

**Upgrading to the Typesense search (E16):** the stack gains a `typesense` service that needs `TYPESENSE_API_KEY` in the root `.env`. Add it before pulling (`echo "TYPESENSE_API_KEY=$(openssl rand -hex 32)" >> .env`): without it Compose refuses to start, and so does auto-deploy. The php container builds the search index on its first start.

### Backup and restore

`deploy/backup.sh` dumps the database (`mysqldump --single-transaction`, without stopping the app) to `backups/jolo-market-<UTC timestamp>.sql.gz` and archives the receipt photos of the `receipts` volume to `backups/jolo-market-<same timestamp>-receipts.tar.gz`, or writes both to the folder you pass. When either part fails it writes neither and exits with `1`. Keep the backups, and your `.env` (`TOTP_ENCRYPTION_KEY` above all), away from the server. For daily backups, a crontab line such as:

```sh
0 3 * * * /path/to/jolo-market/deploy/backup.sh >> "$HOME/jolo-market-backup.log" 2>&1
```

To restore, stop the services that write, load the dump (it replaces every table), unpack the photos of the same backup into the `receipts` volume and start them again:

```sh
docker compose stop php scheduler worker
gunzip -c backups/jolo-market-20261113T030000Z.sql.gz \
  | docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -u"$MYSQL_USER" "$MYSQL_DATABASE"'
docker compose run --rm --no-deps -T --entrypoint tar php -xzf - -C /var/receipts \
  < backups/jolo-market-20261113T030000Z-receipts.tar.gz
docker compose up -d --wait
```

Restore the dump and the photos of the same timestamp together: a receipt whose photo is missing still opens, without its photo.

On a new server, install as above with the same `.env` first, then restore.

### Switching from the development stack

Both stacks share the project name and the `mysql-data` volume, so the database is kept. Move every value of `backend/.env.local` that production needs (see the reference above) to the root `.env`, add `COMPOSE_FILE=compose.prod.yaml`, and run `docker compose up -d --build --remove-orphans --wait` (`--remove-orphans` removes the Vite `frontend` container). Never run `docker compose down -v`: it deletes the database. Users log in once more after the switch: development kept sessions inside the container, production keeps them in the `php-sessions` volume.

## Requesting features, changes and fixes

Open an issue with one of the forms in [`.github/ISSUE_TEMPLATE/`](.github/ISSUE_TEMPLATE/) (PD-89). Their text is Spanish (PD-88).

| Form | Use it when | Label |
| --- | --- | --- |
| Nueva funcionalidad | The app does not do something yet | `enhancement` |
| Cambio de funcionamiento | Something works as decided but should work differently | `change` |
| Bug | Something does not work as decided | `bug` |

Blank issues are still allowed for quick notes. Feature and change requests become epics with `/new-epic` (see [`docs/epics/`](docs/epics/README.md)). An epic is implemented with `/implement-epic E<n>`, which asks the open questions first and opens one pull request for the whole epic (PD-106).

## Development principles

- **TDD always**: red → green → refactor. No production code without a failing test first.
- **Hexagonal architecture**: the domain depends on nothing; frameworks live at the edges.
- **English only** in code, identifiers, comments, commit messages and technical docs.
- **Ask, don't assume**: any undefined case found during implementation is raised as a question before it is coded.

See [`AGENTS.md`](AGENTS.md) for the full rules.

## Disclaimer

This is a personal project, not affiliated with any supermarket. Prices are taken from each chain's public online store and may differ from in-store prices. Check each source's terms of use before running ingestion.

## License

See [LICENSE](LICENSE).
