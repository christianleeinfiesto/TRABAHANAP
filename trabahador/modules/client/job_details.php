<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('client');

$uid    = $_SESSION['user_id'];
$user   = getUser($pdo, $uid);
$job_id = (int)($_GET['id'] ?? 0);

$loadJob = function () use ($pdo, $job_id, $uid) {
    $s = $pdo->prepare("
        SELECT j.*, c.name AS category_name
        FROM job_requests j
        JOIN service_categories c ON j.category_id = c.id
        WHERE j.id = ? AND j.client_id = ?
    ");
    $s->execute([$job_id, $uid]);
    return $s->fetch(PDO::FETCH_ASSOC);
};
$job = $loadJob();
if (!$job) {
    $_SESSION['error'] = "Job not found.";
    header("Location: my_jobs.php");
    exit;
}

// =============================================
// FINALIZE BOOKING: accepted workers -> booked, job -> in progress
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['finalize'])) {
    $ids = array_values(array_unique(array_map('intval', $_POST['match_ids'] ?? [])));

    if ($job['status'] !== 'open') {
        $_SESSION['error'] = "Only open jobs can be finalized.";
    } elseif (empty($ids)) {
        $_SESSION['error'] = "Select at least one accepted worker to book.";
    } else {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $s = $pdo->prepare("SELECT id, worker_id FROM job_matches WHERE job_id = ? AND status = 'accepted' AND id IN ($placeholders)");
        $s->execute(array_merge([$job_id], $ids));
        $selected = $s->fetchAll(PDO::FETCH_ASSOC);

        $s = $pdo->prepare("SELECT COUNT(*) FROM job_matches WHERE job_id = ? AND status = 'booked'");
        $s->execute([$job_id]);
        $already_booked = (int)$s->fetchColumn();

        if (empty($selected)) {
            $_SESSION['error'] = "The selected workers are no longer available to book.";
        } elseif ($already_booked + count($selected) > (int)$job['required_workers']) {
            $_SESSION['error'] = "This job needs only {$job['required_workers']} worker(s). Please select fewer.";
        } else {
            $pdo->beginTransaction();
            try {
                $upd   = $pdo->prepare("UPDATE job_matches SET status = 'booked' WHERE id = ?");
                $has   = $pdo->prepare("SELECT id FROM bookings WHERE job_id = ? AND worker_id = ? LIMIT 1");
                $book  = $pdo->prepare("INSERT INTO bookings (job_id, worker_id, client_id, status, scheduled_date, scheduled_time) VALUES (?, ?, ?, 'confirmed', ?, ?)");
                foreach ($selected as $m) {
                    $upd->execute([$m['id']]);
                    $has->execute([$job_id, $m['worker_id']]);
                    if (!$has->fetchColumn()) {
                        $book->execute([$job_id, $m['worker_id'], $uid, $job['preferred_date'], $job['preferred_time']]);
                    }
                }
                $pdo->prepare("UPDATE job_requests SET status = 'in_progress' WHERE id = ? AND client_id = ?")->execute([$job_id, $uid]);
                $pdo->commit();

                foreach ($selected as $m) {
                    notifyUser($pdo, $m['worker_id'], 'booking_update', 'You are booked!', "You have been booked for the job \"{$job['title']}\".",
                        'modules/worker/view_job.php?id=' . (int)$job_id);
                }
                $_SESSION['success'] = count($selected) . " worker(s) booked. The job is now in progress.";
            } catch (Exception $e) {
                $pdo->rollBack();
                $_SESSION['error'] = "Could not finalize the booking. Please try again.";
            }
        }
    }
    header("Location: job_details.php?id=$job_id");
    exit;
}

// =============================================
// MARK AS COMPLETED (link from this page and the dashboard)
// =============================================
if (isset($_GET['complete'])) {
    if ($job['status'] === 'in_progress') {
        $pdo->prepare("UPDATE job_requests SET status = 'completed' WHERE id = ? AND client_id = ?")->execute([$job_id, $uid]);
        $pdo->prepare("UPDATE bookings SET status = 'completed' WHERE job_id = ? AND client_id = ?")->execute([$job_id, $uid]);

        $s = $pdo->prepare("SELECT worker_id FROM job_matches WHERE job_id = ? AND status = 'booked'");
        $s->execute([$job_id]);
        foreach ($s->fetchAll(PDO::FETCH_COLUMN) as $wid) {
            notifyUser($pdo, $wid, 'booking_update', 'Job Completed', "The job \"{$job['title']}\" was marked as completed. Thank you!",
                'modules/worker/job_requests.php?status=done');
        }
        $_SESSION['success'] = "Job marked as completed. Don't forget to rate your workers!";
    } else {
        $_SESSION['error'] = "Only jobs in progress can be marked as completed.";
    }
    header("Location: job_details.php?id=$job_id");
    exit;
}

// Fetch matches with worker details & documents
$matches = $pdo->prepare("
    SELECT jm.*, u.full_name, u.phone, u.trust_score, u.verification_docs, u.profile_picture,
           wp.skills
    FROM job_matches jm
    JOIN users u ON jm.worker_id = u.id
    LEFT JOIN worker_profiles wp ON wp.user_id = u.id
    WHERE jm.job_id = ?
    ORDER BY FIELD(jm.status, 'booked', 'accepted', 'pending', 'declined'), jm.matched_at DESC
");
$matches->execute([$job_id]);
$matches = $matches->fetchAll();

// Workers hired on a completed job can be rated here; worker_id => stars already given
$hired_workers = [];
$my_ratings = [];
if ($job['status'] === 'completed') {
    foreach ($matches as $m) {
        if (in_array($m['status'], ['accepted', 'booked'], true)) $hired_workers[] = $m;
    }
    $s = $pdo->prepare("
        SELECT r.reviewee_id, r.rating FROM ratings r JOIN bookings b ON b.id = r.booking_id
        WHERE r.reviewer_id = ? AND b.job_id = ?
    ");
    $s->execute([$uid, $job_id]);
    $my_ratings = $s->fetchAll(PDO::FETCH_KEY_PAIR);
}
$unrated_count = count(array_filter($hired_workers, fn($w) => !isset($my_ratings[$w['worker_id']])));

$counts = ['pending' => 0, 'accepted' => 0, 'booked' => 0, 'declined' => 0];
foreach ($matches as $m) {
    if (isset($counts[$m['status']])) $counts[$m['status']]++;
}
$needed     = max(1, (int)$job['required_workers']);
$fill_pct   = min(100, round($counts['booked'] / $needed * 100));
$can_select = $job['status'] === 'open' && $counts['accepted'] > 0;

$status_label = ucwords(str_replace('_', ' ', $job['status']));
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Job Details – TrabaHanap</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/mammoth/1.6.0/mammoth.browser.min.js"></script>
    <style>
        :root { --brand: #0f766e; --brand-dark: #115e59; }
        body { background: var(--th-bg); }
        .page { max-width: 1000px; }

        /* ---------- Hero ---------- */
        .jd-hero {
            position: relative;
            overflow: hidden;
            border-radius: 6px;
            padding: 26px 28px;
            color: #fff;
            background: linear-gradient(135deg, #115e59 0%, #0f766e 60%, #2dd4bf 100%);
            box-shadow: 0 10px 28px rgba(15, 118, 110, 0.22);
        }
        .jd-hero::after {
            content: "\f0b1";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            position: absolute;
            right: -10px; bottom: -40px;
            font-size: 180px;
            color: rgba(255, 255, 255, 0.07);
            transform: rotate(-10deg);
            pointer-events: none;
        }
        .jd-hero > * { position: relative; z-index: 1; }
        .jd-cat {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 4px 12px; border-radius: 6px;
            background: rgba(255,255,255,0.18);
            font-size: 12px; font-weight: 700; letter-spacing: 0.4px; text-transform: uppercase;
        }
        .jd-hero h2 { font-weight: 800; font-size: 1.75rem; margin: 10px 0 4px; word-break: break-word; }
        .jd-hero .sub { opacity: 0.9; font-size: 0.9rem; }
        .jd-status {
            display: inline-flex; align-items: center; gap: 6px;
            padding: 5px 14px; border-radius: 6px;
            font-size: 12px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px;
            background: #fff;
        }
        .jd-status::before { content: ""; width: 8px; height: 8px; border-radius: 50%; background: currentColor; }
        .jd-status.open        { color: #115e59; }
        .jd-status.in_progress { color: #b38600; }
        .jd-status.completed   { color: #4e73df; }
        .jd-status.cancelled   { color: #e74a3b; }
        .jd-actions { display: flex; gap: 8px; flex-wrap: wrap; margin-top: 18px; }
        .jd-actions .btn { border-radius: 6px; font-weight: 700; padding: 8px 18px; }
        .btn-hero-light { background: #fff; color: var(--brand-dark); border: 0; }
        .btn-hero-light:hover { background: #ecfdf7; color: var(--brand-dark); transform: translateY(-1px); }
        .btn-hero-ghost { background: rgba(255,255,255,0.14); color: #fff; border: 1px solid rgba(255,255,255,0.35); }
        .btn-hero-ghost:hover { background: rgba(255,255,255,0.25); color: #fff; }

        /* ---------- Facts ---------- */
        .facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 12px; margin-top: 16px; }
        .fact {
            display: flex; align-items: center; gap: 12px;
            background: var(--th-surface);
            border: 1px solid var(--th-border);
            border-radius: 6px;
            padding: 14px;
        }
        .fact-icon {
            width: 40px; height: 40px; border-radius: 6px; flex-shrink: 0;
            display: flex; align-items: center; justify-content: center; font-size: 16px;
        }
        .fi-green { background: rgba(15, 118, 110,0.14); color: var(--brand); }
        .fi-blue  { background: rgba(78,115,223,0.14); color: #4e73df; }
        .fi-gold  { background: rgba(246,194,62,0.18); color: #d69e00; }
        .fi-teal  { background: rgba(54,185,204,0.15); color: #2a9fb0; }
        .fact .lbl { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; color: var(--th-muted); }
        .fact .val { font-size: 15px; font-weight: 700; color: var(--th-text); line-height: 1.25; }

        /* ---------- Panels ---------- */
        .panel {
            background: var(--th-surface);
            border: 1px solid var(--th-border);
            border-radius: 6px;
            padding: 20px;
            margin-top: 16px;
        }
        .panel-title { font-weight: 700; font-size: 15px; margin-bottom: 12px; color: var(--th-text); }
        .panel-title i { color: var(--brand); margin-right: 8px; }
        .desc { color: var(--th-text-2); line-height: 1.65; white-space: normal; }
        .addr-row { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 14px; padding-top: 14px; border-top: 1px dashed var(--th-border); color: var(--th-text-2); }
        .addr-row i { color: #e74a3b; }

        .fill-bar { height: 8px; border-radius: 8px; background: var(--th-surface-3); overflow: hidden; margin-top: 6px; }
        .fill-bar > span { display: block; height: 100%; border-radius: 8px; background: linear-gradient(90deg, #0f766e, #2dd4bf); transition: width 0.4s ease; }

        /* ---------- Applicants ---------- */
        .app-head { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; }
        .app-filters { display: flex; gap: 6px; flex-wrap: wrap; }
        .app-filters button {
            border: 1px solid var(--th-border);
            background: var(--th-surface-2);
            color: var(--th-text-2);
            border-radius: 6px;
            padding: 4px 12px;
            font-size: 12.5px;
            font-weight: 600;
        }
        .app-filters button.active { background: var(--brand); border-color: var(--brand); color: #fff; }
        .app-filters .n { opacity: 0.75; margin-left: 4px; }

        .applicant {
            display: flex; align-items: center; gap: 14px; flex-wrap: wrap;
            padding: 14px;
            border: 1px solid var(--th-border);
            border-radius: 6px;
            margin-bottom: 10px;
            background: var(--th-surface);
            transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease;
            animation: jdIn 0.3s ease both;
        }
        .applicant:hover { box-shadow: 0 6px 18px rgba(0,0,0,0.06); transform: translateY(-1px); }
        .applicant.s-booked   { border-left: 4px solid #2dd4bf; }
        .applicant.s-accepted { border-left: 4px solid #4e73df; }
        .applicant.s-pending  { border-left: 4px solid #f6c23e; }
        .applicant.s-declined { border-left: 4px solid var(--th-border); opacity: 0.7; }
        .applicant.selected { border-color: var(--brand); box-shadow: 0 0 0 3px rgba(15, 118, 110,0.15); }
        @keyframes jdIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
        @media (prefers-reduced-motion: reduce) { .applicant { animation: none; transition: none; } .applicant:hover { transform: none; } }

        .pick { width: 22px; height: 22px; cursor: pointer; }
        .a-avatar { width: 48px; height: 48px; border-radius: 50%; object-fit: cover; flex-shrink: 0; }
        .a-initial { display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 18px; background: rgba(15, 118, 110,0.14); color: var(--brand); }
        .a-info { flex: 1; min-width: 180px; }
        .a-name { font-weight: 700; color: var(--th-text); }
        .a-meta { display: flex; flex-wrap: wrap; gap: 6px 12px; font-size: 12.5px; color: var(--th-muted); margin-top: 3px; }
        .a-meta .trust { color: #d69e00; font-weight: 700; }
        .a-pill { padding: 3px 11px; border-radius: 6px; font-size: 11px; font-weight: 800; text-transform: uppercase; letter-spacing: 0.3px; }
        .a-pill.pending  { background: rgba(246,194,62,0.18); color: #b38600; }
        .a-pill.accepted { background: rgba(78,115,223,0.14); color: #4e73df; }
        .a-pill.booked   { background: rgba(45, 212, 191,0.16); color: #0d5a54; }
        .a-pill.declined { background: var(--th-surface-3); color: var(--th-muted); }
        html[data-bs-theme="dark"] .a-pill.accepted { color: #8faaf5; }
        html[data-bs-theme="dark"] .a-pill.booked   { color: #5fe0b0; }
        html[data-bs-theme="dark"] .a-pill.pending  { color: #f6c23e; }
        .a-actions { display: flex; align-items: center; gap: 6px; }
        .a-actions .btn { border-radius: 6px; font-weight: 600; }
        .btn-eye { background: rgba(78,115,223,0.1); color: #4e73df; border: 1px solid rgba(78,115,223,0.25); }
        .btn-eye:hover { background: #4e73df; color: #fff; border-color: #4e73df; }

        /* ---------- Rate your workers (completed jobs) ---------- */
        .rate-panel { border-top: 4px solid #f5b301; scroll-margin-top: 16px; }
        .rate-panel .panel-title i { color: #f5b301; }
        .rw { display: flex; gap: 14px; align-items: flex-start; padding: 14px; border: 1px solid var(--th-border); border-radius: 6px; background: var(--th-surface-2); }
        .rw + .rw { margin-top: 10px; }
        .rw-body { flex: 1; min-width: 0; }
        .rw-name { font-weight: 700; color: var(--th-text); }
        .rated-chip { display: inline-flex; align-items: center; gap: 4px; font-size: 13px; font-weight: 700; padding: 4px 12px; border-radius: 6px; background: rgba(245,179,1,0.15); color: #a37800; }
        html[data-bs-theme="dark"] .rated-chip { color: #f5c542; }
        .rated-chip .fa-star { color: #f5b301; }
        .star-input { display: inline-flex; flex-direction: row-reverse; gap: 4px; }
        .star-input input { position: absolute; opacity: 0; pointer-events: none; }
        .star-input label { font-size: 26px; line-height: 1; color: var(--th-border); cursor: pointer; transition: color 0.12s, transform 0.12s; }
        .star-input label:hover { transform: scale(1.15); }
        .star-input input:checked ~ label, .star-input label:hover, .star-input label:hover ~ label { color: #f5b301; }
        .star-input input:focus-visible + label { outline: 2px solid #f5b301; outline-offset: 2px; border-radius: 4px; }
        .rate-hint { font-size: 13px; font-weight: 600; color: var(--th-muted); }
        .rate-hint.set { color: #d69e00; }

        .empty-app { text-align: center; padding: 34px 16px; color: var(--th-muted); }
        .empty-app .icon { width: 70px; height: 70px; margin: 0 auto 12px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 28px; background: rgba(15, 118, 110,0.12); color: var(--brand); }

        /* Finalize bar */
        .finalize-bar {
            position: sticky; bottom: 16px; z-index: 20;
            display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;
            margin-top: 14px; padding: 12px 16px;
            border-radius: 6px;
            background: var(--th-surface);
            border: 1px solid var(--brand);
            box-shadow: 0 8px 24px rgba(0,0,0,0.12);
        }
        .finalize-bar .btn { border-radius: 6px; font-weight: 700; }

        /* Document modal */
        .doc-preview-container {
            background: #525659; min-height: 500px; max-height: 70vh; overflow-y: auto;
            display: flex; justify-content: center; align-items: flex-start; padding: 20px;
        }
        .doc-preview-container img { max-width: 100%; box-shadow: 0 4px 10px rgba(0,0,0,0.3); border-radius: 4px; }
        .doc-preview-container iframe { width: 100%; height: 65vh; border: none; background: #fff; border-radius: 4px; }
        .docx-content { background: #fff; color: #222; width: 100%; padding: 40px; border-radius: 4px; box-shadow: 0 4px 10px rgba(0,0,0,0.3); }
    </style>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=3"></script>
</head>
<body>
    <div class="container page mt-3 mb-5">
        <a href="my_jobs.php" class="btn btn-outline-secondary btn-sm mb-3">
            <i class="fas fa-arrow-left me-1"></i> Back to Jobs
        </a>

        <!-- Alerts -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Hero -->
        <div class="jd-hero">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                <span class="jd-cat"><i class="fas fa-tag"></i> <?= htmlspecialchars($job['category_name']) ?></span>
                <span class="jd-status <?= htmlspecialchars($job['status']) ?>"><?= $status_label ?></span>
            </div>
            <h2><?= htmlspecialchars($job['title'] ?: 'Untitled Job') ?></h2>
            <div class="sub"><i class="far fa-clock me-1"></i> Posted <?= date('M d, Y · g:i A', strtotime($job['created_at'])) ?></div>

            <div class="jd-actions">
                <?php if ($job['status'] === 'open'): ?>
                    <a href="edit_job.php?id=<?= $job_id ?>" class="btn btn-hero-light"><i class="fas fa-pen me-1"></i> Edit Job</a>
                <?php elseif ($job['status'] === 'in_progress'): ?>
                    <a href="?id=<?= $job_id ?>&complete=1" class="btn btn-hero-light" onclick="return confirm('Mark this job as completed?')"><i class="fas fa-check me-1"></i> Mark as Completed</a>
                <?php elseif ($job['status'] === 'completed'): ?>
                    <a href="#rate-workers" class="btn btn-hero-light"><i class="fas fa-star me-1"></i> <?= $unrated_count ? 'Rate Workers' : 'Your Ratings' ?></a>
                <?php endif; ?>
                <a href="#applicants" class="btn btn-hero-ghost"><i class="fas fa-users me-1"></i> <?= count($matches) ?> Applicant<?= count($matches) != 1 ? 's' : '' ?></a>
            </div>
        </div>

        <!-- Key facts -->
        <div class="facts">
            <div class="fact">
                <div class="fact-icon fi-green"><i class="fas fa-coins"></i></div>
                <div><div class="lbl">Budget</div><div class="val">₱<?= number_format((float)$job['budget'], 2) ?></div></div>
            </div>
            <div class="fact">
                <div class="fact-icon fi-blue"><i class="fas fa-users"></i></div>
                <div class="flex-grow-1">
                    <div class="lbl">Workers booked</div>
                    <div class="val"><?= $counts['booked'] ?> / <?= (int)$job['required_workers'] ?></div>
                    <div class="fill-bar"><span style="width: <?= $fill_pct ?>%"></span></div>
                </div>
            </div>
            <div class="fact">
                <div class="fact-icon fi-gold"><i class="far fa-calendar-alt"></i></div>
                <div>
                    <div class="lbl">Schedule</div>
                    <div class="val">
                        <?= $job['preferred_date'] ? date('M d, Y', strtotime($job['preferred_date'])) : 'Flexible' ?>
                        <?php if ($job['preferred_time']): ?><br><small class="text-muted fw-semibold"><?= date('g:i A', strtotime($job['preferred_time'])) ?></small><?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="fact">
                <div class="fact-icon fi-teal"><i class="fas fa-calendar-day"></i></div>
                <?php $days = (float)$job['estimated_days']; $days_txt = rtrim(rtrim(number_format($days, 2), '0'), '.'); ?>
                <div><div class="lbl">Est. days</div><div class="val"><?= $days ? $days_txt . ($days == 1 ? ' day' : ' days') : '—' ?></div></div>
            </div>
        </div>

        <!-- Description -->
        <div class="panel">
            <div class="panel-title"><i class="fas fa-align-left"></i>Job Description</div>
            <div class="desc"><?= nl2br(htmlspecialchars($job['description'])) ?></div>
            <div class="addr-row">
                <i class="fas fa-map-marker-alt"></i>
                <span><?= htmlspecialchars($job['address']) ?></span>
            </div>
        </div>

        <?php if ($hired_workers): ?>
            <!-- Rate your workers (completed jobs only) -->
            <div class="panel rate-panel" id="rate-workers">
                <div class="panel-title"><i class="fas fa-star"></i>Rate Your Workers</div>
                <p class="small text-muted mb-3">The job is done. Let others know how each worker did; it updates their trust score.</p>

                <?php foreach ($hired_workers as $w): ?>
                    <?php $given = $my_ratings[$w['worker_id']] ?? null; ?>
                    <div class="rw">
                        <?php if (!empty($w['profile_picture']) && file_exists('../../' . $w['profile_picture'])): ?>
                            <img src="../../<?= htmlspecialchars($w['profile_picture']) ?>" class="a-avatar" alt="">
                        <?php else: ?>
                            <div class="a-avatar a-initial"><?= htmlspecialchars(strtoupper(mb_substr(trim($w['full_name']) ?: '?', 0, 1))) ?></div>
                        <?php endif; ?>
                        <div class="rw-body">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <span class="rw-name"><?= htmlspecialchars($w['full_name']) ?></span>
                                <?php if ($given): ?>
                                    <span class="rated-chip">
                                        <?php for ($i = 1; $i <= 5; $i++): ?><i class="fas fa-star" style="<?= $i > $given ? 'opacity:.25' : '' ?>"></i><?php endfor; ?>
                                        <span class="ms-1">Rated</span>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <?php if (!$given): ?>
                                <form method="POST" action="reviews.php" class="rate-form mt-2">
                                    <input type="hidden" name="submit_rating" value="1">
                                    <input type="hidden" name="return" value="job_details">
                                    <input type="hidden" name="job_id" value="<?= (int)$job_id ?>">
                                    <input type="hidden" name="worker_id" value="<?= (int)$w['worker_id'] ?>">
                                    <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                                        <div class="star-input">
                                            <?php for ($s = 5; $s >= 1; $s--): ?>
                                                <?php $sid = 'jr' . $s . '_' . (int)$w['worker_id']; ?>
                                                <input type="radio" id="<?= $sid ?>" name="rating" value="<?= $s ?>" <?= $s === 5 ? 'required' : '' ?>>
                                                <label for="<?= $sid ?>" title="<?= $s ?> star<?= $s > 1 ? 's' : '' ?>"><i class="fas fa-star"></i></label>
                                            <?php endfor; ?>
                                        </div>
                                        <span class="rate-hint">Tap a star</span>
                                    </div>
                                    <textarea name="review" class="form-control form-control-sm mb-2" rows="2" maxlength="1000" placeholder="How was the work? (optional)"></textarea>
                                    <div class="text-end">
                                        <button type="submit" class="btn btn-success btn-sm rounded-pill px-3"><i class="fas fa-paper-plane me-1"></i> Submit Rating</button>
                                    </div>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <!-- Applicants -->
        <div class="panel" id="applicants">
            <div class="app-head">
                <div class="panel-title mb-0"><i class="fas fa-users"></i>Worker Responses</div>
                <?php if (count($matches) > 0): ?>
                    <div class="app-filters" role="group" aria-label="Filter applicants">
                        <button type="button" class="active" data-filter="all">All<span class="n"><?= count($matches) ?></span></button>
                        <?php foreach (['pending' => 'Pending', 'accepted' => 'Accepted', 'booked' => 'Booked', 'declined' => 'Declined'] as $k => $lbl): ?>
                            <?php if ($counts[$k] > 0): ?>
                                <button type="button" data-filter="<?= $k ?>"><?= $lbl ?><span class="n"><?= $counts[$k] ?></span></button>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ($can_select): ?>
                <p class="small text-muted mb-3"><i class="fas fa-info-circle me-1"></i> Tick the accepted workers you want to hire, then press <strong>Finalize Booking</strong>.</p>
            <?php endif; ?>

            <form method="POST" id="finalizeForm">
                <?php if (count($matches) === 0): ?>
                    <div class="empty-app">
                        <div class="icon"><i class="fas fa-user-clock"></i></div>
                        <h6 class="fw-bold text-body">No workers have applied yet</h6>
                        <div class="small">You'll get a notification as soon as someone applies.</div>
                    </div>
                <?php endif; ?>

                <?php foreach ($matches as $idx => $m): ?>
                    <div class="applicant s-<?= htmlspecialchars($m['status']) ?>" data-status="<?= htmlspecialchars($m['status']) ?>" style="animation-delay: <?= min($idx, 8) * 40 ?>ms">
                        <?php if ($m['status'] === 'accepted' && $job['status'] === 'open'): ?>
                            <input type="checkbox" name="match_ids[]" value="<?= (int)$m['id'] ?>" class="form-check-input pick" aria-label="Select <?= htmlspecialchars($m['full_name']) ?>">
                        <?php endif; ?>

                        <?php if (!empty($m['profile_picture']) && file_exists('../../' . $m['profile_picture'])): ?>
                            <img src="../../<?= htmlspecialchars($m['profile_picture']) ?>" class="a-avatar" alt="">
                        <?php else: ?>
                            <div class="a-avatar a-initial"><?= htmlspecialchars(strtoupper(mb_substr(trim($m['full_name']) ?: '?', 0, 1))) ?></div>
                        <?php endif; ?>

                        <div class="a-info">
                            <div class="a-name"><?= htmlspecialchars($m['full_name']) ?></div>
                            <div class="a-meta">
                                <span class="trust"><i class="fas fa-star me-1"></i><?= number_format((float)$m['trust_score'], 2) ?></span>
                                <?php if (!empty($m['skills'])): ?><span><i class="fas fa-tools me-1"></i><?= htmlspecialchars($m['skills']) ?></span><?php endif; ?>
                                <?php if (in_array($m['status'], ['accepted', 'booked'], true) && !empty($m['phone'])): ?>
                                    <span><i class="fas fa-phone me-1"></i><a href="tel:<?= htmlspecialchars($m['phone']) ?>" class="text-reset"><?= htmlspecialchars($m['phone']) ?></a></span>
                                <?php endif; ?>
                                <span><i class="far fa-clock me-1"></i><?= date('M d', strtotime($m['matched_at'])) ?></span>
                            </div>
                        </div>

                        <span class="a-pill <?= htmlspecialchars($m['status']) ?>"><?= ucfirst(htmlspecialchars($m['status'])) ?></span>

                        <div class="a-actions">
                            <?php if (getVerificationDocs($m['verification_docs'])): ?>
                                <button type="button" class="btn btn-sm btn-eye" data-bs-toggle="modal" data-bs-target="#docModal<?= $m['id'] ?>" title="Preview documents">
                                    <i class="fas fa-id-card"></i>
                                </button>
                            <?php else: ?>
                                <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="No document uploaded">
                                    <i class="fas fa-eye-slash"></i>
                                </button>
                            <?php endif; ?>

                            <?php if ($m['status'] === 'pending'): ?>
                                <a href="respond_match.php?job_id=<?= $job_id ?>&match_id=<?= $m['id'] ?>&action=accept" class="btn btn-sm btn-success"><i class="fas fa-check me-1"></i>Accept</a>
                                <a href="respond_match.php?job_id=<?= $job_id ?>&match_id=<?= $m['id'] ?>&action=decline" class="btn btn-sm btn-outline-danger"><i class="fas fa-times me-1"></i>Decline</a>
                            <?php elseif (in_array($m['status'], ['accepted', 'booked'], true)): ?>
                                <a href="../shared/messaging.php?with=<?= (int)$m['worker_id'] ?>" class="btn btn-sm btn-outline-success"><i class="fas fa-comment me-1"></i>Message</a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php if ($can_select): ?>
                    <div class="finalize-bar">
                        <span class="small"><strong id="pickCount">0</strong> selected · <?= max(0, (int)$job['required_workers'] - $counts['booked']) ?> slot(s) left</span>
                        <button type="submit" name="finalize" id="finalizeBtn" class="btn btn-success px-4" disabled>
                            <i class="fas fa-check-double me-1"></i> Finalize Booking
                        </button>
                    </div>
                <?php endif; ?>
            </form>
        </div>

        <!-- Document modals (outside the form): every document the worker uploaded -->
        <?php foreach ($matches as $m): ?>
            <?php $wdocs = getVerificationDocs($m['verification_docs']); if (!$wdocs) continue; ?>
            <div class="modal fade" id="docModal<?= $m['id'] ?>" tabindex="-1">
                <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-xl">
                    <div class="modal-content">
                        <div class="modal-header bg-dark text-white">
                            <h5 class="modal-title"><i class="fas fa-file-alt me-2"></i> Documents: <?= htmlspecialchars($m['full_name']) ?> <small class="opacity-75">(<?= count($wdocs) ?>)</small></h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body p-0 doc-preview-container" style="flex-direction: column; align-items: center; gap: 18px;">
                            <?php foreach ($wdocs as $di => $d): ?>
                                <?php
                                    $file_ext  = strtolower(pathinfo($d, PATHINFO_EXTENSION));
                                    $file_path = '../../' . implode('/', array_map('rawurlencode', explode('/', $d)));
                                    $doc_key   = $m['id'] . '_' . $di;
                                ?>
                                <div class="w-100 text-center">
                                    <div class="text-white-50 small mb-2">Document <?= $di + 1 ?> of <?= count($wdocs) ?> · <a href="<?= htmlspecialchars($file_path) ?>" target="_blank" rel="noopener" class="text-white">open in new tab</a></div>
                                    <?php if (in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'])): ?>
                                        <img src="<?= htmlspecialchars($file_path) ?>" alt="Verification document <?= $di + 1 ?>">
                                    <?php elseif ($file_ext === 'pdf'): ?>
                                        <iframe src="<?= htmlspecialchars($file_path) ?>"></iframe>
                                    <?php elseif (in_array($file_ext, ['doc', 'docx'])): ?>
                                        <div id="loading_<?= $doc_key ?>" class="text-white text-center w-100 my-4">
                                            <i class="fas fa-spinner fa-spin fa-2x mb-2"></i>
                                            <div>Loading document…</div>
                                        </div>
                                        <div id="docx_container_<?= $doc_key ?>" class="docx-content" style="display: none;" data-docx="<?= htmlspecialchars($file_path) ?>" data-id="<?= $doc_key ?>"></div>
                                    <?php else: ?>
                                        <div class="text-white my-4">
                                            <i class="fas fa-file-archive fa-3x mb-2"></i>
                                            <p class="mb-2">This file type (<?= strtoupper(htmlspecialchars($file_ext)) ?>) can't be previewed.</p>
                                            <a href="<?= htmlspecialchars($file_path) ?>" target="_blank" class="btn btn-light btn-sm"><i class="fas fa-download me-1"></i> Download</a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Filter chips
        document.querySelectorAll('.app-filters button').forEach(btn => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('.app-filters button').forEach(b => b.classList.toggle('active', b === btn));
                const f = btn.dataset.filter;
                document.querySelectorAll('.applicant').forEach(card => {
                    card.style.display = (f === 'all' || card.dataset.status === f) ? '' : 'none';
                });
            });
        });

        // Selection highlight + finalize counter
        // Rating word next to the stars
        const RATING_WORDS = { 1: 'Poor', 2: 'Fair', 3: 'Good', 4: 'Very good', 5: 'Excellent!' };
        document.querySelectorAll('.rate-form').forEach(form => {
            const hint = form.querySelector('.rate-hint');
            form.querySelectorAll('input[name="rating"]').forEach(input => input.addEventListener('change', () => {
                hint.textContent = RATING_WORDS[input.value];
                hint.classList.add('set');
            }));
        });

        const picks = document.querySelectorAll('.pick');
        const pickCount = document.getElementById('pickCount');
        const finalizeBtn = document.getElementById('finalizeBtn');
        picks.forEach(p => p.addEventListener('change', () => {
            p.closest('.applicant').classList.toggle('selected', p.checked);
            const n = document.querySelectorAll('.pick:checked').length;
            if (pickCount) pickCount.textContent = n;
            if (finalizeBtn) finalizeBtn.disabled = n === 0;
        }));

        // Load .doc/.docx previews the first time their modal opens
        document.querySelectorAll('[data-docx]').forEach(box => {
            const modal = box.closest('.modal');
            modal.addEventListener('show.bs.modal', function load() {
                modal.removeEventListener('show.bs.modal', load);
                const loading = document.getElementById('loading_' + box.dataset.id);
                fetch(box.dataset.docx)
                    .then(r => r.arrayBuffer())
                    .then(buf => mammoth.convertToHtml({ arrayBuffer: buf }))
                    .then(result => { loading.style.display = 'none'; box.innerHTML = result.value; box.style.display = 'block'; })
                    .catch(() => { loading.innerHTML = '<p class="text-warning">Could not load the document. Try opening it in a new tab.</p>'; });
            });
        });
    </script>
</body>
</html>
