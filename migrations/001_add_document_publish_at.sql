-- Feature 1 — scheduled go-live.
--
-- When a document becomes visible to recipients. Stored as UTC
-- 'YYYY-MM-DD HH:MM:SS' text, consistent with the datetime('now') columns in the
-- baseline schema. NULL means "live immediately" — this keeps every existing
-- document (and the seed row) visible, so the migration is safe on old rows.
ALTER TABLE documents ADD COLUMN publish_at TEXT;
