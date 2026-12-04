<?php
/**
 * Serves verification (ID) documents only to people allowed to see them.
 * Direct access to assets/uploads/verification/ is blocked by the .htaccess there.
 *
 *   modules/shared/document.php/assets/uploads/verification/<file>      (shown in the browser)
 *   ...?download=1                                                       (saved as a file)
 *
 * The file path is in the URL path (not ?f=) so it still ends in .png/.pdf/.docx,
 * which the document viewer uses to pick how to show it.
 *
 * Allowed: the owner, admins, and a client whose job the worker applied to.
 */
require_once '../../includes/config.php';
require_once '../../includes/auth.php';

function denyDocument($code, $text) {
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    echo $text;
    exit;
}

if (!isLoggedIn()) denyDocument(401, 'Please log in to view this document.');
session_write_close();

$rel = ltrim(rawurldecode($_SERVER['PATH_INFO'] ?? ''), '/');
// Older accounts may have their ID directly in assets/uploads/; only files listed as
// someone's verification document are ever served (checked below).
if (!preg_match('#^assets/uploads/([A-Za-z0-9_\-]+/)?[A-Za-z0-9_.\- ]+$#', $rel) || str_contains($rel, '..')) {
    denyDocument(404, 'Document not found.');
}
$abs  = realpath(__DIR__ . '/../../' . $rel);
$root = realpath(__DIR__ . '/../../assets/uploads');
if (!$abs || !$root || !str_starts_with($abs, $root . DIRECTORY_SEPARATOR) || !is_file($abs)) {
    denyDocument(404, 'Document not found.');
}

// Who owns this file? (users.verification_docs holds a JSON list or a single path)
$me   = (int)$_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';
$name = basename($rel);
$owner_id = null;
$s = $pdo->prepare("SELECT id, verification_docs FROM users WHERE verification_docs LIKE ?");
$s->execute(['%' . str_replace(['%', '_'], ['\%', '\_'], $name) . '%']);
foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $u) {
    if (in_array($rel, getVerificationDocs($u['verification_docs']), true)) { $owner_id = (int)$u['id']; break; }
}
if ($owner_id === null) denyDocument(404, 'Document not found.');

$allowed = $role === 'admin' || $owner_id === $me;
if (!$allowed && $role === 'client') {
    // A client may check the ID of a worker who applied to one of their jobs
    $s = $pdo->prepare("SELECT 1 FROM job_matches jm JOIN job_requests j ON j.id = jm.job_id WHERE jm.worker_id = ? AND j.client_id = ? LIMIT 1");
    $s->execute([$owner_id, $me]);
    $allowed = (bool)$s->fetchColumn();
}
if (!$allowed) denyDocument(403, 'You are not allowed to view this document.');

$types = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'gif' => 'image/gif', 'webp' => 'image/webp',
          'pdf' => 'application/pdf',
          'doc' => 'application/msword',
          'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
$ext = strtolower(pathinfo($abs, PATHINFO_EXTENSION));
$download = isset($_GET['download']) || !in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'pdf', 'docx'], true);

header('Content-Type: ' . ($types[$ext] ?? 'application/octet-stream'));
header('Content-Length: ' . filesize($abs));
header('Content-Disposition: ' . ($download ? 'attachment' : 'inline') . '; filename="' . str_replace('"', '', $name) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=600');
readfile($abs);
