<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('admin');

// Documents are opened per user: view_document.php?user=ID&doc=N
$user_id = (int)($_GET['user'] ?? 0);
$stmt = $pdo->prepare("SELECT id, full_name, email, role, is_verified, verification_docs FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$owner = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$owner) {
    $_SESSION['error'] = "User not found.";
    header("Location: verify_docs.php");
    exit;
}

// Keep only files that really exist inside assets/uploads
$project_root = realpath(__DIR__ . '/../..');
$uploads_root = realpath($project_root . '/assets/uploads');
$docs = [];
foreach (getVerificationDocs($owner['verification_docs']) as $rel) {
    $abs = realpath($project_root . '/' . $rel);
    if ($abs && $uploads_root && str_starts_with($abs, $uploads_root . DIRECTORY_SEPARATOR) && is_file($abs)) {
        $docs[] = ['rel' => $rel, 'abs' => $abs];
    }
}

$index = max(0, min((int)($_GET['doc'] ?? 0), count($docs) - 1));
$doc = $docs[$index] ?? null;

if ($doc) {
    $filename = basename($doc['rel']);
    $ext  = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    $mime = mime_content_type($doc['abs']) ?: 'application/octet-stream';
    $size = filesize($doc['abs']);
    $url  = '../../' . implode('/', array_map('rawurlencode', explode('/', $doc['rel'])));
    $is_image = str_starts_with($mime, 'image/');
    $is_pdf   = $mime === 'application/pdf' || $ext === 'pdf';
    $is_docx  = $ext === 'docx';
}

$is_pending = !$owner['is_verified'] && count($docs) > 0;
$is_image_ext = fn($p) => in_array(strtolower(pathinfo($p, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Verification Documents – TrabaHanap</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <?php if (!empty($is_docx)): ?>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/mammoth/1.6.0/mammoth.browser.min.js"></script>
    <?php endif; ?>
    <style>
        body { background: var(--th-bg); }
        .page { width: min(1040px, calc(100% - 32px)); margin: 20px auto 40px; }
        .panel { background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 6px; box-shadow: 0 6px 20px rgba(0,0,0,0.08); padding: 24px; }

        .owner { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
        .owner .avatar { width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 20px; background: rgba(15, 118, 110,0.14); color: #0f766e; }
        .owner h4 { margin: 0; font-weight: 700; }
        .role-badge { padding: 3px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
        .role-badge.worker { background: rgba(45, 212, 191,0.15); color: #0d5a54; }
        .role-badge.client { background: rgba(15, 118, 110,0.14); color: #0f766e; }
        .state { padding: 4px 12px; border-radius: 6px; font-size: 12px; font-weight: 700; }
        .state.pending { background: rgba(246,194,62,0.2); color: #9a7300; }
        .state.verified { background: rgba(45, 212, 191,0.15); color: #0d5a54; }

        /* Thumbnails of all documents */
        .thumbs { display: flex; gap: 10px; flex-wrap: wrap; margin: 20px 0 16px; }
        .thumb {
            width: 96px; text-decoration: none; color: var(--th-text-2);
            border: 2px solid var(--th-border); border-radius: 6px; padding: 6px; text-align: center;
            background: var(--th-surface-2); transition: border-color 0.15s, transform 0.15s;
        }
        .thumb:hover { border-color: #0f766e; transform: translateY(-2px); color: var(--th-text); }
        .thumb.active { border-color: #0f766e; box-shadow: 0 0 0 3px rgba(15, 118, 110,0.18); }
        .thumb img, .thumb .ficon { width: 100%; height: 64px; object-fit: cover; border-radius: 8px; display: flex; align-items: center; justify-content: center; font-size: 26px; background: var(--th-surface-3); color: #e74a3b; }
        .thumb span { display: block; font-size: 11px; font-weight: 700; margin-top: 4px; }

        /* Preview */
        .preview { background: #3b3f45; border-radius: 6px; min-height: 360px; display: flex; align-items: center; justify-content: center; padding: 16px; position: relative; }
        .preview img { max-width: 100%; max-height: 70vh; border-radius: 6px; box-shadow: 0 4px 16px rgba(0,0,0,0.35); }
        .preview iframe { width: 100%; height: 70vh; border: 0; border-radius: 6px; background: #fff; }
        .preview .docx { background: #fff; color: #222; width: 100%; max-height: 70vh; overflow-y: auto; padding: 32px; border-radius: 6px; text-align: left; }
        .preview .nav-arrow {
            position: absolute; top: 50%; transform: translateY(-50%);
            width: 42px; height: 42px; border-radius: 50%; border: 0;
            background: rgba(255,255,255,0.85); color: #222; display: flex; align-items: center; justify-content: center;
            text-decoration: none; box-shadow: 0 2px 8px rgba(0,0,0,0.3);
        }
        .preview .nav-arrow:hover { background: #fff; color: #000; }
        .preview .nav-arrow.prev { left: 12px; }
        .preview .nav-arrow.next { right: 12px; }
        .preview .counter { position: absolute; bottom: 10px; right: 14px; font-size: 12px; color: rgba(255,255,255,0.8); }

        .file-info { margin-top: 16px; padding: 14px 16px; background: var(--th-surface-2); border-radius: 6px; font-size: 14px; }
        .file-info .label { font-weight: 600; color: var(--th-text-2); }
        .actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .actions .btn { border-radius: 6px; font-weight: 600; padding: 8px 20px; }
    </style>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=3"></script>
</head>
<body>
<div class="page">
    <a href="verify_docs.php" class="btn btn-outline-secondary btn-sm mb-3"><i class="fas fa-arrow-left me-1"></i> Back to Verify Docs</a>

    <div class="panel">
        <!-- Owner -->
        <div class="owner">
            <div class="avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr(trim($owner['full_name']) ?: '?', 0, 1))) ?></div>
            <div class="flex-grow-1">
                <h4><?= htmlspecialchars($owner['full_name']) ?></h4>
                <div class="text-muted small"><?= htmlspecialchars($owner['email']) ?></div>
            </div>
            <span class="role-badge <?= htmlspecialchars($owner['role']) ?>"><?= ucfirst(htmlspecialchars($owner['role'])) ?></span>
            <?php if ($owner['is_verified']): ?>
                <span class="state verified"><i class="fas fa-check-circle me-1"></i> Verified</span>
            <?php elseif ($is_pending): ?>
                <span class="state pending"><i class="fas fa-clock me-1"></i> Pending review</span>
            <?php endif; ?>
        </div>

        <?php if (!$doc): ?>
            <div class="alert alert-warning mt-4 mb-0">
                <i class="fas fa-exclamation-triangle me-1"></i>
                This user has no verification documents on file<?= trim((string)$owner['verification_docs']) !== '' ? ' (the saved file could not be found on the server)' : '' ?>.
            </div>
        <?php else: ?>
            <!-- All documents -->
            <div class="thumbs">
                <?php foreach ($docs as $i => $d): ?>
                    <a href="?user=<?= $user_id ?>&doc=<?= $i ?>" class="thumb <?= $i === $index ? 'active' : '' ?>" title="<?= htmlspecialchars(basename($d['rel'])) ?>">
                        <?php if ($is_image_ext($d['rel'])): ?>
                            <img src="../../<?= htmlspecialchars(implode('/', array_map('rawurlencode', explode('/', $d['rel'])))) ?>" alt="">
                        <?php else: ?>
                            <div class="ficon"><i class="fas fa-file-<?= str_ends_with(strtolower($d['rel']), '.pdf') ? 'pdf' : 'alt' ?>"></i></div>
                        <?php endif; ?>
                        <span>Document <?= $i + 1 ?></span>
                    </a>
                <?php endforeach; ?>
            </div>

            <!-- Selected document -->
            <div class="preview">
                <?php if ($is_image): ?>
                    <img src="<?= htmlspecialchars($url) ?>" alt="Verification document <?= $index + 1 ?>">
                <?php elseif ($is_pdf): ?>
                    <iframe src="<?= htmlspecialchars($url) ?>" title="Verification document <?= $index + 1 ?>"></iframe>
                <?php elseif ($is_docx): ?>
                    <div id="docxLoading" class="text-white text-center"><i class="fas fa-spinner fa-spin fa-2x mb-2"></i><div>Loading document…</div></div>
                    <div id="docxContent" class="docx" style="display:none;"></div>
                    <script>
                        fetch(<?= json_encode($url) ?>)
                            .then(r => r.arrayBuffer())
                            .then(buf => mammoth.convertToHtml({ arrayBuffer: buf }))
                            .then(res => {
                                document.getElementById('docxLoading').style.display = 'none';
                                const box = document.getElementById('docxContent');
                                box.innerHTML = res.value;
                                box.style.display = 'block';
                            })
                            .catch(() => { document.getElementById('docxLoading').innerHTML = 'Could not preview this document. Please download it.'; });
                    </script>
                <?php else: ?>
                    <div class="text-white text-center">
                        <i class="fas fa-file fa-3x mb-3"></i>
                        <p class="mb-0">This file type (<?= strtoupper(htmlspecialchars($ext)) ?>) can't be previewed. Please download it.</p>
                    </div>
                <?php endif; ?>

                <?php if (count($docs) > 1): ?>
                    <?php if ($index > 0): ?>
                        <a class="nav-arrow prev" href="?user=<?= $user_id ?>&doc=<?= $index - 1 ?>" aria-label="Previous document"><i class="fas fa-chevron-left"></i></a>
                    <?php endif; ?>
                    <?php if ($index < count($docs) - 1): ?>
                        <a class="nav-arrow next" href="?user=<?= $user_id ?>&doc=<?= $index + 1 ?>" aria-label="Next document"><i class="fas fa-chevron-right"></i></a>
                    <?php endif; ?>
                    <span class="counter"><?= $index + 1 ?> / <?= count($docs) ?></span>
                <?php endif; ?>
            </div>

            <div class="file-info d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div>
                    <span class="label">File:</span> <?= htmlspecialchars($filename) ?><br>
                    <span class="label">Size:</span> <?= number_format($size / 1024, 1) ?> KB · <span class="label">Type:</span> <?= htmlspecialchars($mime) ?>
                </div>
                <div class="actions">
                    <a href="<?= htmlspecialchars($url) ?>" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="fas fa-up-right-from-square me-1"></i> Open</a>
                    <a href="<?= htmlspecialchars($url) ?>" download="<?= htmlspecialchars($filename) ?>" class="btn btn-outline-success"><i class="fas fa-download me-1"></i> Download</a>
                </div>
            </div>

            <?php if ($is_pending): ?>
                <div class="d-flex justify-content-end gap-2 flex-wrap mt-3 pt-3 border-top actions">
                    <a href="verify_docs.php?reject=<?= $user_id ?>" class="btn btn-danger" onclick="return confirm('Reject these documents? The user will be asked to upload again.')"><i class="fas fa-times me-1"></i> Reject</a>
                    <a href="verify_docs.php?approve=<?= $user_id ?>" class="btn btn-success" onclick="return confirm('Approve and verify this user?')"><i class="fas fa-check me-1"></i> Approve</a>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
</body>
</html>
