# E23 — Receipts belong to a user

**Goal:** a receipt belongs to the user who uploads it, like a recipe, instead of to a shopping list. The owner keeps it in their own receipts, shares it with a secret link and links it to the lists they are in, so the recipients and the members of those lists see it, edit it, confirm it and duplicate it into a receipt of their own. Spending is shown per user and per linked list. Requested in [issue #103](https://github.com/joeljoanlopez/jolo-market/issues/103).

Delivered in two pull requests (PD-191): phase A is the backend, the migration and the API (E23.1 to E23.16), phase B the frontend, the end-to-end journey and the remaining docs (E23.17 to E23.29).

Related decisions: PD-15, PD-36, PD-43, PD-64, PD-65, PD-67, PD-68, PD-129, PD-130, PD-136, PD-137, PD-139, PD-163, PD-170, PD-172, PD-173, PD-179, PD-182, PD-183, PD-184, PD-185, PD-186, PD-187, PD-188, PD-189, PD-190, PD-191. PD-63 is replaced and PD-70 amended. Open questions: none.

## Acceptance criteria

- Any logged-in user uploads a receipt from `/receipts` without choosing a list, with the supermarket and photo rules of today (PD-64, PD-68); they are its owner (PD-182).
- The owner shares a receipt with a secret link. A logged-in user who opens it gets the receipt saved as shared; opening it again, or opening the link of their own receipt, changes nothing. An unknown or regenerated link answers `404`. A recipient can stop following the receipt and follow it again with the link (PD-182).
- The owner links a receipt to any number of lists they own or have joined, and unlinks it. The owner and the members of a linked list get it; someone who joins the list later gets it; someone who leaves or is removed loses it unless they follow it by link; a member cannot stop following a receipt reached only through a list (PD-183).
- Deleting a list unlinks its receipts without deleting them; so does the receipt's owner leaving the list or being removed from it (PD-183).
- The owner, recipients and list members see, edit and confirm the receipt and duplicate it. Only the owner deletes it, links or unlinks it, regenerates its link and removes recipients; for the others these answer `404` (PD-184).
- Anyone who is neither owner, recipient nor member of a linked list gets `404` for the receipt and its photo (PD-182, PD-15).
- "Duplicar" creates a receipt owned by the user with a copy of the photo, the same supermarket, date, total, lines, links, suggestions and status, not shared and not linked, and opens it. A receipt still being read cannot be duplicated (`409`) (PD-186).
- `/receipts` shows "Por revisar" (reading and drafts, newest upload first) and "Confirmados" (newest date first), own and shared together; a shared row shows the owner's username and, for list access, the list. It refreshes while a receipt is being read (PD-190).
- `/receipts` shows the personal spending: every confirmed receipt the user can access, each counted once, per month and supermarket, except a receipt the user owns a copy of (PD-185, PD-186).
- A list page has a "Tickets" link in its side panel that opens `/receipts?list=<listId>`, which shows only the receipts linked to that list and the list's spending, with a link to all receipts; a receipt uploaded there is linked to that list at once. The old receipts section of the list page is gone (PD-189).
- "Tickets" is the third entry of the bottom and top bars, and the receipt pages mark it; the old URL `/lists/:listId/receipts/:receiptId` redirects to `/receipts/:receiptId` (PD-188).
- Existing receipts are owned by their uploader and stay linked to their list; when the uploader is no longer in that list, the list's owner owns them. Each gets a share link (PD-187).
- Reading, reviewing, linking lines to products and the link memory behave as before (PD-65, PD-67, PD-130).
- All new copy is Spanish in `es.json` (PD-8).

## Tasks

The `Receipts` context stops depending on a list for ownership. Like `Recipes` (E18), it reaches ShoppingList only through ports of its Application layer: `UserLists` for the lists a user is in and `ListAccess` for one list. The reader, the parsers, the AI, the link memory and the line editing do not change (a technical choice, no new decision).

### Domain (Receipts)

- [ ] E23.1 Change the `Receipt` aggregate from `listId` + `uploaderId` to an `ownerId`, a `shareToken`, `Recipient`s (userId + joinedAt, owner excluded) and a set of linked `ListId`s, as `Recipe` does (PD-182, PD-183). `upload` takes the owner and the share token and starts unlinked. Test through its public methods: `join` is idempotent and a no-op for the owner; `leave` removes a recipient and the owner cannot leave; `removeRecipient`; `regenerateShareToken` keeps the recipients; a removed recipient can join again; `linkToList` and `unlinkFromList` are idempotent.
- [ ] E23.2 Add `duplicate(newId, ownerId, shareToken, now)` to `Receipt`: a new receipt owned by the duplicator with the same supermarket, photo type, date, total, lines (new line ids, same links and suggestions), `readBy` and status, no recipients, no linked lists, and `duplicatedFrom` set to the source id. Duplicating a `READING` receipt is `ReceiptStillReading` (409) (PD-186). Test each part.
- [ ] E23.3 Change the `ReceiptRepository` port: drop `findByList` and `removeByList`, add `findByShareToken`, `findAccessibleBy(userId, listIds)` (owned, followed or linked to one of those lists) and `findLinkedToList(listId)`; keep `save` with the version check, `remove` and `findById`. Update the in-memory fake. Add a `copy(from, to)` to `ReceiptPhotoStorage` and its fake.

### Application (Receipts)

- [ ] E23.4 Replace the Receipts port `ListAccess` with the ports used by Recipes: `UserLists` (the lists the actor owns or has joined, with their names, and whether they can access one) and `ShareTokenGenerator`, each with a fake. Add a `ReceiptAccess` service: the actor reaches a receipt when they own it, follow it or are in one of its linked lists; anyone else gets `ReceiptNotFound` (404), and owner-only checks give `ReceiptNotFound` too (PD-182, PD-184, PD-15).
- [ ] E23.5 Change `UploadReceipt`: it no longer needs a list; the actor becomes the owner and a share token is generated. An optional `listId` links the new receipt to that list at once, when the actor owns or has joined it, else `404` (PD-189). The supermarket and photo checks stay (PD-64, PD-68).
- [ ] E23.6 Move every existing use case (`GetReceipt`, `GetReceiptPhoto`, `UpdateReceipt`, `AddLine`, `UpdateLine`, `RemoveLine`, `LinkLine`, `UnlinkLine`, `ConfirmReceipt`) to the access of E23.4, so recipients and list members can see, edit and confirm (PD-184). `DeleteReceipt` becomes owner-only and still works in any status and deletes the photo (PD-129, PD-184). Test who can do what: owner, recipient, list member, former member, stranger.
- [ ] E23.7 Add `JoinReceipt` (by token; unknown token → `ReceiptNotFound`), `LeaveReceipt` (a list-only member → `NotAReceiptRecipient`, 409; the owner → `OwnerCannotLeaveReceipt`, 409), `RemoveReceiptRecipient` (owner only; someone who does not follow it → `ReceiptRecipientNotFound`, 404) and `RegenerateReceiptShareToken` (owner only), all through `ReceiptUpdater` (PD-182, PD-184).
- [ ] E23.8 Add `LinkReceiptToList` and `UnlinkReceiptFromList`: owner only; the list must be one the owner owns or has joined, else `404` (PD-183). Test: a member of the linked list gets access, someone who joins later gets it, a member who leaves loses it unless they follow it by link.
- [ ] E23.9 Replace `RemoveListReceipts` with `RemoveReceiptLinksOfList` on `ShoppingListDeleted` (the receipts stay), and add `UnlinkOwnerReceiptsFromList` on `ShoppingListMemberLeft`: it unlinks the receipts that member owns from that list (PD-183, as PD-170). Test that no receipt or photo is deleted.
- [ ] E23.10 Add `DuplicateReceipt`: anyone with access duplicates; the photo is copied through `ReceiptPhotoStorage::copy`; a `READING` receipt is a `409`; it returns the new id (PD-186).
- [ ] E23.11 Replace `GetListReceipts` with `GetMyReceipts(actorId, ?listId)`: `pending` (reading and draft, newest upload first) and `confirmed` (newest date first) of every receipt the actor can access, each once, with the owner's username and, for list access, the linked lists among the actor's; with `listId`, only the receipts linked to that list, and a list the actor is not in gives `404` (PD-189, PD-190).
- [ ] E23.12 Replace `GetListSpending` with `GetSpending(actorId, ?listId)` and change `SpendingReadModel`: without a list, the confirmed receipts the actor can access, each once, leaving out every receipt the actor owns a copy of (`duplicatedFrom`); with a list, the confirmed receipts linked to it, and a list the actor is not in gives `404`. Per month of the receipt date and per supermarket, newest month first (PD-185, PD-186). Test: a receipt linked to two lists counts once personally and once in each list; a duplicated shared receipt counts once.
- [ ] E23.13 Extend `GetReceipt` with `role` (`owner`, `recipient`, `listMember`), the owner's username and, for the owner only, `shareToken`, the recipients and the linked lists with their names, like `GetRecipe` (PD-184).

### Infrastructure and API

- [ ] E23.14 Add the Doctrine migration: `receipt.owner_id`, `receipt.share_token` (unique), `receipt.duplicated_from` (nullable, `ON DELETE SET NULL`), the tables `receipt_recipient` and `receipt_list` (foreign keys `ON DELETE CASCADE`), then the data move of PD-187: owner = uploader when they are still owner or member of the list, else the list's owner; one `receipt_list` row per receipt; a random share token each; finally drop `receipt.list_id` and its cascade from `shopping_list`. Test the migration on a database seeded with a receipt of a current member and one of a former member.
- [ ] E23.15 Update `DbalReceiptRepository` (recipients and lists rewritten in the same transaction as the lines), `DbalSpendingReadModel` (E23.12), `FilesystemReceiptPhotoStorage::copy`, the Messenger handlers of E23.9 (subscribe to `ShoppingListMemberLeft`), the `UserLists` adapter on ShoppingList's `GetMyListsHandler` and `CheckListAccessHandler`, and a share token generator. Test against MySQL and the filesystem like the other adapters. Extend `deptrac.yaml` only if a new layer appears, with no exception for cross-context imports.
- [ ] E23.16 Add the endpoints, mapped to the use cases, with `404` for strangers, unknown ids and owner-only actions by others (PD-15): `GET /api/receipts?list=` → `{pending, confirmed}`, `POST /api/receipts` (multipart `supermarketId`, `photo`, optional `listId`) → `202 {id}`, `GET /api/receipts/spending?list=`, `GET`/`PATCH`/`DELETE /api/receipts/{id}`, `GET /api/receipts/{id}/photo`, the line routes and `confirm` under `/api/receipts/{id}`, `POST /api/receipts/join/{token}` → `200 {id}`, `POST /api/receipts/{id}/share-token`, `DELETE /api/receipts/{id}/recipients/{userId}`, `POST /api/receipts/{id}/leave`, `PUT`/`DELETE /api/receipts/{id}/lists/{listId}` → `204`, `POST /api/receipts/{id}/duplicate` → `201 {id}`. Keep the `/api/lists/{id}/receipts…` routes working on the new model until E23.27 removes them, so phase A leaves the current UI green (PD-191). Cover each with a controller test. Document the backend in `docs/architecture.md` (Receipts domain model and ports, key flow 6, HTTP API, persistence) and the README's receipts API.

### Frontend

- [ ] E23.17 Update the `receipts` feature's domain and infrastructure: the receipt has an owner, a role and, for the owner, a share token, recipients and linked lists; the summaries carry the owner and the lists; `receiptsApi` calls the new `/api/receipts…` endpoints of E23.16. Test the mapping of each DTO.
- [ ] E23.18 Add the application hooks: `useMyReceipts(listId?)` (polls every 5 s while a receipt is being read, PD-190), `useSpending(listId?)`, `useUploadReceipt` with the optional list, and the sharing, linking, leaving, duplicating and deleting mutations. Test with a fake `ReceiptsApi`.
- [ ] E23.19 Add "Tickets" as the third entry of the `BottomNav` and `TopNav` with a receipt icon, and mark it on `/receipts`, `/receipts/:id` and `/receipts/join/:token` in `app/navigation.ts` (PD-188). Test both bars and the marking.
- [ ] E23.20 Add `ReceiptsPageContainer` at `/receipts`: an upload button that reveals `UploadReceiptForm`, then "Por revisar" and "Confirmados" (reusing `PendingReceiptsList` and `ConfirmedReceiptsList`, with the owner and the list on shared rows) and `MonthlySpending` of the personal spending; an empty state when there are none (PD-190, PD-185). Test it.
- [ ] E23.21 Make `/receipts?list=<listId>` show only that list's receipts and its spending, with the list name and a "Ver todos mis tickets" link, and link an upload to that list; a list the user is not in shows a not-found state (PD-189). Test it.
- [ ] E23.22 Move `ReceiptPageContainer` to `/receipts/:receiptId`: the review works as before for everyone with access; the owner also gets the share link, the recipients panel and the linked lists (a toggle per list they are in), like the recipe page; a recipient gets "Dejar de seguir"; everyone gets "Duplicar", which opens the copy; only the owner gets "Eliminar" (PD-182 to PD-184, PD-186). Reuse the recipe components where they fit, moving them to `shared/ui` when two features use them. Test what each role sees and does.
- [ ] E23.23 Add `ReceiptJoinPageContainer` at `/receipts/join/:token`: it joins and opens the receipt, or shows the not-found state for an unknown link (PD-182). Test it.
- [ ] E23.24 Replace the receipts section of the list page's side panel (`ListReceiptsContainer` in `renderListExtras`) with a "Tickets" link to `/receipts?list=<listId>`, next to "Recetas" (PD-189, PD-173). Test it.
- [ ] E23.25 Redirect `/lists/:listId/receipts/:receiptId` to `/receipts/:receiptId` (PD-188). Test it.
- [ ] E23.26 Add all the Spanish copy to `es.json`, with no hard-coded strings (PD-8).
- [ ] E23.27 Remove the `/api/lists/{id}/receipts…` routes kept by E23.16, and the frontend code nothing uses any more (PD-191).

### End to end

- [ ] E23.28 Rewrite `frontend/e2e/receipts.spec.ts`: a user uploads a receipt from `/receipts`, reviews and confirms it and sees the spending; links it to a list, and a member of that list finds it through the list's "Tickets" link, edits it and duplicates it, and the copy opens; a second user opens the share link and sees it; the owner unlinks it and the member loses it; a user with no access gets the not-found state; a receipt uploaded from `/receipts?list=` shows in that list (PD-182 to PD-189).

### Docs

- [ ] E23.29 Update `docs/architecture.md` (frontend structure, key flow 6, the navigation in `AppShell`) and the README (the feature). Ask the product owner whether any development command added deserves a `make` target (PD-61). Set E23 to `Done` in `docs/epics/README.md`.
