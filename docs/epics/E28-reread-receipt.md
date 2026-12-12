# E28 — Re-read a receipt

**Goal:** a draft receipt that the local AI read badly, or did not read at all, can be read again from its photo, so it does not have to be filled in by hand. Whoever can edit the receipt presses "Volver a leer", the worker reads the photo again with the same AI → OCR reader as the upload, and the new reading replaces the draft; when nothing can be read, the previous draft is kept and the page says so. Requested in [issue #118](https://github.com/joeljoanlopez/jolo-market/issues/118).

Related decisions: PD-15, PD-65, PD-67, PD-112, PD-113, PD-114, PD-129, PD-153, PD-184, PD-186, PD-190, PD-213, PD-219, PD-220, PD-230, PD-234, PD-235, PD-236, PD-237, PD-238, PD-239, PD-240, PD-241, PD-242. Open questions: none.

Out of scope: re-reading a confirmed receipt, re-reading without the receipt AI, automatic retries of the receipt AI (PD-112 still makes one attempt per reading) and receipts stuck in `reading`.

## Acceptance criteria

- On a draft, with the receipt AI configured, the receipt page shows "Volver a leer" in its side panel next to "Duplicar", and on a phone in the "⋯" Opciones sheet (PD-239).
- Pressing it asks "¿Volver a leer el ticket? La fecha, el total y las líneas se sustituirán por lo que se lea de la foto." and, once accepted, the receipt shows "Leyendo…" and cannot be edited until the reading ends (PD-237).
- The re-read reads with the AI first and the OCR as fallback, like the upload (PD-236), and its result replaces the date, the total, the lines and `readBy`; the new lines are linked or get a suggestion (PD-67, PD-234).
- When the re-read reads nothing, the receipt is a draft again with exactly what it had before, and its page shows "No se ha podido leer el ticket de nuevo. Se ha mantenido el borrador anterior." until the next edit, re-read or confirmation (PD-237, PD-238).
- The owner, a recipient and a member of a linked list can re-read; anyone else gets `404` (PD-235).
- A confirmed receipt or one being read gets `409`, and shows no button (PD-234).
- Without `RECEIPT_AI_BASE_URL` there is no button and the endpoint answers `404` (PD-236).
- When the re-read cannot be queued, the endpoint answers `502`, the receipt stays as it was and the page shows "No se ha podido volver a leer el ticket. Inténtalo de nuevo." (PD-236).
- A receipt deleted while it is re-read is skipped by the worker (PD-129); one changed in another way while it is read gets the reading anyway (PD-242).
- All new copy is Spanish in `es.json` (PD-8). No test reaches the network (PD-240).

## Tasks

### Domain (Receipts)

- [x] E28.1 Add `Receipt::startRereading()` (PD-234, PD-237): only a `draft` can start it; it becomes `reading` and keeps its date, total, lines and `readBy`; a `confirmed` or `reading` receipt raises a conflict. `completeReading` on a re-read replaces the date, the total, the lines and `readBy` as on upload (a future date is still left out).
- [x] E28.2 Add `Receipt::rereadFailed()` (PD-237, PD-238): a receipt being re-read goes back to `draft` with the content it had before, and remembers that its last re-read read nothing (`lastRereadFailed()`). Changing the date or the total, adding, editing or removing a line, linking or unlinking a product, confirming and starting another re-read clear it; joining, leaving and linking lists do not.

### Application (Receipts)

- [x] E28.3 Add the use case `RereadReceipt(actorId, receiptId)` (PD-234, PD-235, PD-236): the owner, a recipient or a member of a linked list (the access of `ReceiptAccess`, as editing); anyone else, an unknown receipt or the receipt AI not configured → not found (`404`); not a draft → conflict (`409`). It starts the re-read, saves it and queues `ReadReceiptCommand` through `ReceiptReadingQueue`; when queueing fails, the receipt is not changed and it raises an unavailable error (`502`). The application learns whether the receipt AI is configured through a port of its own. Test with in-memory fakes.
- [x] E28.4 Change `ReadReceiptHandler` (PD-237): when a receipt that had been read before (a re-read) reads nothing (`ReadBy::NONE` or no data), it calls `rereadFailed()` instead of leaving an empty draft; a first reading that reads nothing still becomes an empty draft (PD-65). A re-read that reads something replaces the draft and links or suggests its lines (PD-67). A receipt deleted meanwhile is skipped (PD-129). When the receipt changed meanwhile, the save loads it again and applies the same reading, up to 5 attempts (PD-242).
- [x] E28.5 Add `lastRereadFailed` to `ReceiptView` of `GetReceipt` (PD-238).

### Infrastructure and API

- [x] E28.6 Add a Doctrine migration with the re-read flag on the receipt table (existing rows: false), and teach `DbalReceiptRepository` to save and read it; a receipt being re-read keeps its date, total and lines stored. Test against MySQL.
- [x] E28.7 Add `POST /api/receipts/{id}/reread` (PD-234, PD-235, PD-236) → `202`; `404`, `409` and `502` as in E28.3. Add `lastRereadFailed` to `GET /api/receipts/{id}`.
- [x] E28.8 Add `receiptAiEnabled` to the session payload (`GET /api/auth/me` and the `2fa` and activation answers), true when `RECEIPT_AI_BASE_URL` is set (PD-236), and implement the port of E28.3 with the same setting.
  - Note: SessionLogin reads it through a Receipts application query, so `deptrac.yaml` lets IdentityInfrastructure use ReceiptsApplication, as it does SuggestionsApplication (approved by the product owner on 2026-12-12).
- [x] E28.9 Add a fake receipt AI to `fake-services` (`docker/e2e-fake-services/server.mjs`) that fails every reading of a Mercadona receipt and, for any other supermarket, the first reading of each photo, and answers a canned reading that adds up afterwards (PD-241), and point `RECEIPT_AI_*` of php and the worker at it in `compose.e2e.yaml` (PD-240, PD-241). The receipt journey of E10.37 must still pass unchanged.

### Frontend (domain and infrastructure)

- [x] E28.10 Add `lastRereadFailed` to the receipt type and its mapping, `reread(id)` to `ReceiptsApi` and its HTTP client, and read `receiptAiEnabled` from the session (PD-236, PD-238).

### Frontend (UI)

- [x] E28.11 On `/receipts/:id`, show "Volver a leer" in the side panel actions next to "Duplicar" (and so in the "⋯" sheet on a phone, PD-219, PD-220) only on a draft and only when `receiptAiEnabled` (PD-239). Pressing it asks for confirmation; accepting calls the re-read and the page shows "Leyendo…" and refreshes every 5 s until the reading ends (PD-237). When the call fails, the page shows the error of PD-236 and the draft stays.
  - Note: on a phone the "⋯" sheet closes once the re-read has started, so "Leyendo…" is in view (the sheet stays open when the call fails, with the error). The confirmation reuses "Volver a leer" and "Cancelar" as its buttons.
- [x] E28.12 On `/receipts/:id`, show the notice of PD-238 while `lastRereadFailed` is true.
- [x] E28.13 Add the new copy to `frontend/src/shared/i18n/locales/es.json` (PD-8): "Volver a leer", its confirmation (PD-239), the notice (PD-238) and the error (PD-236).

### End to end

- [x] E28.14 Add a Playwright journey: upload the Aldi receipt (the fake receipt AI fails, so the OCR reads it, PD-241), press "Volver a leer", accept, see "Leyendo…" and then the lines of the canned reading, with no network (PD-240).

### Docs

- [ ] E28.15 Update `docs/architecture.md` (the endpoint, the session payload, the receipts flow, the receipt domain model and the end-to-end stack) and the README (receipts section and end-to-end tests).
- [ ] E28.16 Mark E28 `Done` in `docs/epics/README.md` when every task above is ticked.
