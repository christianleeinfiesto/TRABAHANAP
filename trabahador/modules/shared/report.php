<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();

$uid  = (int)$_SESSION['user_id'];
$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['client', 'worker'], true)) {
    header("Location: ../" . urlencode($role) . "/dashboard.php");
    exit;
}

const REPORT_REASONS = [
    'no_show'      => 'Did not show up',
    'payment'      => 'Payment issue',
    'behavior'     => 'Rude or unprofessional behavior',
    'quality'      => 'Poor quality of work',
    'fraud'        => 'Scam or fraud',
    'harassment'   => 'Harassment or safety concern',
    'other'        => 'Other',
];

// People this user dealt with on a job: client <-> workers who applied to their jobs
if ($role === 'client') {
    $stmt = $pdo->prepare("
        SELECT u.id AS person_id, u.full_name, j.id AS job_id, j.title
        FROM job_matches jm
        JOIN job_requests j ON j.id = jm.job_id
        JOIN users u ON u.id = jm.worker_id
        WHERE j.client_id = ?
        ORDER BY u.full_name, j.created_at DESC
    ");
} else {
    $stmt = $pdo->prepare("
        SELECT u.id AS person_id, u.full_name, j.id AS job_id, j.title
        FROM job_matches jm
        JOIN job_requests j ON j.id = jm.job_id
        JOIN users u ON u.id = j.client_id
        WHERE jm.worker_id = ?
        ORDER BY u.full_name, j.created_at DESC
    ");
}
$stmt->execute([$uid]);
$pairs = [];   // "personId:jobId" => row
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $pairs[$row['person_id'] . ':' . $row['job_id']] = $row;
}
$other_label = $role === 'client' ? 'worker' : 'client';

// =============================================
// SUBMIT REPORT
// =============================================
$error = null;
$form = ['target' => '', 'reason' => '', 'description' => ''];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['target']      = (string)($_POST['target'] ?? '');
    $form['reason']      = (string)($_POST['reason'] ?? '');
    $form['description'] = trim((string)($_POST['description'] ?? ''));
    $target = $pairs[$form['target']] ?? null;

    if (!$target) {
        $error = "Please choose who you are reporting.";
    } elseif (!isset(REPORT_REASONS[$form['reason']])) {
        $error = "Please choose a reason.";
    } elseif (mb_strlen($form['description']) > 2000) {
        $error = "The description can be at most 2000 characters.";
    } else {
        // Don't allow piling up duplicate open reports for the same person and job
        $dup = $pdo->prepare("SELECT 1 FROM complaints WHERE complainant_id = ? AND respondent_id = ? AND status = 'open' AND description LIKE ? LIMIT 1");
        $dup->execute([$uid, $target['person_id'], '%[Job #' . (int)$target['job_id'] . ':%']);
        if ($dup->fetchColumn()) {
            $error = "You already have an open report about this person for this job. The admin will review it soon.";
        }
    }

    if (!$error) {
        // Link the booking if one exists for this client/worker pair on the job
        [$client_id, $worker_id] = $role === 'client' ? [$uid, $target['person_id']] : [$target['person_id'], $uid];
        $b = $pdo->prepare("SELECT id FROM bookings WHERE job_id = ? AND client_id = ? AND worker_id = ? LIMIT 1");
        $b->execute([$target['job_id'], $client_id, $worker_id]);
        $booking_id = $b->fetchColumn() ?: null;

        $subject = mb_substr(REPORT_REASONS[$form['reason']] . ' – ' . $target['title'], 0, 100);
        // The description is optional; the job tag is always kept so the admin knows which job it was
        $description = ($form['description'] !== '' ? $form['description'] . "\n\n" : '') . "[Job #" . (int)$target['job_id'] . ': ' . $target['title'] . '] [Reported by the ' . $role . ']';

        $pdo->prepare("INSERT INTO complaints (complainant_id, respondent_id, booking_id, subject, description, status) VALUES (?, ?, ?, ?, ?, 'open')")
            ->execute([$uid, $target['person_id'], $booking_id, $subject, $description]);

        // Let every admin know
        $admins = $pdo->query("SELECT id FROM users WHERE role = 'admin'")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($admins as $admin_id) {
            notifyUser($pdo, $admin_id, 'system', 'New report: ' . REPORT_REASONS[$form['reason']],
                ucfirst($role) . ' ' . getUser($pdo, $uid)['full_name'] . ' reported ' . $target['full_name'] . ' about "' . $target['title'] . '".',
                'modules/admin/complaints.php?status=open');
        }

        $_SESSION['success'] = "Your report was sent to the admin. You'll get a notification when it is reviewed.";
        header("Location: report.php");
        exit;
    }
}

// Opened from a job card: report.php?job=ID shows only the people on that job
$job_filter = (int)($_GET['job'] ?? 0);
$shown_pairs = $pairs;
$job_title = null;
if ($job_filter) {
    $shown_pairs = array_filter($pairs, fn($p) => (int)$p['job_id'] === $job_filter);
    if ($shown_pairs) {
        $job_title = reset($shown_pairs)['title'];
    } else {
        $shown_pairs = $pairs;   // not this user's job: fall back to the full list
        $job_filter = 0;
    }
}
if ($form['target'] === '' && count($shown_pairs) === 1) {
    $form['target'] = array_key_first($shown_pairs);
}
// Where "Back" goes: the list of job cards the report was opened from
$back_url = $role === 'client' ? '../client/my_jobs.php' : '../worker/job_requests.php';

// =============================================
// MY REPORTS
// =============================================
$stmt = $pdo->prepare("
    SELECT c.*, u.full_name AS respondent_name
    FROM complaints c JOIN users u ON u.id = c.respondent_id
    WHERE c.complainant_id = ?
    ORDER BY c.created_at DESC
");
$stmt->execute([$uid]);
$my_reports = $stmt->fetchAll(PDO::FETCH_ASSOC);

/** Remove the internal "[Job #…]" tag line before showing a description back to the user. */
function cleanReportText($text) {
    return trim(preg_replace('/\n*\[Job #\d+:.*$/s', '', (string)$text));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Report a Problem – TrabaHanap</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: var(--th-bg); }
        .page { width: min(860px, calc(100% - 32px)); margin: 18px auto 40px; }

        .rp-hero {
            position: relative; overflow: hidden; color: #fff;
            padding: 26px 28px; border-radius: 6px 6px 0 0;
            background: linear-gradient(120deg, #115e59, #0f766e 60%, #2dd4bf);
        }
        .rp-hero::after {
            content: "\f024"; font-family: "Font Awesome 6 Free"; font-weight: 900;
            position: absolute; right: 30px; top: -16px; font-size: 130px;
            color: rgba(255,255,255,0.1); transform: rotate(-12deg); pointer-events: none;
        }
        .rp-hero h2 { margin: 0; font-size: 1.5rem; position: relative; }
        .rp-hero p { margin: 6px 0 0; opacity: 0.92; position: relative; max-width: 560px; }

        .panel { background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 6px; box-shadow: 0 8px 24px rgba(0,0,0,0.06); }
        .panel .body { padding: 24px 28px; }
        .panel.form-panel { border-top: 0; border-radius: 0 0 6px 6px; }
        @media (max-width: 576px) { .rp-hero, .panel .body { padding: 18px 16px; } }

        .form-label { font-weight: 700; font-size: 0.8rem; text-transform: uppercase; letter-spacing: 0.4px; color: var(--th-text-2); }
        .req { color: #e74a3b; }
        .hint { font-size: 0.8rem; color: var(--th-muted); }

        /* Reason chips */
        .reasons { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 8px; }
        .reason input { position: absolute; opacity: 0; pointer-events: none; }
        .reason label {
            display: flex; align-items: center; gap: 8px; height: 100%;
            padding: 10px 12px; border: 1.5px solid var(--th-border); border-radius: 4px;
            background: var(--th-surface); cursor: pointer; font-size: 0.88rem; color: var(--th-text-2);
            transition: border-color 0.15s, background 0.15s;
        }
        .reason label i { color: var(--th-muted); width: 18px; text-align: center; }
        .reason label:hover { border-color: rgba(231,74,59,0.5); }
        .reason input:checked + label { border-color: #e74a3b; background: rgba(231,74,59,0.08); color: var(--th-text); font-weight: 600; }
        .reason input:checked + label i { color: #e74a3b; }
        .reason input:focus-visible + label { outline: 2px solid #e74a3b; outline-offset: 2px; }

        .counter { font-size: 0.75rem; color: var(--th-muted); text-align: right; margin-top: 4px; }
        .btn-report { background: #e74a3b; border-color: #e74a3b; color: #fff; }
        .btn-report:hover { background: #c0392b; border-color: #c0392b; color: #fff; }

        /* My reports */
        .sec-head { display: flex; align-items: center; gap: 10px; margin: 30px 0 12px; }
        .sec-head h5 { margin: 0; font-size: 1rem; text-transform: uppercase; font-weight: 800; letter-spacing: 0.5px; }
        .sec-head::after { content: ""; flex: 1; height: 1px; background: var(--th-border); }
        .report { padding: 16px 18px; border-left: 4px solid #e74a3b; }
        .report + .report { border-top: 1px solid var(--th-border); }
        .report.resolved { border-left-color: var(--brand); }
        .report.dismissed { border-left-color: #858796; }
        .report .subject { font-weight: 700; color: var(--th-text); }
        .report .meta { font-size: 0.8rem; color: var(--th-muted); }
        .report .desc { font-size: 0.9rem; color: var(--th-text-2); margin-top: 6px; white-space: pre-line; }
        .status { font-family: var(--font-head); font-size: 0.68rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; padding: 3px 9px; border-radius: 3px; }
        .status.open { background: rgba(246,194,62,0.2); color: #9a7300; }
        .status.resolved { background: var(--th-brand-soft); color: var(--brand-dark); }
        .status.dismissed { background: var(--th-surface-3); color: var(--th-muted); }
        html[data-bs-theme="dark"] .status.open { color: #f6c23e; }
        html[data-bs-theme="dark"] .status.resolved { color: var(--brand-light); }
        .remarks { margin-top: 10px; padding: 10px 12px; background: var(--th-surface-2); border-radius: 4px; font-size: 0.88rem; }
        .remarks strong { color: var(--brand-dark); }
        html[data-bs-theme="dark"] .remarks strong { color: var(--brand-light); }
        .empty { text-align: center; padding: 30px 16px; color: var(--th-muted); }
        .flow { display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px; margin-bottom: 12px; }
        @media (max-width: 640px) { .flow { grid-template-columns: 1fr; } }
        .flow .step { display: flex; gap: 10px; align-items: flex-start; padding: 10px 12px; background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 6px; font-size: 0.8rem; color: var(--th-muted); }
        .flow .step strong { display: block; color: var(--th-text); font-size: 0.85rem; }
        .flow .n { width: 22px; height: 22px; border-radius: 50%; background: var(--brand); color: #fff; font-weight: 700; font-size: 0.72rem; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    </style>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=5"></script>
</head>
<body>
<div class="page">
    <a href="javascript:history.length > 1 ? history.back() : location.assign('<?= $back_url ?>')" class="btn btn-outline-secondary btn-sm mb-3"><i class="fas fa-arrow-left me-1"></i> Back</a>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
    <?php endif; ?>
    <?php if ($error): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="rp-hero">
        <h2><i class="fas fa-flag me-2"></i>Report a Problem</h2>
        <?php if ($job_title): ?>
            <p><i class="fas fa-briefcase me-1"></i> Job: <strong><?= htmlspecialchars($job_title) ?></strong><br>
            Tell us what went wrong. Your report goes straight to the TrabaHanap admin team.</p>
        <?php else: ?>
            <p>Something went wrong with a <?= $other_label ?>? Tell us what happened. Your report goes straight to the TrabaHanap admin team.</p>
        <?php endif; ?>
    </div>

    <div class="panel form-panel">
        <div class="body">
            <?php if (!$pairs): ?>
                <div class="empty">
                    <i class="fas fa-user-slash fa-2x mb-2"></i>
                    <div>You can report a <?= $other_label ?> once you have worked on a job together.</div>
                </div>
            <?php else: ?>
                <form method="POST" action="report.php<?= $job_filter ? '?job=' . $job_filter : '' ?>" id="reportForm" novalidate>
                    <div class="mb-3">
                        <label class="form-label" for="target">Who are you reporting? <span class="req">*</span></label>
                        <select name="target" id="target" class="form-select" required>
                            <option value="">Choose a <?= $other_label ?><?= $job_filter ? '' : ' and job' ?>…</option>
                            <?php foreach ($shown_pairs as $key => $p): ?>
                                <option value="<?= htmlspecialchars($key) ?>" <?= $form['target'] === $key ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($p['full_name']) ?><?= $job_filter ? '' : ' — ' . htmlspecialchars($p['title']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="hint mt-1">Only people you have dealt with on a job are listed.</div>
                    </div>

                    <div class="mb-3">
                        <span class="form-label d-block mb-2">Reason <span class="req">*</span></span>
                        <div class="reasons" role="radiogroup" aria-label="Reason">
                            <?php
                            $icons = ['no_show' => 'fa-user-clock', 'payment' => 'fa-money-bill-wave', 'behavior' => 'fa-face-angry',
                                      'quality' => 'fa-thumbs-down', 'fraud' => 'fa-mask', 'harassment' => 'fa-triangle-exclamation', 'other' => 'fa-ellipsis'];
                            foreach (REPORT_REASONS as $key => $label): ?>
                                <div class="reason">
                                    <input type="radio" name="reason" id="r_<?= $key ?>" value="<?= $key ?>" <?= $form['reason'] === $key ? 'checked' : '' ?> required>
                                    <label for="r_<?= $key ?>"><i class="fas <?= $icons[$key] ?>"></i><?= $label ?></label>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="mb-2">
                        <label class="form-label" for="description">What happened? <span class="hint text-lowercase fw-normal">(optional)</span></label>
                        <textarea name="description" id="description" class="form-control" rows="5" maxlength="2000"
                                  placeholder="Add details if you'd like: what happened, when, and anything the admin should know."><?= htmlspecialchars($form['description']) ?></textarea>
                        <div class="counter" id="descCounter">0 / 2000</div>
                    </div>

                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-3">
                        <span class="hint"><i class="fas fa-lock me-1"></i> The person you report is not told who sent it.</span>
                        <button type="submit" class="btn btn-report"><i class="fas fa-paper-plane me-1"></i> Send Report</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <!-- My reports -->
    <div class="sec-head"><h5><i class="fas fa-list-check me-2"></i>My Reports</h5></div>
    <div class="flow">
        <div class="step"><span class="n">1</span><div><strong>Sent</strong>Your report goes to the admin team.</div></div>
        <div class="step"><span class="n">2</span><div><strong>Under review</strong>An admin checks what happened.</div></div>
        <div class="step"><span class="n">3</span><div><strong>Decision</strong>A warning, suspension or no violation. You get a notification either way.</div></div>
    </div>
    <div class="panel">
        <?php if (!$my_reports): ?>
            <div class="empty">You haven't sent any reports.</div>
        <?php else: ?>
            <?php foreach ($my_reports as $r): ?>
                <div class="report <?= htmlspecialchars($r['status']) ?>">
                    <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
                        <div>
                            <div class="subject"><?= htmlspecialchars($r['subject']) ?></div>
                            <div class="meta">About <?= htmlspecialchars($r['respondent_name']) ?> · <?= date('M d, Y g:i A', strtotime($r['created_at'])) ?></div>
                        </div>
                        <span class="status <?= htmlspecialchars($r['status']) ?>"><?= ['open' => 'Under review', 'resolved' => 'Action taken', 'dismissed' => 'No violation found'][$r['status']] ?? ucfirst(htmlspecialchars($r['status'])) ?></span>
                    </div>
                    <?php $desc_text = cleanReportText($r['description']); ?>
                    <?php if ($desc_text !== ''): ?>
                        <div class="desc"><?= htmlspecialchars($desc_text) ?></div>
                    <?php endif; ?>
                    <?php if (!empty($r['admin_remarks'])): ?>
                        <div class="remarks"><strong><i class="fas fa-user-shield me-1"></i> Admin:</strong> <?= nl2br(htmlspecialchars($r['admin_remarks'])) ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<script>
    const desc = document.getElementById('description');
    if (desc) {
        const counter = document.getElementById('descCounter');
        const update = () => { counter.textContent = desc.value.length + ' / 2000'; };
        desc.addEventListener('input', update); update();
        document.getElementById('reportForm').addEventListener('submit', e => {
            if (!e.target.checkValidity()) { e.preventDefault(); e.target.reportValidity(); return; }
            if (!confirm('Send this report to the admin?')) e.preventDefault();
        });
    }
</script>
</body>
</html>
