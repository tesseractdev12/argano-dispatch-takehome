<?php

declare(strict_types=1);

date_default_timezone_set('America/Chicago');

const DB_PATH = __DIR__ . '/../db.sqlite';

/**
 * Lazily-built PDO singleton pointed at the local SQLite file.
 */
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO('sqlite:' . DB_PATH);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec('PRAGMA foreign_keys = ON');
    }
    return $pdo;
}

/**
 * The "logged-in" staff member. There is no real auth in this exercise —
 * staff #1 is whoever the seed script created. Replace if you add real auth.
 */
function current_staff(): array {
    $row = db()
        ->query('SELECT * FROM staff WHERE id = 1')
        ->fetch();

    if (!$row) {
        throw new RuntimeException(
            'No staff row #1 found. Did the seed script run? (`php seed.php`)'
        );
    }
    return $row;
}

/**
 * Append a row to audit_log. `details` is JSON-encoded so callers can stash
 * arbitrary structured context (recipient email, prior value, etc.).
 */
function audit_log(
    string $action,
    string $entity_type,
    int $entity_id,
    array $details = []
): void {
    $staff = current_staff();
    $stmt = db()->prepare('
        INSERT INTO audit_log (staff_id, action, entity_type, entity_id, details)
        VALUES (:staff_id, :action, :entity_type, :entity_id, :details)
    ');
    $stmt->execute([
        ':staff_id'    => $staff['id'],
        ':action'      => $action,
        ':entity_type' => $entity_type,
        ':entity_id'   => $entity_id,
        ':details'     => json_encode($details, JSON_UNESCAPED_SLASHES),
    ]);
}

/** Cryptographically-random hex token, defaults to 32 chars (16 bytes). */
function random_token(int $bytes = 16): string {
    return bin2hex(random_bytes($bytes));
}

/**
 * Current instant as UTC 'Y-m-d H:i:s'. We store publish_at in UTC to stay
 * consistent with the schema's datetime('now') columns (SQLite's now is UTC),
 * even though the app renders in America/Chicago.
 */
function now_utc(): string {
    return gmdate('Y-m-d H:i:s');
}

/**
 * A document is live when it has no publish_at, or its publish_at (UTC) is at or
 * before now. The boundary is inclusive — a document is visible exactly at its
 * publish moment. Both sides are zero-padded UTC 'Y-m-d H:i:s', so a plain string
 * compare is also a chronological compare. `$nowUtc` is injectable for tests.
 */
function document_is_live(array $doc, ?string $nowUtc = null): bool {
    if (empty($doc['publish_at'])) {
        return true;
    }
    return ($nowUtc ?? now_utc()) >= $doc['publish_at'];
}

/**
 * Convert a staff-entered local datetime — America/Chicago wall clock, the shape
 * an <input type="datetime-local"> produces ('Y-m-d\TH:i') — into the UTC
 * 'Y-m-d H:i:s' we store. Empty input means "live immediately" (null).
 */
function parse_publish_at(string $local): ?string {
    $local = trim($local);
    if ($local === '') {
        return null;
    }
    $dt = new DateTime($local, new DateTimeZone('America/Chicago'));
    $dt->setTimezone(new DateTimeZone('UTC'));
    return $dt->format('Y-m-d H:i:s');
}

/** Render a stored UTC timestamp in America/Chicago for display. */
function format_local(string $utc): string {
    $dt = new DateTime($utc, new DateTimeZone('UTC'));
    $dt->setTimezone(new DateTimeZone('America/Chicago'));
    return $dt->format('M j, Y g:i A T');
}

/**
 * Slugify a title into its base form: lowercase ASCII [a-z0-9-], runs of any
 * other characters collapsed to a single hyphen, trimmed, capped at 50 chars
 * with no trailing hyphen. Pure and deterministic (no DB, no randomness), so the
 * transformation rules are unit-testable in isolation. May return '' for a title
 * with no usable characters — callers handle that.
 */
function slugify(string $title): string {
    $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT', $title);
    $s = strtolower($ascii !== false ? $ascii : $title);
    $s = preg_replace('/[^a-z0-9]+/', '-', $s);
    $s = trim($s, '-');
    if (strlen($s) > 50) {
        $s = rtrim(substr($s, 0, 50), '-');
    }
    return $s;
}

/**
 * A short Crockford-base32 token used to disambiguate slug collisions. Crockford's
 * alphabet omits i/l/o/u, so the suffix survives being read aloud or retyped.
 */
function slug_suffix(int $len = 4): string {
    $alphabet = '0123456789abcdefghjkmnpqrstvwxyz'; // Crockford base32, lowercased
    $out = '';
    for ($i = 0; $i < $len; $i++) {
        $out .= $alphabet[random_int(0, 31)];
    }
    return $out;
}

/** True if a document already owns this slug. Internal helper for generate_slug. */
function slug_exists(string $slug): bool {
    $stmt = db()->prepare('SELECT 1 FROM documents WHERE slug = :slug LIMIT 1');
    $stmt->execute([':slug' => $slug]);
    return $stmt->fetch() !== false;
}

/**
 * The one entry point callers need: a unique, human-friendly slug for a title.
 * Uses slugify() for the base (falling back to 'doc' for an empty result), then
 * appends a Crockford suffix and re-checks until unique. The UNIQUE index on
 * documents.slug is the real backstop against the small check-to-insert race.
 */
function generate_slug(string $title): string {
    $base = slugify($title);
    if ($base === '') {
        $base = 'doc';
    }
    if (!slug_exists($base)) {
        return $base;
    }
    do {
        $candidate = $base . '-' . slug_suffix();
    } while (slug_exists($candidate));
    return $candidate;
}

/** Resolve a document by its slug; null if no such slug. */
function find_document_by_slug(string $slug): ?array {
    if ($slug === '') {
        return null;
    }
    $stmt = db()->prepare('SELECT * FROM documents WHERE slug = :slug');
    $stmt->execute([':slug' => $slug]);
    $row = $stmt->fetch();
    return $row === false ? null : $row;
}

/**
 * Find documents whose title contains the query, case-insensitively. Substring
 * (not prefix or fuzzy): staff usually remember a fragment of a title, not how it
 * starts, and the dataset is small enough that substring is plenty. The query's
 * own LIKE wildcards (% and _) are escaped so they match literally rather than
 * acting as wildcards. An empty query returns all documents. Newest first.
 */
function search_documents_by_title(string $q): array {
    $q = trim($q);
    $sql = '
        SELECT d.*, s.name AS creator_name
        FROM documents d
        JOIN staff s ON s.id = d.created_by
    ';
    if ($q === '') {
        return db()->query($sql . ' ORDER BY d.created_at DESC')->fetchAll();
    }
    $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);
    $stmt = db()->prepare($sql . " WHERE d.title LIKE :term ESCAPE '\\' ORDER BY d.created_at DESC");
    $stmt->execute([':term' => '%' . $escaped . '%']);
    return $stmt->fetchAll();
}

/** HTML-escape helper for templates. */
function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
