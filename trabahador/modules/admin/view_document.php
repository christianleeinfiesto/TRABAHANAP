<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('admin');

// Documents are opened per user: view_document.php?user=ID&doc=N[&from=user]
$user_id = (int)($_GET['user'] ?? 0);
$stmt = $pdo->prepare("SELECT id, full_name, email, role, is_verified, verification_docs FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$owner = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$owner) {
    $_SESSION['error'] = "User not found.";
    header("Location: verify_docs.php");
    exit;
}

// Opened from a user's profile (view_user.php) or from the Verify Docs list
$from_user = ($_GET['from'] ?? '') === 'user';
$back_url  = $from_user ? 'view_user.php?id=' . $user_id : 'verify_docs.php';
$back_text = $from_user ? 'Back to ' . $owner['full_name'] : 'Back to Verify Docs';
$from_qs   = $from_user ? '&from=user' : '';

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
    $url  = docUrl($doc['rel']);   // private: served by modules/shared/document.php after an access check
    $is_image = str_starts_with($mime, 'image/');
    $is_pdf   = $mime === 'application/pdf' || $ext === 'pdf';
    $is_docx  = $ext === 'docx';
    $dims     = $is_image ? @getimagesize($doc['abs']) : false;   // [width, height] as uploaded
}

$is_pending = !$owner['is_verified'] && count($docs) > 0;
$is_image_ext = fn($p) => in_array(strtolower(pathinfo($p, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
$viewer_attrs = $docs ? docViewerAttrs(array_column($docs, 'rel'), $index, 'Documents: ' . $owner['full_name']) : '';

// ---------- Admin layout (header.php / footer.php) ----------
$page_title = 'Verification Documents';
$breadcrumb = '<a href="dashboard.php">Home</a> / <a href="verify_docs.php">Verify Docs</a> / ' . htmlspecialchars($owner['full_name']);
$page_head  = docViewerAssets();
$page_css = <<<'CSS'
    .vdoc-panel { background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 6px; box-shadow: 0 6px 20px rgba(0,0,0,0.06); padding: 24px; }

    .owner { display: flex; align-items: center; gap: 14px; flex-wrap: wrap; }
    .owner .owner-avatar { width: 48px; height: 48px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 20px; background: rgba(13, 148, 136, 0.14); color: var(--brand-dark); flex-shrink: 0; }
    .owner h4 { margin: 0; font-weight: 700; }
    .role-badge { padding: 3px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; text-transform: uppercase; background: rgba(13, 148, 136, 0.12); color: var(--brand-dark); }
    .state { padding: 4px 12px; border-radius: 6px; font-size: 12px; font-weight: 700; }
    .state.pending { background: rgba(246,194,62,0.2); color: #9a7300; }
    .state.verified { background: rgba(13, 148, 136, 0.14); color: var(--brand-dark); }
    html[data-bs-theme="dark"] .owner .owner-avatar, html[data-bs-theme="dark"] .role-badge, html[data-bs-theme="dark"] .state.verified { color: var(--brand-light); }
    html[data-bs-theme="dark"] .state.pending { color: #f6c23e; }

    /* Thumbnails of all documents */
    .thumbs { display: flex; gap: 10px; flex-wrap: wrap; margin: 20px 0 16px; }
    .thumb { width: 96px; text-decoration: none; color: var(--th-text-2); border: 2px solid var(--th-border); border-radius: 6px; padding: 6px; text-align: center; background: var(--th-surface-2); transition: border-color 0.15s, transform 0.15s; }
    .thumb:hover { border-color: var(--brand); transform: translateY(-2px); color: var(--th-text); }
    .thumb.active { border-color: var(--brand); box-shadow: 0 0 0 3px rgba(13, 148, 136, 0.18); }
    .thumb img, .thumb .ficon { width: 100%; height: 64px; object-fit: contain; border-radius: 4px; display: flex; align-items: center; justify-content: center; font-size: 26px; background: var(--th-surface-3); color: #e74a3b; }
    .thumb span { display: block; font-size: 11px; font-weight: 700; margin-top: 4px; }

    /* Selected document (bottom padding keeps the counter off the image) */
    .preview { background: #3b3f45; border-radius: 6px; min-height: 360px; display: flex; align-items: center; justify-content: center; padding: 16px 64px 36px; position: relative; }
    /* Image: same shape as uploaded (never stretched or cropped, never enlarged past its real size) */
    .preview img { width: auto; height: auto; max-width: 100%; max-height: 75vh; border-radius: 2px; box-shadow: 0 4px 16px rgba(0,0,0,0.35); cursor: zoom-in; background: #fff; image-orientation: from-image; }
    .preview iframe { width: 100%; height: 80vh; border: 0; border-radius: 4px; background: #fff; }
    /* Word file: real pages with the document's own size, margins and layout */
    .preview.is-docx { display: block; padding: 0 0 32px; }
    .preview .docx-pages { width: 100%; max-height: 80vh; overflow: auto; border-radius: 6px 6px 0 0; }
    .preview .docx-pages .docx-wrapper { background: transparent !important; padding: 24px 16px !important; display: flex; flex-direction: column; align-items: center; }
    .preview .docx-pages .docx-wrapper > section.docx { box-shadow: 0 4px 16px rgba(0,0,0,0.45) !important; margin-bottom: 24px !important; color: #000; flex-shrink: 0; }
    .preview .docx-pages .dv-docx { background: #fff; color: #222; max-width: 800px; margin: 24px auto; padding: 40px 48px; border-radius: 2px; }
    .preview.is-docx .nav-arrow { top: 40%; }
    .preview .doc-msg { color: #fff; text-align: center; }
    .preview .nav-arrow { position: absolute; top: 50%; transform: translateY(-50%); width: 42px; height: 42px; border-radius: 50%; background: rgba(255,255,255,0.9); color: #222; display: flex; align-items: center; justify-content: center; text-decoration: none; box-shadow: 0 2px 8px rgba(0,0,0,0.3); }
    .preview .nav-arrow:hover { background: #fff; color: #000; }
    .preview .nav-arrow.prev { left: 12px; }
    .preview .nav-arrow.next { right: 12px; }
    .preview .counter { position: absolute; bottom: 9px; left: 0; right: 0; text-align: center; font-size: 12px; font-weight: 600; color: rgba(255,255,255,0.8); }

    .file-info { margin-top: 16px; padding: 14px 16px; background: var(--th-surface-2); border: 1px solid var(--th-border); border-radius: 6px; font-size: 14px; }
    .file-info .label { font-weight: 600; color: var(--th-text-2); }
    .file-info .fname { word-break: break-all; }
    .doc-actions { display: flex; gap: 8px; flex-wrap: wrap; }
    @media (max-width: 576px) { .preview { padding: 12px 12px 36px; } .preview .nav-arrow { width: 36px; height: 36px; } }
CSS;
include 'header.php';
?>
<a href="<?= htmlspecialchars($back_url) ?>" class="btn btn-outline-secondary btn-sm mb-3"><i class="fas fa-arrow-left me-1"></i> <?= htmlspecialchars($back_text) ?></a>

<?php if (!empty($_SESSION['error'])): ?>
    <div class="alert alert-danger"><?= htmlspecialchars($_SESSION['error']) ?></div>
    <?php unset($_SESSION['error']); ?>
<?php endif; ?>

<div class="vdoc-panel">
    <!-- Owner -->
    <div class="owner">
        <div class="owner-avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr(trim($owner['full_name']) ?: '?', 0, 1))) ?></div>
        <div class="flex-grow-1">
            <h4><a href="view_user.php?id=<?= $user_id ?>" class="text-reset text-decoration-none"><?= htmlspecialchars($owner['full_name']) ?></a></h4>
            <div class="text-muted small"><?= htmlspecialchars($owner['email']) ?></div>
        </div>
        <span class="role-badge"><?= ucfirst(htmlspecialchars($owner['role'])) ?></span>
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
                <a href="?user=<?= $user_id ?>&doc=<?= $i ?><?= $from_qs ?>" class="thumb <?= $i === $index ? 'active' : '' ?>" title="<?= htmlspecialchars(basename($d['rel'])) ?>">
                    <?php if ($is_image_ext($d['rel'])): ?>
                        <img src="<?= htmlspecialchars(docUrl($d['rel'])) ?>" alt="" loading="lazy">
                    <?php else: ?>
                        <div class="ficon"><i class="fas fa-file-<?= str_ends_with(strtolower($d['rel']), '.pdf') ? 'pdf' : (preg_match('/\.docx?$/i', $d['rel']) ? 'word' : 'alt') ?>"></i></div>
                    <?php endif; ?>
                    <span>Document <?= $i + 1 ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <!-- Selected document -->
        <div class="preview">
            <?php if ($is_image): ?>
                <img width="<?= $dims ? (int)$dims[0] : '' ?>" height="<?= $dims ? (int)$dims[1] : '' ?>" src="<?= htmlspecialchars($url) ?>" alt="Verification document <?= $index + 1 ?>" title="Click to view full screen" <?= $viewer_attrs ?>>
            <?php elseif ($is_pdf): ?>
                <iframe src="<?= htmlspecialchars($url) ?>" title="Verification document <?= $index + 1 ?>"></iframe>
            <?php elseif ($is_docx): ?>
                <div id="docxLoading" class="doc-msg"><i class="fas fa-spinner fa-spin fa-2x mb-2"></i><div>Loading document…</div></div>
                <div id="docxContent" class="docx-pages" style="display:none;"></div>
            <?php elseif ($ext === 'doc'): ?>
                <div class="doc-msg">
                    <i class="fas fa-file-word fa-3x mb-3"></i>
                    <p class="mb-0">Old Word (.doc) files can't be previewed in the browser. Please download it.</p>
                </div>
            <?php else: ?>
                <div class="doc-msg">
                    <i class="fas fa-file fa-3x mb-3"></i>
                    <p class="mb-0">This file type (<?= strtoupper(htmlspecialchars($ext)) ?>) can't be previewed. Please download it.</p>
                </div>
            <?php endif; ?>

            <?php if (count($docs) > 1): ?>
                <?php if ($index > 0): ?>
                    <a class="nav-arrow prev" href="?user=<?= $user_id ?>&doc=<?= $index - 1 ?><?= $from_qs ?>" aria-label="Previous document"><i class="fas fa-chevron-left"></i></a>
                <?php endif; ?>
                <?php if ($index < count($docs) - 1): ?>
                    <a class="nav-arrow next" href="?user=<?= $user_id ?>&doc=<?= $index + 1 ?><?= $from_qs ?>" aria-label="Next document"><i class="fas fa-chevron-right"></i></a>
                <?php endif; ?>
                <span class="counter">Document <?= $index + 1 ?> of <?= count($docs) ?></span>
            <?php endif; ?>
        </div>

        <div class="file-info d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <span class="label">File:</span> <span class="fname"><?= htmlspecialchars($filename) ?></span><br>
                <span class="label">Size:</span> <?= number_format($size / 1024, 1) ?> KB · <span class="label">Type:</span> <?= htmlspecialchars($mime) ?><?php if (!empty($dims)): ?> · <span class="label">Size as uploaded:</span> <?= (int)$dims[0] ?> × <?= (int)$dims[1] ?> px (<?= $dims[0] > $dims[1] ? 'landscape' : ($dims[0] < $dims[1] ? 'portrait' : 'square') ?>)<?php endif; ?>
            </div>
            <div class="doc-actions">
                <button type="button" class="btn btn-success" <?= $viewer_attrs ?>><i class="fas fa-expand me-1"></i> Full screen</button>
                <a href="<?= htmlspecialchars($url) ?>" target="_blank" rel="noopener" class="btn btn-outline-primary"><i class="fas fa-up-right-from-square me-1"></i> Open</a>
                <a href="<?= htmlspecialchars($url) ?>?download=1" class="btn btn-outline-success"><i class="fas fa-download me-1"></i> Download</a>
            </div>
        </div>

        <?php if ($is_pending): ?>
            <div class="d-flex justify-content-end gap-2 flex-wrap mt-3 pt-3 border-top doc-actions">
                <a href="verify_docs.php?reject=<?= $user_id ?>" class="btn btn-danger" onclick="return confirm('Reject these documents? They will be deleted and the user will be asked to upload again.')"><i class="fas fa-times me-1"></i> Reject</a>
                <a href="verify_docs.php?approve=<?= $user_id ?>" class="btn btn-success" onclick="return confirm('Approve and verify this user?')"><i class="fas fa-check me-1"></i> Approve</a>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php
if (!empty($is_docx)) {
    // Draw the Word file as real pages, like it looks in Word (renderDocxPages comes from docviewer.js)
    $page_js = '<script>
        document.addEventListener("DOMContentLoaded", function () {
            var box = document.getElementById("docxContent");
            fetch(' . json_encode($url) . ', { credentials: "same-origin" })
                .then(function (r) { if (!r.ok) throw new Error(r.status); return r.arrayBuffer(); })
                .then(function (buf) { box.style.display = "block"; return window.renderDocxPages(buf, box); })
                .then(function () {
                    document.getElementById("docxLoading").style.display = "none";
                    box.closest(".preview").classList.add("is-docx");
                })
                .catch(function () {
                    box.style.display = "none";
                    document.getElementById("docxLoading").innerHTML = "Could not preview this document. Please download it.";
                });
        });
    </script>';
}
include 'footer.php';
