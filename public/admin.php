<?php

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';

$staff = current_staff();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim((string) ($_POST['title'] ?? ''));
    $body  = trim((string) ($_POST['body']  ?? ''));

    $publishAt = null;
    if ($title === '' || $body === '') {
        $error = 'Title and body are both required.';
    } else {
        try {
            $publishAt = parse_publish_at((string) ($_POST['publish_at'] ?? ''));
        } catch (Exception $e) {
            $error = 'Go-live time is not a valid date and time.';
        }
    }

    if ($error === null) {
        $slug = generate_slug($title);
        $stmt = db()->prepare('
            INSERT INTO documents (title, body, created_by, publish_at, slug)
            VALUES (:title, :body, :created_by, :publish_at, :slug)
        ');
        $stmt->execute([
            ':title'      => $title,
            ':body'       => $body,
            ':created_by' => $staff['id'],
            ':publish_at' => $publishAt,
            ':slug'       => $slug,
        ]);
        $docId = (int) db()->lastInsertId();

        audit_log('create', 'document', $docId, ['title' => $title, 'slug' => $slug]);
        if ($publishAt !== null) {
            audit_log('schedule', 'document', $docId, ['publish_at' => $publishAt]);
        }

        header('Location: /admin.php?created=' . $docId);
        exit;
    }
}

$q    = trim((string) ($_GET['q'] ?? ''));
$docs = search_documents_by_title($q);

render_header('Admin', $staff);
?>

<h1 class="page-title">Admin</h1>
<p class="page-subtitle">Create documents and generate share links for recipients.</p>

<?php if (!empty($_GET['created'])): ?>
    <div class="banner banner-success">
        Document #<?= (int) $_GET['created'] ?> was created.
    </div>
<?php endif ?>

<?php if ($error !== null): ?>
    <div class="banner banner-error"><?= h($error) ?></div>
<?php endif ?>

<section class="card">
    <h2 class="card-title">New document</h2>
    <form method="post">
        <div class="form-field">
            <label for="title">Title</label>
            <input type="text" id="title" name="title" required>
        </div>
        <div class="form-field">
            <label for="body">Body</label>
            <textarea id="body" name="body" required></textarea>
        </div>
        <div class="form-field">
            <label for="publish_at">Go live at <span class="optional">(optional)</span></label>
            <input type="datetime-local" id="publish_at" name="publish_at">
            <p class="field-hint">Leave blank to publish immediately. Time is America/Chicago.</p>
        </div>
        <button type="submit" class="btn">Create document</button>
    </form>
</section>

<section class="card">
    <h2 class="card-title">Documents</h2>

    <form method="get" class="search-form">
        <input type="search" name="q" value="<?= h($q) ?>" placeholder="Search by title">
        <button type="submit" class="btn">Search</button>
        <?php if ($q !== ''): ?>
            <a href="/admin.php" class="btn-link">Clear</a>
        <?php endif ?>
    </form>

    <?php if ($docs === []): ?>
        <p class="empty">
            <?= $q !== '' ? 'No documents match &ldquo;' . h($q) . '&rdquo;.' : 'No documents yet.' ?>
        </p>
    <?php else: ?>
        <table class="data">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Title</th>
                    <th>Creator</th>
                    <th>Created</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($docs as $d): ?>
                    <tr>
                        <td class="id">
                            <?php if ($d['slug'] !== null): ?>
                                <code><?= h($d['slug']) ?></code>
                            <?php else: ?>
                                #<?= (int) $d['id'] ?>
                            <?php endif ?>
                        </td>
                        <td><?= h($d['title']) ?></td>
                        <td><?= h($d['creator_name']) ?></td>
                        <td><?= h($d['created_at']) ?></td>
                        <td>
                            <?php if (document_is_live($d)): ?>
                                <span class="status status-live">Live</span>
                            <?php else: ?>
                                <span class="status status-scheduled">Scheduled · <?= h(format_local($d['publish_at'])) ?></span>
                            <?php endif ?>
                        </td>
                        <td>
                            <a href="/share.php?doc=<?= h((string) $d['slug']) ?>" class="btn-link">
                                Create share →
                            </a>
                        </td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>
</section>

<?php render_footer(); ?>
