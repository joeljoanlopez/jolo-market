# Recorded GitHub answers (E25.10)

Answers of the GitHub REST API for this repository, recorded with `gh api` on 2026-12-11 and trimmed to the fields
`GitHubIssueTracker` reads:

- `search-closed.json`, `search-closed-per-page-2.json`: `GET /search/issues?q=repo:joeljoanlopez/jolo-market is:issue
  state:closed label:enhancement,change,bug,suggestion&sort=created&order=desc` with `per_page` 30 and 2.
- `issue-110.json`, `issue-105.json`: `GET /repos/joeljoanlopez/jolo-market/issues/{number}` of an open issue and of a
  closed pull request.
- `created-issue.json`: the answer to `POST /repos/{owner}/{repo}/issues`, which has the same shape as `GET` (issue 110).
- `bad-credentials.json`: the body GitHub answers with a `401` to a revoked token.
