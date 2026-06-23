---
name: development
description: End-to-end workflow for shipping a feature or fix in Argano Dispatch. Use at the start of any non-trivial change so context-gathering, schema changes, tests, auditing, and verification happen in the right order. Ties together the add-migration, tdd, and codebase-design skills.
---

# Developing a change in Argano Dispatch

A small PHP/SQLite app with no framework. The goal is changes that look like they
were always there: same free-function style, same `lib/` helpers, no new layers.

## 1. Gather context before writing

- Read the files you'll touch end to end — `public/<page>.php`, `lib/bootstrap.php`,
  `lib/layout.php`, `schema.sql`. The whole app is a few hundred lines; read it.
- Re-read the relevant feature description in `README.md`. The spec is fuzzy on
  purpose — note the call you're making and why.
- State the plan in one or two sentences (interface, data change, where the code
  lives) before editing. For genuinely ambiguous design forks, ask.

## 2. Schema first, if needed

If the change needs new columns/tables/indexes, do that through a migration —
invoke the **add-migration** skill. Never edit `schema.sql`.

## 3. Build it test-first

Invoke the **tdd** skill. One behavior → one test → minimal code → repeat against
`tests/test.php`. Every feature ships with at least one test (hard requirement).

## 4. Respect the house conventions

(See `CLAUDE.md`.) In particular:
- Prepared statements for every query touching input; `h()` on every value rendered
  to HTML.
- Call `audit_log($action, $entity_type, $entity_id, $details)` on state changes —
  document creation, scheduling changes, and share actions each get a row.
- `current_staff()` is the actor; don't build auth.

## 5. Keep the design honest

Invoke the **codebase-design** skill when you feel the urge to add a class,
abstraction, or indirection. For a change this size the answer is usually a small
deep function in `lib/bootstrap.php`, not a new layer — favor small interfaces over
new structure.

## 6. Verify for real

```bash
docker compose exec app php seed.php           # fresh DB rebuilds cleanly
docker compose exec app php tests/test.php      # suite is green
```

Then exercise the actual page in the browser (admin create, share link, recipient
view) for the path you changed. A green suite alone isn't "done" — confirm the
behavior a user would see.

## 7. Commit the story

Small, focused commits with messages that explain the decision, not just the diff.
Don't push or rewrite history — that's the user's call (the git guardrail hook
enforces this).
