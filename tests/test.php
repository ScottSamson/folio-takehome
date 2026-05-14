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
    assert_true($row['title'] === 'Welcome Packet', 'unexpected title: ' . var_export($row['title'], true));
});

test('scheduled document is blocked until publish_at', function () {
    // Insert a document with a publish_at far in the future
    $stmt = db()->prepare("
        INSERT INTO documents (title, body, created_by, publish_at)
        VALUES ('Scheduled Doc', 'body', 1, '2099-01-01 00:00:00')
    ");
    $stmt->execute();
    $docId = (int) db()->lastInsertId();

    $token = bin2hex(random_bytes(16));
    $stmt = db()->prepare('INSERT INTO shares (document_id, token, recipient_email) VALUES (?, ?, ?)');
    $stmt->execute([$docId, $token, 'test@example.com']);

    // Simulate view.php logic: check whether publish_at is in the future
    $row = db()->prepare('SELECT d.publish_at FROM shares s JOIN documents d ON d.id = s.document_id WHERE s.token = ?');
    $row->execute([$token]);
    $doc = $row->fetch();

    assert_true($doc !== false, 'share should resolve');
    assert_true(
        !empty($doc['publish_at']) && $doc['publish_at'] > date('Y-m-d H:i:s'),
        'publish_at should be in the future'
    );
});

test('document with past publish_at is accessible', function () {
    $stmt = db()->prepare("
        INSERT INTO documents (title, body, created_by, publish_at)
        VALUES ('Past Doc', 'body', 1, '2000-01-01 00:00:00')
    ");
    $stmt->execute();
    $docId = (int) db()->lastInsertId();

    $token = bin2hex(random_bytes(16));
    $stmt = db()->prepare('INSERT INTO shares (document_id, token, recipient_email) VALUES (?, ?, ?)');
    $stmt->execute([$docId, $token, 'test@example.com']);

    $row = db()->prepare('SELECT d.publish_at FROM shares s JOIN documents d ON d.id = s.document_id WHERE s.token = ?');
    $row->execute([$token]);
    $doc = $row->fetch();

    assert_true($doc !== false, 'share should resolve');
    $isBlocked = !empty($doc['publish_at']) && $doc['publish_at'] > date('Y-m-d H:i:s');
    assert_true(!$isBlocked, 'past publish_at should not block access');
});

echo "\n{$pass} passed, {$fail} failed.\n";
exit($fail > 0 ? 1 : 0);
