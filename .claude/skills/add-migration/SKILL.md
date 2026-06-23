---
name: add-migration
description: Add a database schema change to Argano Dispatch the right way. Use whenever a change needs a new column, table, index, or any DDL — schema.sql is frozen, so all changes go through numbered migration files. Also use when wiring up the migration runner for the first time.
---

# Add a migration

`schema.sql` is the **frozen baseline** and must not be edited (README requirement).
Every schema change is a new file under `migrations/`, applied in order on top of
the baseline.

## The convention

- Migrations live in `migrations/` as `NNN_short_description.sql`, e.g.
  `001_add_document_publish_at.sql`. Zero-padded, monotonically increasing.
- Each file is plain SQL — idempotent where practical (`CREATE TABLE IF NOT EXISTS`,
  guarded `ALTER`s). SQLite's `ALTER TABLE ... ADD COLUMN` is the common case.
- `seed.php` applies `schema.sql` first, then every migration in filename order,
  then inserts seed rows. A fresh `docker compose up` must always end in the
  fully-migrated state.

## Steps

1. **Pick the next number.** Look at existing files in `migrations/` and increment.
2. **Write the SQL.** One logical change per file. Keep columns nullable or give a
   `DEFAULT` so existing rows stay valid.
3. **Wire the runner if it doesn't exist yet.** The repo ships without one — design
   is deliberately left open. Keep it dead simple: in `seed.php`, after loading
   `schema.sql`, glob `migrations/*.sql` sorted by name and `exec()` each. A
   `schema_migrations(version TEXT PRIMARY KEY, applied_at TEXT)` table to skip
   already-applied files is a reasonable next step, but since `seed.php` rebuilds
   the DB from scratch every run, ordered replay alone is enough for now — note the
   tradeoff rather than over-building.
4. **Verify:** `docker compose exec app php seed.php` then
   `docker compose exec app php tests/test.php`. Confirm the new column/table exists
   and seeding still succeeds from a clean `db.sqlite`.

## Don't

- Don't edit `schema.sql`.
- Don't write a migration framework. Smallest thing that satisfies the requirement
  and is easy to reason about wins — explain the choice rather than adding tooling.
