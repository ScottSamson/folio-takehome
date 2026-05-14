<?php

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';

$staff = current_staff();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    $body = trim($_POST['body'] ?? '');
    $publishAt = trim($_POST['publish_at'] ?? '');

    if ($title === '' || $body === '') {
        $error = 'Title and body are required.';
    } else {
        // JS converts datetime-local to UTC ISO 8601 ("2026-05-14T17:30:00Z") before submit.
        // Storing UTC means strtotime() + time() comparison is correct regardless of server timezone.
        $publishAtValue = $publishAt !== '' ? $publishAt : null;

        $slug = generate_slug($title);

        $stmt = db()->prepare('
            INSERT INTO documents (title, body, created_by, publish_at, slug)
            VALUES (?, ?, ?, ?, ?)
        ');
        $stmt->execute([$title, $body, $staff['id'], $publishAtValue, $slug]);
        $docId = (int) db()->lastInsertId();

        audit_log('create', 'document', $docId, [
            'title' => $title,
            'publish_at' => $publishAtValue,
            'slug' => $slug,
        ]);

        header('Location: /admin.php?created=' . $docId);
        exit;
    }
}

$q = trim($_GET['q'] ?? '');

if ($q !== '') {
    $stmt = db()->prepare('
        SELECT d.*, s.name AS creator_name
        FROM documents d
        JOIN staff s ON s.id = d.created_by
        WHERE d.title LIKE ?
        ORDER BY d.created_at DESC
    ');
    $stmt->execute(['%' . $q . '%']);
    $docs = $stmt->fetchAll();
} else {
    $docs = db()->query('
        SELECT d.*, s.name AS creator_name
        FROM documents d
        JOIN staff s ON s.id = d.created_by
        ORDER BY d.created_at DESC
    ')->fetchAll();
}

render_header('Admin', $staff);
?>

<h1 class="page-title">Admin</h1>
<p class="page-subtitle">Create documents and generate share links for recipients.</p>

<?php if (!empty($_GET['created'])): ?>
    <div class="banner banner-success">Document #<?= (int) $_GET['created'] ?> created.</div>
<?php endif ?>

<?php if ($error): ?>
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
            <label for="publish_at_picker">Publish at (optional — enter your local time, leave blank to publish immediately)</label>
            <input type="datetime-local" id="publish_at_picker">
            <!-- Hidden field carries the UTC ISO value that PHP receives. We use a separate
                 hidden input because datetime-local rejects timezone-aware strings, so setting
                 input.value = "...Z" would silently clear the field before submit. -->
            <input type="hidden" id="publish_at" name="publish_at">
        </div>
        <button type="submit" class="btn">Create document</button>
    </form>
    <script>
    document.querySelector('form').addEventListener('submit', function () {
        var picker = document.getElementById('publish_at_picker');
        var hidden = document.getElementById('publish_at');
        if (picker.value) {
            // Convert browser-local time to UTC ISO 8601 and store in the hidden field.
            hidden.value = new Date(picker.value).toISOString().replace(/\.\d+Z$/, 'Z');
        }
    });

    </script>
</section>

<section class="card">
    <h2 class="card-title">Documents</h2>
    <form method="get" class="search-form">
        <input type="search" name="q" value="<?= h($q) ?>" placeholder="Search by title…" class="search-input">
        <button type="submit" class="btn">Search</button>
        <?php if ($q !== ''): ?>
            <a href="/admin.php" class="btn-link">Clear</a>
        <?php endif ?>
    </form>
    <?php if (empty($docs)): ?>
        <?php if ($q !== ''): ?>
            <p class="empty">No documents match "<?= h($q) ?>".</p>
        <?php else: ?>
            <p class="empty">No documents yet.</p>
        <?php endif ?>
    <?php else: ?>
        <table class="data">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Title</th>
                    <th>Slug</th>
                    <th>Creator</th>
                    <th>Created</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($docs as $d): ?>
                    <tr>
                        <td class="id">#<?= (int) $d['id'] ?></td>
                        <td><?= h($d['title']) ?></td>
                        <td>
                            <?php if (!empty($d['slug'])): ?>
                                <a href="/d.php?id=<?= h($d['slug']) ?>" class="slug-link"><code><?= h($d['slug']) ?></code></a>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif ?>
                        </td>
                        <td><?= h($d['creator_name']) ?></td>
                        <td data-utc="<?= h($d['created_at']) ?>"><?= h($d['created_at']) ?></td>
                        <td>
                            <?php if (!empty($d['publish_at']) && strtotime($d['publish_at']) > time()): ?>
                                <span class="badge badge-scheduled" data-utc="<?= h($d['publish_at']) ?>">Scheduled</span>
                            <?php else: ?>
                                <span class="badge badge-live">Live</span>
                            <?php endif ?>
                        </td>
                        <td><a href="/share.php?doc=<?= (int) $d['id'] ?>" class="btn-link">Create share →</a></td>
                    </tr>
                <?php endforeach ?>
            </tbody>
        </table>
    <?php endif ?>
</section>

<script>
// created_at is stored as "YYYY-MM-DD HH:MM:SS" UTC (no timezone marker).
// Normalise to ISO + Z so the browser treats it as UTC, not local.
document.querySelectorAll('td[data-utc]').forEach(function (el) {
    el.textContent = new Date(el.dataset.utc.replace(' ', 'T') + 'Z').toLocaleString();
});

// publish_at is already a proper UTC ISO string with Z — parse directly.
document.querySelectorAll('.badge-scheduled[data-utc]').forEach(function (el) {
    var local = new Date(el.dataset.utc).toLocaleString();
    el.textContent = 'Scheduled \xb7 ' + local;
    el.title = local;
});
</script>

<?php render_footer(); ?>
