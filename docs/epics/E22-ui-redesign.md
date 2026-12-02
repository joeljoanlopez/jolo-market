# E22 — UI redesign

**Goal:** any user finds the app easy to use on a phone and on a PC. A clear navigation (a bottom tab bar on phones, a top bar on PCs), two-column layouts where the width allows it, compact rows with thumb-sized controls and a less flat look (elevation, layered surfaces, icons, empty states) replace today's single narrow column of text links and bordered boxes. The design system, the shell and four key screens are redesigned: home / my lists, the open list, search and the product page. Receipts, profile, administration and login inherit the new base.

Related decisions: PD-8, PD-15, PD-20, PD-22, PD-33, PD-48, PD-74, PD-75, PD-76, PD-77, PD-79, PD-80, PD-81, PD-84, PD-86, PD-92, PD-93, PD-97, PD-117, PD-120, PD-154, PD-155, PD-156, PD-157, PD-158, PD-159, PD-160, PD-161, PD-162, PD-163, PD-164, PD-167, PD-168.

Mockups agreed with the product owner on 2026-12-02 (home, open list, search and menus, on a phone and on a PC, light and dark). The shell and the open list build on [E14](E14-list-sections.md) (sections), which is merged.

## Acceptance criteria

- Below the `md` breakpoint the logged-in app shows a fixed bottom bar with Listas, Buscar and Perfil, the current one marked; from `md` up it shows a top bar with the same entries and a search field. The entries go to `/`, `/search` and `/profile` (PD-155).
- The avatar opens a user menu with the user name, the theme choice (Sistema, Claro, Oscuro), Perfil, Administración only for an `ADMIN`, and Salir. The theme choice still persists and still applies without flashing (PD-155, PD-74, PD-75, PD-76).
- `/login`, `/setup` and `/activate/:token` show no navigation (PD-155).
- Every control used on a phone is at least 44 px high and wide, and no screen scrolls horizontally at 360 px, except the supermarket chips, which scroll on their own (PD-158).
- Cards and menus are elevated with theme shadow tokens in both themes, on a `surface` background; every text/background pair still reaches AA in both themes (PD-158, PD-77).
- Icons come from one `Icon` atom backed by `lucide-react`; an icon-only control has an accessible name (PD-157).
- Home shows each list as a card with its name, role and "x de y comprados" with a progress bar; a list without items shows "Lista vacía" without a bar; a fully checked list shows a full bar and a "Completa" badge; with no lists it shows an empty state with the "Crear mi primera lista" action (PD-160, PD-158).
- `GET /api/lists` returns `checkedCount` in every summary (PD-160).
- From `md` up, the open list shows its items on the left and a sticky side panel on the right with the pending total per supermarket, the members, the share-link action and the receipts entry. Below `md`, it is stacked and the pending total is a fixed bar above the bottom navigation that expands to the per-supermarket breakdown (PD-156).
- A list row shows the checkbox, image, name, quantity and price, with brand and supermarket in a secondary line. Changing the section, opening the product and removing the item are in the row's "⋯" menu: a bottom sheet below `md`, a dropdown from `md` up. The menu is reachable and closable with the keyboard, and Escape returns the focus to the "⋯" button (PD-159, PD-117).
- Everything the list did before keeps working in the new layout: add with suggestions, check, filter by supermarket in the URL, sections, polling, share and members (PD-80, PD-84, PD-92).
- From `md` up, search shows filters on the left and a grid of results on the right. Below `md`, the filters are chips that scroll horizontally. The cheapest product of each unit is highlighted (PD-33, PD-156).
- The product page and its price history chart use the new cards and fit a phone without horizontal scroll.
- Receipts, profile, administration and the login flow render correctly inside the new shell, in both themes.
- Playwright has a phone-viewport project that runs only the journeys of this epic and they pass (PD-161).
- All new copy is Spanish in `es.json` (PD-8).

## Tasks

The epic is delivered in five phases, one pull request each (PD-162). Each phase leaves `main` green. Ask the product owner before opening the first pull request, because it is an exception to "one pull request per epic".

### A. Design system and shell (frontend)

Phase A is delivered in its own pull request (PD-162). The end-to-end specs `onboarding` and `theme` were updated to the user menu; the full journeys and the phone project come in phase E (E22.22, E22.23).

- [x] E22.1 Add the elevation tokens to `frontend/src/index.css` (three shadow levels, light and dark) and the larger radius used by cards and sheets (PD-158). Extend the contrast test in `shared/ui/theme.test.ts` so every elevated surface pair (`foreground` and `muted` on `surface` and on `background`) reaches 4.5:1 in both themes. If a current pair fails, stop and ask before changing a color.
- [x] E22.2 Add `lucide-react` with a pinned version and the `shared/ui/atoms/Icon` atom: sizes `sm`, `md` and `lg` as `cva` variants over the spacing tokens, `aria-hidden` by default, an accessible `label` when the icon is the only content (PD-157). Test the sizes, the default `aria-hidden` and the label.
- [x] E22.3 Add a `Card` atom with `cva` variants (`flat`, `elevated`, `interactive`) and replace the repeated `rounded-lg border border-border bg-background` class combinations in the key screens with it as each phase touches them (PD-158). Test that each variant renders its classes and that `interactive` is focusable when it is a link.
  - Note: phase A only adds the atom; no key screen is touched yet, so the existing class combinations are replaced in phases B to D, as each screen is redesigned.
- [x] E22.4 Add an `EmptyState` molecule with an icon, a title, an optional description and an optional action (PD-158). Test that the action is rendered and fires its handler.
- [x] E22.5 Add the `Sheet` (bottom sheet) and `Menu` (dropdown) molecules and an `ActionMenu` organism that renders one or the other by viewport: below `md` a sheet, from `md` up a dropdown (PD-159). The viewport is read through a small port like `SystemColorScheme` in the theme feature, so tests use a fake. Test: it opens from its button, closes with Escape, with a click outside and after choosing an action, returns the focus to the button, moves between actions with the arrow keys and traps the focus while the sheet is open.
- [x] E22.6 Add the `BottomNav` and `TopNav` organisms: Listas (`/`), Buscar (`/search`) and Perfil (`/profile`), the current route marked with `aria-current="page"`; `BottomNav` is visible only below `md` and `TopNav` from `md` up, which also holds a search field that submits to `/search?q=` (PD-155, PD-163). Each entry is at least 44 px. Add the copy to `es.json`. Test the entries, the current marker and the search submit.
- [x] E22.7 Add the `UserMenu` in `features/auth` and its container: an avatar with the user's initials that opens a menu with the user name, the theme choice (Sistema, Claro, Oscuro, reusing `useThemePreference`), Perfil, Administración only when the user is an `ADMIN` (PD-15) and Salir (reusing `useLogout`, keeping its failure message). Replace `SessionMenu` and the header `ThemeSelect` with it, and remove what becomes unused (PD-155, PD-76). Test with `FakeAuthGateway`: an `ADMIN` sees Administración and a `USER` does not; choosing a theme updates `data-theme` and the stored choice; Salir logs out.
- [x] E22.8 Rebuild `AppShell`: the top bar from `md` up, a compact mobile top bar with the app name and the avatar plus the `BottomNav` below `md`, a content area with a wide width for home, the open list and search and a comfortable narrow one for forms, and no navigation on `/login`, `/setup` and `/activate/:token` (PD-155). Add `viewport-fit=cover` to `frontend/index.html` and the safe-area padding to the bottom bar. Test in `App.test.tsx` that the navigation shows for a logged-in user and not on the three public pages.

### B. Home (backend and frontend)

- [x] E22.9 Add `checkedCount` to `MyListSummary` and make `GetMyListsHandler` count the checked items of each list (PD-160). Test with the in-memory fakes: a list with some checked items, one with none, one empty and one fully checked.
- [x] E22.10 Return `checkedCount` from `GET /api/lists` (`ListsController`, `ListJson`). Test the endpoint, and update the `GET /api/lists` row of `docs/architecture.md` and the README endpoint example in the same change (PD-160).
- [x] E22.11 Add `checkedCount` to the frontend `ListSummary`, its API mapping and `FakeShoppingLists` (PD-160). Test the mapping.
- [x] E22.12 Redesign `HomePage` and `MyListsList`: a greeting with the username, a prominent search field, a "Nueva lista" button that reveals the create form with its field focused (PD-164), and the lists as cards in a one-column stack on a phone and a three-column grid from `md` up, each with name, role and "x de y comprados" with a progress bar (PD-160). A list without items shows "Lista vacía" and no bar; a fully checked list shows a full bar and the "Completa" badge. With no lists, show the `EmptyState` with "Crear mi primera lista". Add the copy to `es.json`. Test each state in `MyListsContainer`.

### C. Open list (frontend, after E14)

- [x] E22.13 Add the list page layout: a header with the breadcrumb, the name, the owner and the progress, and the share action as an icon button on a phone; from `md` up two columns, with the items on the left and a sticky side panel on the right (PD-156). Move the members, the share-link action and the receipts entry (`renderListExtras`) into the panel, and show the panel's content below the items on a phone. Test that every one of them is still reachable in both layouts.
- [x] E22.14 Redesign `SupermarketTotals`: the side panel shows the pending total and a row with a colored bar per supermarket; on a phone it is a fixed bar above the bottom navigation with the pending total that expands to the same breakdown, keeping the "left out of the total" note for unpriced items (PD-156, PD-120). Test the totals, the expansion and the note.
- [x] E22.15 Redesign `ListItemRow`: a compact row with the checkbox, the image (PD-97), the name, the quantity, the price and a secondary line with brand and supermarket, in cards per section with the section header and its count, and the checked items folded in a "Comprado" group at the end (PD-159, PD-93). Remove the inline section select. Keep the unavailable marker (PD-22) and the product link (PD-48). Test the row content, the folded group and that checking still updates the totals.
  - Note: the "Comprado" group starts collapsed and shows its count (PD-167); each section is an elevated card with its header and item count.
- [x] E22.16 Add the row's "⋯" `ActionMenu` with "Cambiar de sección", "Ver producto" (only for a known product) and "Quitar de la lista" (PD-159). "Cambiar de sección" shows the section choices with the current one marked and, for a product, "Automática" (PD-92). Test each action, including that the section change calls the same API as before, and the keyboard behavior.
- [x] E22.17 Make the add-item field stay at the top of the list on a phone and restyle the supermarket chips (colored dot, total, horizontal scroll on a phone), keeping the URL parameter and the suggestions of E12 (PD-80, PD-84, PD-86). Test that the suggestions, the focus after adding (PD-81) and the filter in the URL still work.

### D. Search and product page (frontend)

Phase D is delivered in its own pull request (PD-162).

- [x] E22.18 Redesign `SearchPageContainer`: from `md` up, a filters column (supermarket) and a three-column grid of product cards; on a phone, the chips row (scrolling horizontally) and one card per product with its add action (PD-156). Keep the URL as the source of truth (`q`, `supermarket`, `page`) and the loading, empty, approximate and error states. Test the filter, the paging and every state.
  - Note: the supermarket filter is now a group of pressed chips ("Todos" first) instead of a select, in a `Filtros` aside beside the results from `md` up. The add-to-list actions of the shopping-list feature are 44 px high.
- [x] E22.19 Redesign `ProductCard`, `PriceTag` and `SupermarketBadge`: more weight on the price and the unit price, the cheapest of each unit highlighted with a border and the "Más barato" label (PD-33), and the add action at least 44 px. Test the highlight and the label.
- [x] E22.20 Redesign the product page (`ProductDetailView`, `PriceSummary`, `PriceHistoryPanel`, `PriceHistoryChart`, the period selector) with the new cards and a full-width chart that fits a phone, with the period selector reachable with a thumb (PD-158). Test the layout hooks that exist today (period change, summary) and add one for the unavailable product state.

### E. The rest, journeys and docs

- [x] E22.21 Give the receipts pages, the profile, the administration pages and the login, setup and activation forms the new `Card`, `EmptyState` and button sizes, with no change of structure (PD-154). Test that each page renders inside the shell, and fix any control smaller than 44 px or overflow found at 360 px.
- [x] E22.22 Add the phone project to `frontend/playwright.config.ts` (a phone viewport, same authenticated state) that runs only the files tagged for it (PD-161), and keep the desktop project as it is. Test that the existing suite is unchanged.
- [x] E22.23 Add the journeys, in the phone project and, where it applies, on desktop: navigate between Listas, Buscar and Perfil with the bottom bar and the top bar; open the user menu, change the theme and log out; create a list, add an item, check it and see the pending total drop; open the row menu, change an item's section and remove it; search for a product and add it to a list (PD-155, PD-159, PD-161). Update the selectors of the existing journeys (`home`, `lists`, `search`, `theme`) that the redesign changes.
- [x] E22.24 Update `docs/architecture.md` (Frontend structure: the shell, the new shared components, the tokens, the user menu; the `GET /api/lists` row) and the README (navigation, list cards and the phone Playwright project). Set E22 to `Done` in `docs/epics/README.md`.
