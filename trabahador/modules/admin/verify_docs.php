<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('admin');

// Handle approve/reject (only for client/worker accounts that exist)
if (isset($_GET['approve']) || isset($_GET['reject'])) {
    $approve = isset($_GET['approve']);
    $id = (int)($approve ? $_GET['approve'] : $_GET['reject']);
    $s = $pdo->prepare("SELECT id, full_name, verification_docs FROM users WHERE id = ? AND role IN ('client', 'worker')");
    $s->execute([$id]);
    $target = $s->fetch(PDO::FETCH_ASSOC);

    if (!$target) {
        $_SESSION['error'] = "User not found.";
    } elseif ($approve) {
        $pdo->prepare("UPDATE users SET is_verified=1 WHERE id=?")->execute([$id]);
        notifyUser($pdo, $id, 'system', 'Verification Approved', 'Your account has been verified.', 'modules/{role}/profile.php');
        logAdminAction($pdo, 'verify_user', $id, 'Approved verification of ' . $target['full_name']);
        $_SESSION['success'] = "User verified successfully.";
    } else {
        // Remove the rejected ID files too, so they don't stay on the server
        foreach (getVerificationDocs($target['verification_docs']) as $rel) {
            $abs = realpath(__DIR__ . '/../../' . $rel);
            $root = realpath(__DIR__ . '/../../assets/uploads');
            if ($abs && $root && str_starts_with($abs, $root . DIRECTORY_SEPARATOR) && is_file($abs)) @unlink($abs);
        }
        $pdo->prepare("UPDATE users SET verification_docs=NULL, is_verified=0 WHERE id=?")->execute([$id]);
        notifyUser($pdo, $id, 'system', 'Verification Rejected', 'Your verification document was rejected. Please upload a valid ID.', 'modules/{role}/profile.php?open_verify=1');
        logAdminAction($pdo, 'reject_verification', $id, 'Rejected verification documents of ' . $target['full_name']);
        $_SESSION['success'] = "Document rejected and removed.";
    }
    header("Location: verify_docs.php");
    exit;
}

// Fetch pending documents for BOTH Clients and Workers
$stmt = $pdo->query("
    SELECT id, full_name, email, role, verification_docs, profile_picture, created_at
    FROM users
    WHERE role IN ('worker', 'client')
    AND is_verified=0
    AND verification_docs IS NOT NULL
    ORDER BY created_at DESC
");
$pending = $stmt->fetchAll();
$total_pending = count($pending);

// Count verified users (workers and clients)
$verified_count = $pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('worker', 'client') AND is_verified=1")->fetchColumn();

// Count unverified users with no document
$no_doc_count = $pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('worker', 'client') AND is_verified=0 AND (verification_docs IS NULL OR verification_docs='')")->fetchColumn();

$page_title = 'Verify Documents';
$breadcrumb = 'Home / Verify Docs';

include 'header.php';
?>

<style>
    .vd-wrap { animation: vdIn 0.35s ease both; }
    @keyframes vdIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
    @media (prefers-reduced-motion: reduce) { .vd-wrap, .vd-row { animation: none !important; } }

    /* ---------- Stat tiles ---------- */
    .vd-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-bottom: 22px; }
    @media (max-width: 768px) { .vd-stats { grid-template-columns: 1fr; } }
    .vd-stat {
        display: flex; align-items: center; gap: 14px;
        background: var(--th-surface); border: 1px solid var(--th-border);
        border-radius: 6px; padding: 18px 20px;
        box-shadow: 0 4px 14px rgba(0,0,0,0.04);
        position: relative; overflow: hidden;
    }
    .vd-stat::before { content: ""; position: absolute; left: 0; top: 0; bottom: 0; width: 4px; }
    .vd-stat .ico { width: 48px; height: 48px; border-radius: 6px; display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0; }
    .vd-stat .num { font-size: 28px; font-weight: 800; line-height: 1; color: var(--th-text); }
    .vd-stat .lbl { font-size: 13px; color: var(--th-muted); margin-top: 4px; font-weight: 600; }
    .vd-stat.pending::before { background: #f6c23e; }
    .vd-stat.pending .ico { background: rgba(246,194,62,0.18); color: #d69e00; }
    .vd-stat.verified::before { background: #2dd4bf; }
    .vd-stat.verified .ico { background: rgba(45, 212, 191,0.15); color: #0d5a54; }
    .vd-stat.nodoc::before { background: #858796; }
    .vd-stat.nodoc .ico { background: var(--th-surface-3); color: var(--th-muted); }
    .vd-stat.pending.has-items { box-shadow: 0 6px 20px rgba(246,194,62,0.22); border-color: rgba(246,194,62,0.5); }

    /* ---------- Main card ---------- */
    .vd-card { background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 6px; overflow: hidden; box-shadow: 0 8px 26px rgba(0,0,0,0.06); }
    .vd-head {
        position: relative; overflow: hidden;
        display: flex; justify-content: space-between; align-items: center; gap: 14px; flex-wrap: wrap;
        padding: 20px 22px; color: #fff;
        background: linear-gradient(135deg, #115e59 0%, #0f766e 60%, #2dd4bf 100%);
    }
    .vd-head::after {
        content: "\f2c2"; font-family: "Font Awesome 6 Free"; font-weight: 900;
        position: absolute; right: 230px; top: -26px; font-size: 120px;
        color: rgba(255,255,255,0.08); transform: rotate(-12deg); pointer-events: none;
    }
    @media (max-width: 768px) { .vd-head::after { right: 10px; } }
    .vd-head h5 { margin: 0; font-weight: 700; position: relative; z-index: 1; }
    .vd-head p { margin: 2px 0 0; font-size: 13px; opacity: 0.85; position: relative; z-index: 1; }
    .vd-search { position: relative; width: 260px; max-width: 100%; z-index: 1; }
    .vd-search i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: rgba(255,255,255,0.75); }
    .vd-search input {
        width: 100%; border: 1px solid rgba(255,255,255,0.3); border-radius: 6px;
        padding: 8px 14px 8px 38px; font-size: 14px;
        background: rgba(255,255,255,0.16); color: #fff; outline: none; transition: background 0.2s;
    }
    .vd-search input::placeholder { color: rgba(255,255,255,0.75); }
    .vd-search input:focus { background: rgba(255,255,255,0.26); }

    /* ---------- Rows ---------- */
    .vd-list { padding: 8px 14px 14px; }
    .vd-row {
        display: grid;
        grid-template-columns: minmax(220px, 1.6fr) 110px 150px auto;
        align-items: center; gap: 14px;
        padding: 14px; margin-top: 8px;
        border: 1px solid var(--th-border); border-radius: 6px;
        background: var(--th-surface);
        transition: border-color 0.15s, box-shadow 0.15s, transform 0.15s;
        animation: vdIn 0.3s ease both;
    }
    .vd-row:hover { border-color: rgba(15, 118, 110,0.45); box-shadow: 0 6px 16px rgba(15, 118, 110,0.10); transform: translateY(-1px); }
    @media (max-width: 900px) { .vd-row { grid-template-columns: 1fr; } }

    .vd-user { display: flex; align-items: center; gap: 12px; min-width: 0; }
    .vd-avatar { width: 44px; height: 44px; border-radius: 50%; object-fit: cover; flex-shrink: 0; }
    .vd-initial { display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 17px; background: rgba(15, 118, 110,0.14); color: #0f766e; }
    .vd-name { font-weight: 700; color: var(--th-text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .vd-email { font-size: 12.5px; color: var(--th-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }

    .badge-role { padding: 4px 11px; border-radius: 6px; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.3px; justify-self: start; }
    .badge-role.worker { background: rgba(45, 212, 191,0.15); color: #0d5a54; }
    .badge-role.client { background: rgba(15, 118, 110,0.14); color: #0f766e; }
    html[data-bs-theme="dark"] .badge-role.worker { color: #5fe0b0; }
    html[data-bs-theme="dark"] .badge-role.client { color: #8faaf5; }

    .vd-meta { font-size: 12.5px; color: var(--th-muted); line-height: 1.5; }
    .vd-meta strong { color: var(--th-text-2); }
    .vd-pending { display: inline-flex; align-items: center; gap: 5px; font-size: 11.5px; font-weight: 700; color: #9a7300; background: rgba(246,194,62,0.18); padding: 2px 9px; border-radius: 6px; }
    html[data-bs-theme="dark"] .vd-pending { color: #f6c23e; }

    .vd-actions { display: flex; gap: 6px; justify-content: flex-end; flex-wrap: wrap; }
    .vd-actions .btn { border-radius: 6px; font-size: 13px; font-weight: 600; padding: 6px 14px; }
    .btn-view { background: #0f766e; border-color: #0f766e; color: #fff; }
    .btn-view:hover { background: #115e59; border-color: #115e59; color: #fff; }
    @media (max-width: 900px) { .vd-actions { justify-content: flex-start; } }

    /* ---------- Empty / no match ---------- */
    .vd-empty { text-align: center; padding: 50px 20px; }
    .vd-empty .icon { width: 84px; height: 84px; margin: 0 auto 14px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 34px; background: rgba(45, 212, 191,0.15); color: #2dd4bf; }
    .vd-empty h5 { font-weight: 700; color: var(--th-text); }
    #vdNoMatch { display: none; }
</style>

<div class="vd-wrap">

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
    <?php endif; ?>

    <!-- Stat tiles -->
    <div class="vd-stats">
        <div class="vd-stat pending <?= $total_pending ? 'has-items' : '' ?>">
            <div class="ico"><i class="fas fa-hourglass-half"></i></div>
            <div><div class="num"><?= $total_pending ?></div><div class="lbl">Waiting for review</div></div>
        </div>
        <div class="vd-stat verified">
            <div class="ico"><i class="fas fa-user-check"></i></div>
            <div><div class="num"><?= (int)$verified_count ?></div><div class="lbl">Verified users</div></div>
        </div>
        <div class="vd-stat nodoc">
            <div class="ico"><i class="fas fa-file-circle-xmark"></i></div>
            <div><div class="num"><?= (int)$no_doc_count ?></div><div class="lbl">No document yet</div></div>
        </div>
    </div>

    <!-- Pending list -->
    <div class="vd-card">
        <div class="vd-head">
            <div>
                <h5><i class="fas fa-id-card me-2"></i>Pending Verification</h5>
                <p>Open each user's documents, then approve or reject.</p>
            </div>
            <?php if ($pending): ?>
                <div class="vd-search">
                    <i class="fas fa-search"></i>
                    <input type="text" id="liveSearch" placeholder="Search name or email…" autocomplete="off">
                </div>
            <?php endif; ?>
        </div>

        <?php if (empty($pending)): ?>
            <div class="vd-empty">
                <div class="icon"><i class="fas fa-check"></i></div>
                <h5>All caught up!</h5>
                <p class="text-muted mb-0">No documents are waiting for verification.</p>
            </div>
        <?php else: ?>
            <div class="vd-list" id="docList">
                <?php foreach ($pending as $idx => $u): ?>
                    <?php $docs = getVerificationDocs($u['verification_docs']); ?>
                    <div class="vd-row" data-search="<?= htmlspecialchars(strtolower($u['full_name'] . ' ' . $u['email'])) ?>" style="animation-delay: <?= min($idx, 8) * 40 ?>ms">
                        <div class="vd-user">
                            <?php if (!empty($u['profile_picture']) && file_exists('../../' . $u['profile_picture'])): ?>
                                <img src="../../<?= htmlspecialchars($u['profile_picture']) ?>" class="vd-avatar" alt="">
                            <?php else: ?>
                                <span class="vd-avatar vd-initial"><?= htmlspecialchars(mb_strtoupper(mb_substr(trim($u['full_name']) ?: '?', 0, 1))) ?></span>
                            <?php endif; ?>
                            <div style="min-width:0;">
                                <div class="vd-name"><?= htmlspecialchars($u['full_name']) ?></div>
                                <div class="vd-email"><?= htmlspecialchars($u['email']) ?></div>
                            </div>
                        </div>

                        <span class="badge-role <?= htmlspecialchars($u['role']) ?>"><?= ucfirst(htmlspecialchars($u['role'])) ?></span>

                        <div class="vd-meta">
                            <strong><i class="fas fa-paperclip me-1"></i><?= count($docs) ?> document<?= count($docs) != 1 ? 's' : '' ?></strong><br>
                            <span class="vd-pending"><i class="fas fa-clock"></i> Pending</span>
                        </div>

                        <div class="vd-actions">
                            <a href="view_document.php?user=<?= (int)$u['id'] ?>" class="btn btn-view">
                                <i class="fas fa-eye me-1"></i> View<?= count($docs) > 1 ? ' (' . count($docs) . ')' : '' ?>
                            </a>
                            <a href="?approve=<?= (int)$u['id'] ?>" class="btn btn-success" onclick="return confirm('Approve and verify <?= htmlspecialchars(addslashes($u['full_name']), ENT_QUOTES) ?>?')">
                                <i class="fas fa-check me-1"></i> Approve
                            </a>
                            <a href="?reject=<?= (int)$u['id'] ?>" class="btn btn-outline-danger" onclick="return confirm('Reject these documents? The user will be asked to upload again.')">
                                <i class="fas fa-times me-1"></i> Reject
                            </a>
                        </div>
                    </div>
                <?php endforeach; ?>

                <div class="vd-empty" id="vdNoMatch">
                    <h5 class="mb-1">No matches</h5>
                    <p class="text-muted mb-0">Try a different name or email.</p>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Live search -->
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const input = document.getElementById('liveSearch');
        if (!input) return;
        const rows = document.querySelectorAll('#docList .vd-row');
        const noMatch = document.getElementById('vdNoMatch');
        input.addEventListener('input', function () {
            const q = this.value.toLowerCase().trim();
            let shown = 0;
            rows.forEach(row => {
                const hit = !q || row.dataset.search.includes(q);
                row.style.display = hit ? '' : 'none';
                if (hit) shown++;
            });
            noMatch.style.display = shown ? 'none' : 'block';
        });
    });
</script>

<?php include 'footer.php'; ?>
