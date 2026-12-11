# E26 — Options sheet on the phone

**Goal:** on a phone, any user reaches the actions of a list, a recipe and a receipt (add to a list, share, members, linked lists, the "Recetas" and "Tickets" links…) with one tap from the page header, instead of scrolling past every item, ingredient or line to the side panel stacked at the end. The side panel opens in a bottom sheet from a "⋯" button; on a PC the page does not change. Requested in [issue #114](https://github.com/joeljoanlopez/jolo-market/issues/114).

Related decisions: PD-156, PD-159, PD-161, PD-168, PD-173, PD-180, PD-189, PD-201, PD-219, PD-220, PD-221, PD-222.

## Acceptance criteria

- Below `md`, the header of `/lists/:listId`, `/recipes/:id` and `/receipts/:id` shows an icon-only "⋯" button, 44 px, with the accessible name "Opciones"; from `md` up it is not shown (PD-219).
- The "⋯" button opens a bottom sheet titled "Opciones" with the whole side panel of the page: for a list the "Recetas" and "Tickets" links, the share link, the members and the delete / leave action; for a recipe "Añadir a la lista", sharing, recipients and the other actions; for a receipt its linked lists, sharing and actions (PD-219).
- Below `md`, the side panel is no longer rendered after the items, ingredients or lines (PD-219).
- From `md` up, the sticky side panel of the three pages is unchanged (PD-156, PD-219).
- The owner's share icon in the list header and the list's fixed pending-total bar keep working on a phone (PD-168, PD-156).
- An action that stays on the page keeps the sheet open with its result visible ("Ver la lista" after adding a recipe, "Enlace copiado", a linked list checked) (PD-220).
- The sheet closes with "Cerrar", a tap on the backdrop or Escape, and the focus returns to the "⋯" button; it also closes when an action opens another page ("Ver la lista", "Nueva lista", "Recetas", "Tickets") (PD-220).
- Playwright's phone project runs a journey that adds a recipe to a list from its "⋯" sheet, opens a list's receipts from its sheet and links a receipt to a list from its sheet, and the mobile journeys of E22 still pass (PD-221).
- All new copy is Spanish in `es.json` (PD-8).

## Tasks

### Frontend (shared UI)

- [x] E26.1 Add the `shared/ui/organisms/OptionsSheet` organism: an icon-only "⋯" button (44 px, `aria-label` "Opciones", `aria-haspopup="dialog"`, `aria-expanded`) that opens the `Sheet` molecule titled "Opciones" with its children and a "Cerrar" button. It renders nothing from `md` up (`useIsDesktop`). Closing by "Cerrar", the backdrop or Escape returns the focus to the "⋯" button; it exposes a way for its content to close it when an action leaves the page (PD-219, PD-220). Add the Spanish copy to `es.json` (reuse existing keys such as "Cerrar" where they fit). Test, with the fake `Viewport`: the button only on a phone, opening shows the children, each way of closing hides them and focuses the button, an action inside does not close it.

### Frontend (pages)

- [x] E26.2 `ListPageContainer`: below `md`, render the content of the side panel ("Recetas" and "Tickets" links, share link, `MembersPanel`, `ListActions`) inside an `OptionsSheet` placed in the `ListHeader`, next to the owner's share icon (PD-168), and stop rendering the `aside` after the items; from `md` up keep the sticky `aside` as it is. The fixed pending-total bar does not change (PD-156, PD-219). Test: on a phone the panel is not after the items and is in the sheet, the share icon still copies the link, "Tickets" closes the sheet and opens `/receipts?list=<listId>`; on a PC the `aside` is unchanged and there is no "⋯".
- [x] E26.3 `RecipePageContainer`: below `md`, render the side panel (`AddToListPanel`, `ShareLinkField`, `RecipientsPanel`, `ListTogglesPanel` and the other actions, as each one shows today for the user's role and the recipe's status, PD-197) inside an `OptionsSheet` in the `RecipeHeader`, next to "Renombrar" (hidden while the rename form is open, PD-222), and stop rendering the `aside` after the ingredients; from `md` up keep it as it is (PD-219). Test: on a phone, adding the recipe to a chosen list keeps the sheet open with the result and its "Ver la lista" link (PD-180, PD-220), "Nueva lista" opens the new list (PD-201); on a PC the `aside` is unchanged and there is no "⋯".
  - Note: "Nueva lista" (PD-201) does not exist yet: E24.22 adds it. The product owner chose to leave its test to E24.22 (a note there asks it to close the sheet through `OptionsSheet`'s `close`, PD-220); the "Nueva lista" mentions of the acceptance criteria apply from then.
- [x] E26.4 `ReceiptPageContainer`: below `md`, render `ReceiptPanel` (linked lists, sharing, actions) inside an `OptionsSheet` in the receipt header, next to its title, and stop rendering it after the lines; from `md` up keep it as it is (PD-219). Test: on a phone, linking the receipt to a list from the sheet keeps it open with the list checked (PD-220); on a PC the panel is unchanged and there is no "⋯".

### End to end

- [x] E26.5 Add a journey tagged `@mobile` (PD-221): on a phone, open a recipe, add it to a list from its "⋯" sheet and follow "Ver la lista"; on that list open "Tickets" from its sheet; open a receipt and link it to a list from its sheet. Update any existing `@mobile` journey of `redesign.spec.ts` that reached the side panel below the items, and check that the desktop journeys of lists, recipes and receipts still pass.
  - Note: the journey is `e2e/options-sheet.spec.ts`. No `@mobile` journey of `redesign.spec.ts` reached a side panel, so none changed. Like the E22 journeys, the desktop project runs it too, against the panel on the right.

### Docs

- [ ] E26.6 Update `docs/architecture.md` (frontend structure: the `OptionsSheet` organism and the phone layout of `ListPageContainer`, `RecipePageContainer` and `ReceiptPageContainer`, which today say the `aside` follows the items below `md`) and set E26 to `Done` in the epic index.
