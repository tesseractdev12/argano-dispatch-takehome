-- Feature 2 — short, human-friendly document IDs.
--
-- A readable, staff-facing handle for a document (e.g. 'q1-kickoff-brief'),
-- replacing the raw '#1' in the admin UI and the share-creation URL. It is NOT
-- the recipient access path — that stays the opaque, unguessable share token.
--
-- SQLite's ALTER TABLE cannot add a UNIQUE column, so uniqueness is enforced by a
-- separate unique index. NULLs are distinct under a unique index in SQLite, so
-- pre-existing rows (slug NULL until backfilled) don't collide. seed.php generates
-- slugs for the rows it inserts, so a fresh database has no NULL slugs.
ALTER TABLE documents ADD COLUMN slug TEXT;
CREATE UNIQUE INDEX IF NOT EXISTS idx_documents_slug ON documents(slug);
