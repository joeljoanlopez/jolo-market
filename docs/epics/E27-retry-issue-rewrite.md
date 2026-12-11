# E27 — Retry the issue rewrite of a suggestion

**Goal:** a suggestion whose issue the local AI could not rewrite (it timed out or failed) is not left plain for good. The worker retries the AI up to 3 more times by itself, and when it still fails, the author, or an admin, can press "Reintentar" to ask the AI again. Requested in [issue #120](https://github.com/joeljoanlopez/jolo-market/issues/120), after issue #118 stayed plain because the issue AI timed out.

Related decisions: PD-211, PD-212, PD-214, PD-215, PD-224, PD-225, PD-226, PD-227, PD-228, PD-229, PD-230, PD-231, PD-232, PD-233. Open questions: none.

## Acceptance criteria

- When the issue AI fails or times out, the worker tries again after 1, 2 and 4 minutes, and the suggestion is failed after the last try (PD-224).
- Every suggestion has a rewrite status: rewriting (when sent), rewritten or failed. One rewriting for more than 45 minutes shows as failed (PD-225).
- The author sees "Reintentar" in "Mis sugerencias" on an active, failed suggestion. An admin sees it in `/admin/suggestions` on an active, failed issue that the app opened, and not on issues opened by hand (PD-226).
- Pressing it shows "Reescribiendo…" instead of the button, rewrites the issue in the background with the same 3 automatic retries, and overwrites its title, body and labels (PD-226).
- Anyone but the author or an admin gets `404` on the retry endpoint, and a rewriting or rewritten suggestion gets `409` (PD-226).
- Without `ISSUE_AI_BASE_URL` there is no button, no "Reescribiendo…" and the retry endpoint answers `404` (PD-227).
- Suggestions sent before this epic start as failed, so they can be retried, for example #118 (PD-228).
- A retry on a closed or deleted issue answers `409`; when GitHub cannot say, it answers `502` and nothing is queued (PD-231).
- While a suggestion shown in either listing is rewriting, the listing reloads every 30 seconds (PD-232).
- The first automatic retry waits `ISSUE_AI_RETRY_DELAY_SECONDS` (default 60), and each next one doubles it (PD-233).
- When the retry cannot be queued, the user sees "No se ha podido reintentar. Inténtalo de nuevo." and keeps the button (PD-230).
- `ISSUE_AI_TIMEOUT_SECONDS` defaults to 300, documented in the README and `docs/architecture.md` (PD-229).
- All new copy is Spanish in `es.json` (PD-8). No test reaches the network.

## Tasks

### Domain and application (Suggestions)

- [x] E27.1 Add the rewrite status to `Suggestion` (PD-225): `rewriting` when created, `rewritten` after `issueRewritten`, `failed` after a new `rewriteFailed`, back to `rewriting` with `retryRewrite()`, which only works when the status is failed (otherwise it raises a domain error). A suggestion rewriting for more than 45 minutes, by the injected `Clock`, reads as failed.
- [x] E27.2 Change `RewriteSuggestionIssueHandler` (PD-224, PD-225): when the AI or the edit of the issue fails, it throws a failure the worker can retry, until the last try, which marks the suggestion failed and stops. With the AI not configured it does nothing (PD-227). Test with the in-memory fakes of `IssueWriter` and `IssueTracker`.
- [x] E27.3 Add the use case `RetrySuggestionIssueRewrite(actorId, suggestionId)` (PD-226, PD-227): only the author or an admin; unknown suggestion, other user or the AI not configured → not found (`404`); not failed → conflict (`409`); the issue closed or deleted → conflict (`409`); GitHub failing → unavailable (`502`, PD-231). It marks the suggestion rewriting and queues `RewriteSuggestionIssueCommand` through `SuggestionIssueQueue`; when queueing fails, the status does not change and it raises an unavailable error (`502`, PD-230).
- [x] E27.4 Add `rewriteStatus` to `MySuggestionView` and to `SuggestionIssueView` of `GetAllSuggestions` (PD-225, PD-226): for the admin listing, `suggestionId` and `rewriteStatus` are `null` for an issue with no stored suggestion.

### Infrastructure and API

- [x] E27.5 Add the Doctrine migration of the rewrite status and its date to the `suggestion` table, with every existing row set to failed (PD-228), and teach `DbalSuggestionRepository` to save and read them. Test against MySQL.
- [x] E27.6 Set the retry strategy of the `suggestions` Messenger transport to 3 retries with delays of 1, 2 and 4 minutes (PD-224), the first one read from `ISSUE_AI_RETRY_DELAY_SECONDS` (PD-233), keep the `receipts` transport as it is, and have the handler of E27.2 mark the suggestion failed on the last try. Test the delays through the configuration and the last try through the handler.
- [x] E27.7 Add `POST /api/suggestions/{id}/retry` (PD-226, PD-227, PD-230) → `202`; `404`, `409` and `502` as in E27.3. Add `rewriteStatus` to `GET /api/suggestions` and `suggestionId` and `rewriteStatus` to `GET /api/admin/suggestions`.
- [x] E27.8 Add `issueRewriteEnabled` to the session payload (`GET /api/auth/me` and the `2fa` and activation answers), true when suggestions and the issue AI are both configured (PD-227).
- [x] E27.9 Set the default of `ISSUE_AI_TIMEOUT_SECONDS` to 300 in `backend/.env`, `.env.example`, `compose.yaml` and `compose.prod.yaml` (PD-229), leaving the transcription timeout at 120, and add `ISSUE_AI_RETRY_DELAY_SECONDS` (default 60, 1 in `compose.e2e.yaml`, PD-233).
  - Note: `compose.yaml` sets no `ISSUE_AI_*` variable (the development stack reads them from `backend/.env`), so it did not change; `compose.prod.yaml` passes `ISSUE_AI_RETRY_DELAY_SECONDS` through.

### Frontend (domain and infrastructure)

- [x] E27.10 Add `rewriteStatus` to the suggestion types and to the client (`SuggestionsApi`): map it from both listings, add `retry(id)` and read `issueRewriteEnabled` from the session (PD-226, PD-227).

### Frontend (UI)

- [x] E27.11 In "Mis sugerencias", show "Reintentar" on an active, failed suggestion and "Reescribiendo…" while rewriting, only when `issueRewriteEnabled`. Pressing it calls the retry and shows "Reescribiendo…" at once. When it fails, the page shows "No se ha podido reintentar. Inténtalo de nuevo." and the button stays (PD-226, PD-230). While any suggestion is rewriting, the list reloads every 30 seconds (PD-232).
- [x] E27.12 In `/admin/suggestions`, show the same button and state on the rows with a `suggestionId`, and none on issues opened by hand (PD-226), with the same 30-second reload while one is rewriting (PD-232).
- [x] E27.13 Add the new copy to `frontend/src/shared/i18n/locales/es.json` (PD-8): "Reintentar", "Reescribiendo…" and the error of PD-230.

### End to end

- [ ] E27.14 Add a Playwright journey: the fake issue AI fails, the suggestion shows "Reintentar", the user presses it, the fake answers well and the issue is rewritten, with no network (PD-213).

### Docs

- [ ] E27.15 Update `docs/architecture.md` (the endpoints, the flow and the `ISSUE_AI_TIMEOUT_SECONDS` default) and the README variable table and suggestions section.
- [ ] E27.16 Mark E27 `Done` in `docs/epics/README.md` when every task above is ticked.
