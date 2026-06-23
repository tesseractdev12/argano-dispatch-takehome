<?php

require __DIR__ . '/lib/bootstrap.php';

/**
 * Dead-simple migration runner. Applies every migrations/NNN_*.sql in filename
 * order that hasn't been recorded yet, then records it in schema_migrations.
 *
 * seed.php drops db.sqlite on every run, so ordered replay alone would be enough
 * today. The schema_migrations bookkeeping is cheap insurance that keeps the
 * runner correct the day it's pointed at a database we *don't* rebuild (a real
 * deploy). That is the whole "runner" — deliberately not a framework.
 */
function run_migrations(PDO $pdo): void {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS schema_migrations (
            version     TEXT PRIMARY KEY,
            applied_at  TEXT NOT NULL DEFAULT (datetime('now'))
        )
    ");

    $applied = array_flip(
        $pdo->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN)
    );

    $files = glob(__DIR__ . '/migrations/*.sql') ?: [];
    sort($files); // filename order == NNN order

    $record = $pdo->prepare('INSERT INTO schema_migrations (version) VALUES (?)');
    foreach ($files as $file) {
        $version = basename($file);
        if (isset($applied[$version])) {
            continue;
        }
        $pdo->exec(file_get_contents($file));
        $record->execute([$version]);
        echo "  migrated {$version}\n";
    }
}

$dbPath = __DIR__ . '/db.sqlite';
if (file_exists($dbPath)) {
    unlink($dbPath);
}

$pdo = db();
$pdo->exec(file_get_contents(__DIR__ . '/schema.sql'));
run_migrations($pdo);

$pdo->exec("
    INSERT INTO staff (email, name) VALUES
        ('avery@argano.example', 'Avery Ortega')
");

$seedTitle = 'Q1 Kickoff Brief';
$stmt = $pdo->prepare('
    INSERT INTO documents (title, body, created_by, slug)
    VALUES (?, ?, 1, ?)
');
$stmt->execute([
    $seedTitle,
    "Welcome aboard.\n\nThis brief outlines the Q1 engagement scope, the working cadence, and where to find the shared assets. Replace this seed copy with whatever your project actually needs.",
    generate_slug($seedTitle),
]);
$docId = (int) $pdo->lastInsertId();

$token = random_token();
$stmt = $pdo->prepare('
    INSERT INTO shares (document_id, token, recipient_email)
    VALUES (?, ?, ?)
');
$stmt->execute([$docId, $token, 'recipient@example.com']);

echo "Seeded db.sqlite.\n";
echo "Admin:        http://localhost:8000/admin.php\n";
echo "Sample share: http://localhost:8000/view.php?token={$token}\n";
