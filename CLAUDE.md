# Argano Dispatch — house conventions

Internal document-sharing tool. Staff author documents and hand them to
recipients via share links. This is a take-home; keep changes small, readable,
and in the grain of the existing code.

## Stack & shape

- **PHP 8.3 + SQLite + PDO.** No framework, no Composer, no autoloader.
- **Routing is one PHP file per page** under `public/` (`admin.php`, `share.php`,
  `view.php`). Query string + `$_SERVER['REQUEST_METHOD']` drive behavior.
- **Shared logic is free functions** in `lib/bootstrap.php`. HTML chrome is
  `render_header()` / `render_footer()` in `lib/layout.php`. There is no service
  or model layer — don't introduce one for a feature this size.
- Timezone is pinned to `America/Chicago` in `bootstrap.php`.

## Running it

```bash
docker compose up                              # http://localhost:8000  (re-seeds db.sqlite every run)
docker compose exec app php tests/test.php     # run the test suite
```

`db.sqlite` is gitignored and rebuilt from `schema.sql` + migrations on every
`seed.php` run. A fresh `docker compose up` from a clean clone must always work.

## Conventions (match these, don't reinvent)

- **Always use prepared statements** via `db()->prepare(...)` — never interpolate
  user input into SQL.
- **Escape every dynamic value rendered to HTML** with `h()`. No exceptions.
- **`current_staff()` is the auth stub** — it always returns staff `#1`. Don't
  build real auth; just call it where you need the actor.
- **Audit state changes** with `audit_log($action, $entity_type, $entity_id, $details)`.
  Document creation, scheduling changes, and share actions must each write a row.
- Use `random_token()` for opaque tokens.

## Requirements that constrain how you work

- **Schema changes go through migration files, never by editing `schema.sql`.**
  See the `add-migration` skill for the convention and the runner.
- **Every feature ships with at least one test** in `tests/test.php` (or files it
  includes). Follow the existing `test()` / `assert_true()` pattern.

## Features in flight (from README)

1. **Scheduled go-live** — documents become visible to recipients only at/after a
   set datetime; before that, `view.php` shows "not yet available", not the body.
2. **Short, human-friendly document IDs** — readable slugs (`welcome-2026`,
   `DSP-7QX4`) alongside or replacing opaque share tokens. Mind collisions and
   guessability.
3. **Find a document by title** — staff search on the admin page.

## .claude/ setup

- `settings.json` — allowlists the docker/test/git-read commands so routine work
  doesn't prompt; a PreToolUse hook (`hooks/block-dangerous-git.sh`) blocks push /
  history-rewriting / work-discarding git commands.
- `skills/` — a small, repo-focused set:
  - `development` — end-to-end workflow for a change (context → migration → tests → audit → verify).
  - `add-migration` — the migration convention + runner (schema.sql stays frozen).
  - `tdd` — test-first workflow aligned to `tests/test.php`.
  - `codebase-design` — design judgment; favor small interfaces / deep functions over new layers.
  - `diagnosing-bugs` — a feedback-loop-first debugging discipline.
  - `grill-me` — user-invoked; relentless interview to stress-test a design before building.
