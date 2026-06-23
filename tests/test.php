<?php

require __DIR__ . '/../lib/bootstrap.php';

system('php ' . escapeshellarg(__DIR__ . '/../seed.php') . ' > /dev/null', $rc);
if ($rc !== 0) {
    fwrite(STDERR, "seed failed\n");
    exit(1);
}

$pass = 0;
$fail = 0;

function test(string $name, callable $fn): void {
    global $pass, $fail;
    try {
        $fn();
        echo "  [ok] {$name}\n";
        $pass++;
    } catch (Throwable $e) {
        echo "  [FAIL] {$name}: " . $e->getMessage() . "\n";
        $fail++;
    }
}

function assert_true($cond, string $msg = ''): void {
    if (!$cond) {
        throw new RuntimeException($msg !== '' ? $msg : 'expected true');
    }
}

/**
 * Render a public/*.php page in a child process and return its output. This is
 * how we test page-level behavior (the go-live gate, audit call-sites) through
 * the same entry contract the web server uses — superglobals + include — without
 * the page's exit()/header() calls disturbing this runner. Returns
 * ['html' => string, 'status' => int].
 */
function render_page(string $page, array $request = []): array {
    $cmd = escapeshellarg(PHP_BINARY) . ' '
        . escapeshellarg(__DIR__ . '/render_page.php') . ' '
        . escapeshellarg(__DIR__ . '/../public/' . $page) . ' '
        . escapeshellarg(json_encode($request));
    $out    = (string) shell_exec($cmd);
    $status = 200;
    if (preg_match('/\n__STATUS__:(\d+)$/', $out, $m)) {
        $status = (int) $m[1];
        $out    = substr($out, 0, -strlen($m[0]));
    }
    return ['html' => $out, 'status' => $status];
}

echo "\nRunning tests:\n";

test('seeded share link resolves to the seeded document', function () {
    $stmt = db()->prepare('
        SELECT d.title
        FROM shares s
        JOIN documents d ON d.id = s.document_id
        LIMIT 1
    ');
    $stmt->execute();
    $row = $stmt->fetch();
    assert_true($row !== false, 'expected the seeded share to resolve');
    assert_true(
        $row['title'] === 'Q1 Kickoff Brief',
        'unexpected title: ' . var_export($row['title'], true)
    );
});

// --- Feature 1: scheduled go-live -------------------------------------------

test('a document with no publish_at is always live', function () {
    assert_true(document_is_live(['publish_at' => null]), 'null publish_at must be live');
});

test('a future-dated document is gated (not yet live)', function () {
    $doc = ['publish_at' => '2999-01-01 00:00:00'];
    assert_true(!document_is_live($doc, '2026-06-23 12:00:00'), 'future doc must be gated');
});

test('a document is live at and after its publish moment (inclusive)', function () {
    $doc = ['publish_at' => '2026-06-23 12:00:00'];
    assert_true(document_is_live($doc, '2026-06-23 12:00:00'), 'must be live exactly at publish moment');
    assert_true(document_is_live($doc, '2026-06-23 12:00:01'), 'must be live after publish moment');
    assert_true(!document_is_live($doc, '2026-06-23 11:59:59'), 'must be gated one second before');
});

test('a Central-time publish input is stored as UTC', function () {
    // June -> CDT (UTC-5). Noon Central is 17:00 UTC.
    $utc = parse_publish_at('2026-06-23T12:00');
    assert_true($utc === '2026-06-23 17:00:00', 'expected 2026-06-23 17:00:00 UTC, got ' . var_export($utc, true));
    assert_true(parse_publish_at('') === null, 'empty input means live now (null)');
});

// --- Feature 2: short, human-friendly IDs (slugs) ---------------------------

test('slugify lowercases, hyphenates, trims, and strips punctuation', function () {
    assert_true(slugify('Welcome 2026!') === 'welcome-2026', slugify('Welcome 2026!'));
    assert_true(slugify('  Q1   Kickoff  Brief ') === 'q1-kickoff-brief', slugify('  Q1   Kickoff  Brief '));
});

test('slugify caps length with no trailing hyphen', function () {
    $s = slugify(str_repeat('a', 80));
    assert_true(strlen($s) <= 50, 'too long: ' . strlen($s));
    assert_true(substr($s, -1) !== '-', 'has trailing hyphen: ' . $s);
});

test('slug suffix uses the read-aloud-safe Crockford alphabet', function () {
    $suf = slug_suffix(4);
    assert_true(strlen($suf) === 4, 'wrong length: ' . $suf);
    assert_true(preg_match('/^[0-9a-hjkmnp-tv-z]+$/', $suf) === 1, 'off-alphabet char: ' . $suf);
});

test('generate_slug appends a suffix when the base is already taken', function () {
    // seed.php created 'Q1 Kickoff Brief' -> slug 'q1-kickoff-brief'.
    $slug = generate_slug('Q1 Kickoff Brief');
    assert_true($slug !== 'q1-kickoff-brief', 'should not collide: ' . $slug);
    assert_true(strpos($slug, 'q1-kickoff-brief-') === 0, 'should keep the base as prefix: ' . $slug);
});

test('find_document_by_slug resolves a known slug and is null for an unknown one', function () {
    $doc = find_document_by_slug('q1-kickoff-brief');
    assert_true($doc !== null && $doc['title'] === 'Q1 Kickoff Brief', 'known slug must resolve');
    assert_true(find_document_by_slug('no-such-slug') === null, 'unknown slug must be null');
});

// --- Feature 3: find a document by title ------------------------------------

test('title search matches a substring case-insensitively', function () {
    $titles = array_column(search_documents_by_title('kICKoff'), 'title');
    assert_true(in_array('Q1 Kickoff Brief', $titles, true), 'should match Q1 Kickoff Brief');
});

test('title search excludes non-matching titles', function () {
    db()->prepare('INSERT INTO documents (title, body, created_by, slug) VALUES (?,?,1,?)')
        ->execute(['Annual Report', 'x', 'annual-report']);
    $titles = array_column(search_documents_by_title('kickoff'), 'title');
    assert_true(!in_array('Annual Report', $titles, true), 'should not match Annual Report');
});

test('title search treats LIKE wildcards as literal characters', function () {
    db()->prepare('INSERT INTO documents (title, body, created_by, slug) VALUES (?,?,1,?)')
        ->execute(['100% Coverage', 'x', 'coverage-pct']);
    $hits = array_column(search_documents_by_title('100%'), 'title');
    assert_true(in_array('100% Coverage', $hits, true), 'should match the literal percent sign');
    // A bare '%' must be literal, not a match-everything wildcard.
    $bare = array_column(search_documents_by_title('%'), 'title');
    assert_true(!in_array('Q1 Kickoff Brief', $bare, true), 'bare % must not match titles without a percent');
});

test('an empty query returns all documents', function () {
    $all = search_documents_by_title('');
    assert_true(count($all) >= 1, 'empty query should list everything');
});

// --- Auditing (cross-cutting requirement) -----------------------------------

test('audit_log appends a retrievable row with JSON details and the acting staff', function () {
    $before = (int) db()->query('SELECT COUNT(*) FROM audit_log')->fetchColumn();
    audit_log('schedule', 'document', 999, ['publish_at' => '2030-01-01 00:00:00']);
    $after = (int) db()->query('SELECT COUNT(*) FROM audit_log')->fetchColumn();
    assert_true($after === $before + 1, 'exactly one audit row should be appended');

    $row = db()->query('SELECT * FROM audit_log ORDER BY id DESC LIMIT 1')->fetch();
    assert_true($row['action'] === 'schedule', 'action persisted');
    assert_true((int) $row['entity_id'] === 999, 'entity_id persisted');
    assert_true((int) $row['staff_id'] === 1, 'actor is current_staff #1');
    $details = json_decode($row['details'], true);
    assert_true(($details['publish_at'] ?? null) === '2030-01-01 00:00:00', 'details JSON round-trips');
});

echo "\n{$pass} passed, {$fail} failed.\n";
exit($fail > 0 ? 1 : 0);
