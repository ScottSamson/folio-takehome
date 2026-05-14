<?php

require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/layout.php';

$slug = $_GET['id'] ?? '';

$stmt = db()->prepare('SELECT * FROM documents WHERE slug = ?');
$stmt->execute([$slug]);
$doc = $stmt->fetch();

if (!$doc) {
    http_response_code(404);
    render_header('Not found');
    ?>
    <div class="centered-message">
        <h1>Document not found</h1>
        <p>The link you used is invalid or has been removed.</p>
    </div>
    <?php
    render_footer();
    exit;
}

if (!empty($doc['publish_at']) && strtotime($doc['publish_at']) > time()) {
    http_response_code(403);
    render_header('Not yet available');
    ?>
    <div class="centered-message">
        <h1>Not yet available</h1>
        <p>This document is not yet available. Check back later.</p>
    </div>
    <?php
    render_footer();
    exit;
}

render_header($doc['title']);
?>

<h1 class="page-title"><?= h($doc['title']) ?></h1>

<pre class="doc-body"><?= h($doc['body']) ?></pre>

<?php render_footer(); ?>
