<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('worker');

$worker_id = $_SESSION['user_id'];
$user = getUser($pdo, $worker_id);

$allowed_filters = ['all', 'pending', 'booked', 'done', 'declined'];
$status_filter = $_GET['status'] ?? 'all';
if (!in_array($status_filter, $allowed_filters, true)) $status_filter = 'all';

// ---------- Counts for the tabs ----------
// "booked" tab = hired on a job that isn't finished yet; "done" = hired on a job the client marked completed
$stmt = $pdo->prepare("
    SELECT COUNT(*) AS `all`,
           COALESCE(SUM(jm.status = 'pending'), 0) AS pending,
           COALESCE(SUM(jm.status IN ('accepted','booked') AND j.status NOT IN ('completed','cancelled')), 0) AS booked,
           COALESCE(SUM(jm.status IN ('accepted','booked') AND j.status = 'completed'), 0) AS done,
           COALESCE(SUM(jm.status = 'declined' OR (jm.status IN ('accepted','booked') AND j.status = 'cancelled')), 0) AS declined
    FROM job_matches jm JOIN job_requests j ON j.id = jm.job_id
    WHERE jm.worker_id = ?
");
$stmt->execute([$worker_id]);
$counts = array_map('intval', $stmt->fetch(PDO::FETCH_ASSOC));

// ---------- Ratings this worker already gave, per job ----------
$stmt = $pdo->prepare("
    SELECT b.job_id, r.rating FROM ratings r JOIN bookings b ON b.id = r.booking_id
    WHERE r.reviewer_id = ?
");
$stmt->execute([$worker_id]);
$my_ratings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// ---------- Applications ----------
$sql = "
    SELECT jm.*, j.id AS job_id, j.title, j.description, j.budget, j.address,
           j.preferred_date, j.preferred_time, j.required_workers, j.status AS job_status,
           c.name AS category,
           u.id AS client_id, u.full_name AS client_name, u.profile_picture AS client_picture
    FROM job_matches jm
    JOIN job_requests j ON jm.job_id = j.id
    JOIN service_categories c ON j.category_id = c.id
    JOIN users u ON j.client_id = u.id
    WHERE jm.worker_id = ?
";
if ($status_filter === 'pending') {
    $sql .= " AND jm.status = 'pending'";
} elseif ($status_filter === 'booked') {
    $sql .= " AND jm.status IN ('accepted', 'booked') AND j.status NOT IN ('completed', 'cancelled')";
} elseif ($status_filter === 'done') {
    $sql .= " AND jm.status IN ('accepted', 'booked') AND j.status = 'completed'";
} elseif ($status_filter === 'declined') {
    $sql .= " AND (jm.status = 'declined' OR (jm.status IN ('accepted', 'booked') AND j.status = 'cancelled'))";   // incl. jobs the client cancelled
}
$sql .= " ORDER BY jm.matched_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute([$worker_id]);
$matches = $stmt->fetchAll(PDO::FETCH_ASSOC);

$titles = [
    'all'      => 'All Applications',
    'pending'  => 'Pending Applications',
    'booked'   => 'Accepted Jobs',
    'done'     => 'Work Done',
    'declined' => 'Declined Applications',
];
$title = $titles[$status_filter];

function timeAgo($datetime) {
    $diff = time() - strtotime($datetime);
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hr ago';
    if ($diff < 604800) return floor($diff / 86400) . ' day' . (floor($diff / 86400) > 1 ? 's' : '') . ' ago';
    return date('M d, Y', strtotime($datetime));
}

$status_meta = [
    'pending'  => ['label' => 'Pending',  'icon' => 'fa-hourglass-half', 'class' => 'pending'],
    'accepted' => ['label' => 'Accepted', 'icon' => 'fa-handshake',      'class' => 'accepted'],
    'booked'   => ['label' => 'In Progress', 'icon' => 'fa-person-digging', 'class' => 'booked'],
    'done'     => ['label' => 'Done',     'icon' => 'fa-check-double',   'class' => 'done'],
    'declined' => ['label' => 'Declined', 'icon' => 'fa-times-circle',   'class' => 'declined'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $title ?> – TrabaHanap</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --brand: #0f766e; --brand-dark: #115e59; --brand-soft: #e6f4f1;
            --pending: #f0ad4e; --pending-soft: #fff6e6;
            --accepted: #0dcaf0; --accepted-soft: #e7f9fd;
            --booked: #0f766e; --booked-soft: #e6f4f1;
            --declined: #dc3545; --declined-soft: #fdecee;
            --ink: #1a1a2e; --muted: #6c757d; --line: #e9ecef;
        }
        body { background: var(--th-bg); font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; color: var(--ink); }
        .page { max-width: 1100px; }

        /* Header */
        .page-header { background: linear-gradient(135deg, #0f766e, #2dd4bf); color: white; border-radius: 6px; padding: 28px 30px; position: relative; overflow: hidden; }
        .page-header::after { content: ''; position: absolute; right: -40px; top: -40px; width: 200px; height: 200px; border-radius: 50%; background: rgba(255,255,255,0.08); }
        .page-header h3 { font-weight: 700; margin: 0; }
        .page-header p { margin: 4px 0 0; opacity: 0.9; }
        .page-header .btn-light { border-radius: 6px; font-weight: 600; color: var(--brand-dark); position: relative; z-index: 1; }

        /* Status tabs */
        .tabs { display: grid; grid-template-columns: repeat(5, 1fr); gap: 14px; margin-top: -26px; padding: 0 20px; position: relative; z-index: 2; }
        .tab { background: var(--th-surface); border-radius: 6px; padding: 14px 16px; text-decoration: none; color: var(--ink); box-shadow: 0 6px 20px rgba(0,0,0,0.06); display: flex; align-items: center; gap: 12px; border: 2px solid transparent; transition: transform 0.15s ease, border-color 0.15s ease; }
        .tab:hover { transform: translateY(-2px); color: var(--ink); }
        .tab.active { border-color: var(--brand); }
        .tab .tab-icon { width: 42px; height: 42px; border-radius: 6px; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; }
        .tab .tab-count { font-size: 22px; font-weight: 700; line-height: 1; }
        .tab .tab-label { font-size: 12px; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
        .tab-all .tab-icon { background: var(--th-surface-3); color: var(--th-text-2); }
        .tab-pending .tab-icon { background: var(--pending-soft); color: var(--pending); }
        .tab-booked .tab-icon { background: var(--booked-soft); color: var(--booked); }
        .tab-declined .tab-icon { background: var(--declined-soft); color: var(--declined); }
        .tab-done .tab-icon { background: rgba(78,115,223,0.14); color: #4e73df; }
        .app-card.done { border-left-color: #4e73df; }
        .status-pill.done { background: rgba(78,115,223,0.14); color: #3b5bdb; }
        html[data-bs-theme="dark"] .status-pill.done { color: #8faaf5; }

        /* Rate client (Done cards) */
        .btn-rate { background: #f5b301; color: #3d2c00; border: none; }
        .btn-rate:hover { background: #e0a400; color: #3d2c00; }
        .rated-chip { display: inline-flex; align-items: center; gap: 4px; font-size: 13px; font-weight: 700; padding: 5px 12px; border-radius: 6px; background: rgba(245,179,1,0.15); color: #a37800; }
        html[data-bs-theme="dark"] .rated-chip { color: #f5c542; }
        .rate-box { border-top: 1px dashed var(--th-border); padding: 14px 22px 16px; background: var(--th-surface-2); border-radius: 0 0 6px 0; }
        .star-input { display: inline-flex; flex-direction: row-reverse; gap: 4px; }
        .star-input input { position: absolute; opacity: 0; pointer-events: none; }
        .star-input label { font-size: 26px; line-height: 1; color: var(--th-border); cursor: pointer; transition: color 0.12s, transform 0.12s; }
        .star-input label:hover { transform: scale(1.15); }
        .star-input input:checked ~ label, .star-input label:hover, .star-input label:hover ~ label { color: #f5b301; }
        .star-input input:focus-visible + label { outline: 2px solid #f5b301; outline-offset: 2px; border-radius: 4px; }
        .rate-hint { font-size: 13px; font-weight: 600; color: var(--muted); }
        .rate-hint.set { color: #d69e00; }

        /* Toolbar */
        .toolbar { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin: 28px 0 16px; }
        .toolbar h5 { margin: 0; font-weight: 700; }
        .search { position: relative; width: 280px; max-width: 100%; }
        .search i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: var(--muted); }
        .search input { border-radius: 6px; border: 2px solid var(--th-border); padding: 8px 15px 8px 38px; font-size: 14px; width: 100%; }
        .search input:focus { border-color: var(--brand); box-shadow: 0 0 0 0.2rem rgba(15, 118, 110,0.15); outline: none; }

        /* Application cards */
        .app-card { background: var(--th-surface); border-radius: 6px; box-shadow: 0 4px 16px rgba(0,0,0,0.05); border-left: 5px solid var(--line); height: 100%; display: flex; flex-direction: column; transition: box-shadow 0.2s ease; }
        .app-card:hover { box-shadow: 0 10px 28px rgba(0,0,0,0.1); }
        .app-card.pending { border-left-color: var(--pending); }
        .app-card.accepted { border-left-color: var(--accepted); }
        .app-card.booked { border-left-color: var(--booked); }
        .app-card.declined { border-left-color: var(--declined); }
        .app-body { padding: 20px 22px 16px; flex: 1; }
        .app-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; }
        .category-chip { background: var(--brand-soft); color: var(--brand-dark); font-size: 12px; font-weight: 600; padding: 3px 12px; border-radius: 6px; }
        .status-pill { font-size: 12px; font-weight: 700; padding: 4px 12px; border-radius: 6px; white-space: nowrap; }
        .status-pill.pending { background: var(--pending-soft); color: #b86e00; }
        .status-pill.accepted { background: var(--accepted-soft); color: #087990; }
        .status-pill.booked { background: var(--booked-soft); color: var(--brand-dark); }
        .status-pill.declined { background: var(--declined-soft); color: var(--declined); }
        .app-title { font-size: 18px; font-weight: 700; margin: 12px 0 4px; }
        .app-desc { font-size: 13px; color: var(--muted); margin-bottom: 14px; }
        .budget { font-size: 22px; font-weight: 700; color: var(--brand-dark); }
        .budget small { font-size: 12px; color: var(--muted); font-weight: 500; }
        .meta { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 14px; margin-top: 12px; font-size: 13px; }
        .meta div { display: flex; align-items: flex-start; gap: 8px; color: var(--th-text-2); min-width: 0; }
        .meta i { color: var(--brand); width: 14px; margin-top: 3px; flex-shrink: 0; }
        .meta span { overflow: hidden; text-overflow: ellipsis; }
        .meta .full { grid-column: 1 / -1; }

        /* Progress tracker */
        .tracker { display: flex; align-items: center; margin: 18px 0 4px; }
        .step { display: flex; flex-direction: column; align-items: center; font-size: 11px; color: var(--muted); font-weight: 600; flex-shrink: 0; width: 64px; text-align: center; }
        .step .dot { width: 26px; height: 26px; border-radius: 50%; background: var(--th-surface-3); color: #adb5bd; display: flex; align-items: center; justify-content: center; font-size: 11px; margin-bottom: 4px; }
        .step.done .dot { background: var(--brand); color: white; }
        .step.done { color: var(--brand-dark); }
        .step.failed .dot { background: var(--declined); color: white; }
        .step.failed { color: var(--declined); }
        .bar { flex: 1; height: 3px; background: var(--th-surface-3); margin-bottom: 18px; border-radius: 3px; }
        .bar.done { background: var(--brand); }

        /* Footer */
        .app-footer { border-top: 1px solid var(--line); padding: 12px 22px; display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; }
        .client { display: flex; align-items: center; gap: 10px; min-width: 0; }
        .client img, .client .initial { width: 34px; height: 34px; border-radius: 50%; object-fit: cover; flex-shrink: 0; }
        .client .initial { background: var(--brand); color: white; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 14px; }
        .client .name { font-size: 13px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .client .applied { font-size: 11px; color: var(--muted); }
        .actions { display: flex; gap: 6px; }
        .actions .btn { border-radius: 6px; font-size: 13px; font-weight: 600; padding: 5px 14px; }
        .btn-brand { background: var(--brand); color: white; border: none; }
        .btn-brand:hover { background: var(--brand-dark); color: white; }
        .btn-outline-brand { border: 2px solid var(--brand); color: var(--brand); background: transparent; padding: 3px 12px !important; }
        .btn-outline-brand:hover { background: var(--brand); color: white; }

        /* Empty state */
        .empty { background: var(--th-surface); border-radius: 6px; padding: 50px 20px; text-align: center; box-shadow: 0 4px 16px rgba(0,0,0,0.05); }
        .empty i { font-size: 52px; color: #cfd8dc; margin-bottom: 12px; }
        .empty h5 { font-weight: 700; }
        .no-match { display: none; }

        @media (max-width: 768px) {
            .tabs { grid-template-columns: repeat(2, 1fr); padding: 0 10px; }
            .tabs .tab-all { grid-column: 1 / -1; }
            .page-header { padding: 22px 20px 44px; }
            .search { width: 100%; }
            .meta { grid-template-columns: 1fr; }
        }
    </style>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=5"></script>
</head>
<body>
    <div class="container page mt-3">
        <a href="dashboard.php" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left me-2"></i> Back to Dashboard</a>
    </div>

    <div class="container page mt-3 mb-5">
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

        <!-- Header -->
        <div class="page-header pb-5">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div>
                    <h3><i class="fas fa-briefcase me-2"></i> My Applications</h3>
                    <p>Track every job you've applied to, from application to booking.</p>
                </div>
                <a href="dashboard.php" class="btn btn-light"><i class="fas fa-search me-1"></i> Find More Jobs</a>
            </div>
        </div>

        <!-- Status tabs -->
        <div class="tabs">
            <?php
            $tabs = [
                'all'      => ['All',      'fa-layer-group'],
                'pending'  => ['Pending',  'fa-hourglass-half'],
                'booked'   => ['Accepted', 'fa-calendar-check'],
                'done'     => ['Done',     'fa-check-double'],
                'declined' => ['Declined', 'fa-times-circle'],
            ];
            foreach ($tabs as $key => [$label, $icon]): ?>
                <a href="?status=<?= $key ?>" class="tab tab-<?= $key ?> <?= $status_filter === $key ? 'active' : '' ?>">
                    <span class="tab-icon"><i class="fas <?= $icon ?>"></i></span>
                    <span>
                        <div class="tab-count"><?= $counts[$key] ?></div>
                        <div class="tab-label"><?= $label ?></div>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>

        <!-- Toolbar -->
        <div class="toolbar">
            <h5><?= $title ?> <span class="text-muted fw-normal">(<?= count($matches) ?>)</span></h5>
            <?php if (count($matches) > 0): ?>
                <div class="search">
                    <i class="fas fa-search"></i>
                    <input type="text" id="searchInput" placeholder="Search title, category, location, client…" autocomplete="off">
                </div>
            <?php endif; ?>
        </div>

        <?php if (count($matches) === 0): ?>
            <div class="empty">
                <i class="fas fa-folder-open"></i>
                <h5>
                    <?php if ($status_filter === 'pending'): ?>No pending applications
                    <?php elseif ($status_filter === 'booked'): ?>No accepted jobs right now
                    <?php elseif ($status_filter === 'done'): ?>No finished jobs yet
                    <?php elseif ($status_filter === 'declined'): ?>No declined applications
                    <?php else: ?>You haven't applied to any jobs yet
                    <?php endif; ?>
                </h5>
                <p class="text-muted">Browse open jobs that match your skills and apply in one tap.</p>
                <a href="dashboard.php" class="btn btn-brand rounded-pill px-4"><i class="fas fa-search me-1"></i> Browse Jobs</a>
            </div>
        <?php else: ?>
            <div class="row g-3" id="appGrid">
                <?php foreach ($matches as $m):
                    $is_declined = $m['status'] === 'declined';
                    $is_accepted = in_array($m['status'], ['accepted', 'booked'], true);
                    $is_done     = $is_accepted && $m['job_status'] === 'completed';   // client marked the job completed
                    $meta = $is_done ? $status_meta['done']
                    : ($m['job_status'] === 'cancelled' ? ['label' => 'Job Cancelled', 'icon' => 'fa-ban', 'class' => 'declined']
                    : ($status_meta[$m['status']] ?? $status_meta['pending']));
                    $my_rating = $my_ratings[$m['job_id']] ?? null;
                    $search_text = strtolower($m['title'] . ' ' . $m['category'] . ' ' . $m['address'] . ' ' . $m['client_name']);
                ?>
                    <div class="col-md-6 app-item" data-search="<?= htmlspecialchars($search_text) ?>">
                        <div class="app-card <?= $meta['class'] ?>">
                            <div class="app-body">
                                <div class="app-top">
                                    <span class="category-chip"><i class="fas fa-tag me-1"></i><?= htmlspecialchars($m['category']) ?></span>
                                    <span class="status-pill <?= $meta['class'] ?>"><i class="fas <?= $meta['icon'] ?> me-1"></i><?= $meta['label'] ?></span>
                                </div>

                                <div class="app-title"><?= htmlspecialchars($m['title']) ?></div>
                                <div class="app-desc"><?= htmlspecialchars(mb_strimwidth($m['description'], 0, 110, '…')) ?></div>

                                <div class="budget">₱<?= number_format((float)$m['budget'], 2) ?> <small>budget</small></div>

                                <div class="meta">
                                    <div><i class="fas fa-calendar"></i><span><?= $m['preferred_date'] ? date('M d, Y', strtotime($m['preferred_date'])) : 'Flexible date' ?></span></div>
                                    <div><i class="fas fa-clock"></i><span><?= $m['preferred_time'] ? date('h:i A', strtotime($m['preferred_time'])) : 'Flexible time' ?></span></div>
                                    <div><i class="fas fa-users"></i><span><?= (int)$m['required_workers'] ?> worker<?= $m['required_workers'] > 1 ? 's' : '' ?> needed</span></div>
                                    <div><i class="fas fa-info-circle"></i><span>Job <?= htmlspecialchars(str_replace('_', ' ', $m['job_status'])) ?></span></div>
                                    <div class="full"><i class="fas fa-map-marker-alt"></i><span><?= htmlspecialchars($m['address']) ?></span></div>
                                </div>

                                <!-- Progress tracker -->
                                <div class="tracker">
                                    <div class="step done"><span class="dot"><i class="fas fa-paper-plane"></i></span>Applied</div>
                                    <div class="bar <?= ($is_accepted || $is_declined) ? 'done' : '' ?>"></div>
                                    <?php if ($is_declined): ?>
                                        <div class="step failed"><span class="dot"><i class="fas fa-times"></i></span>Declined</div>
                                    <?php else: ?>
                                        <div class="step <?= $is_accepted ? 'done' : '' ?>"><span class="dot"><i class="fas fa-handshake"></i></span>Accepted</div>
                                        <div class="bar <?= $is_done ? 'done' : '' ?>"></div>
                                        <div class="step <?= $is_done ? 'done' : '' ?>"><span class="dot"><i class="fas fa-check-double"></i></span>Done</div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="app-footer">
                                <div class="client">
                                    <?php if (!empty($m['client_picture'])): ?>
                                        <img src="../../<?= htmlspecialchars($m['client_picture']) ?>" alt="">
                                    <?php else: ?>
                                        <span class="initial"><?= htmlspecialchars(mb_strtoupper(mb_substr($m['client_name'] ?? '?', 0, 1))) ?></span>
                                    <?php endif; ?>
                                    <div style="min-width:0;">
                                        <div class="name"><?= htmlspecialchars($m['client_name']) ?></div>
                                        <div class="applied">Applied <?= timeAgo($m['matched_at']) ?></div>
                                    </div>
                                </div>
                                <div class="actions">
                                    <?php if ($is_done && $my_rating): ?>
                                        <span class="rated-chip" title="Your rating for this client"><i class="fas fa-star"></i> <?= (int)$my_rating ?> Rated</span>
                                    <?php elseif ($is_done): ?>
                                        <button type="button" class="btn btn-rate" data-bs-toggle="collapse" data-bs-target="#rate<?= (int)$m['id'] ?>" aria-expanded="false">
                                            <i class="fas fa-star me-1"></i> Rate Client
                                        </button>
                                    <?php endif; ?>
                                    <?php if ($is_accepted): ?>
                                        <a href="../shared/messaging.php?with=<?= (int)$m['client_id'] ?>" class="btn btn-outline-brand" title="Message client"><i class="fas fa-comment"></i></a>
                                    <?php endif; ?>
                                    <a href="view_job.php?id=<?= (int)$m['job_id'] ?>" class="btn btn-brand">View Details</a>
                                    <a href="../shared/report.php?job=<?= (int)$m['job_id'] ?>" class="btn btn-report-flag" title="Report a problem with this client" aria-label="Report a problem with this client">
                                        <i class="fas fa-flag"></i>
                                    </a>
                                </div>
                            </div>

                            <?php if ($is_done && !$my_rating): ?>
                                <!-- Rate client (opens from the "Rate Client" button) -->
                                <div class="collapse" id="rate<?= (int)$m['id'] ?>">
                                    <form method="POST" action="reviews.php" class="rate-box">
                                        <input type="hidden" name="submit_rating" value="1">
                                        <input type="hidden" name="return" value="applications">
                                        <input type="hidden" name="job_id" value="<?= (int)$m['job_id'] ?>">
                                        <div class="d-flex align-items-center flex-wrap gap-2 mb-2">
                                            <span class="fw-semibold small">How was working with <?= htmlspecialchars(explode(' ', trim($m['client_name']))[0]) ?>?</span>
                                            <div class="star-input">
                                                <?php for ($s = 5; $s >= 1; $s--): ?>
                                                    <input type="radio" id="st<?= $s ?>_<?= (int)$m['id'] ?>" name="rating" value="<?= $s ?>" <?= $s === 5 ? 'required' : '' ?>>
                                                    <label for="st<?= $s ?>_<?= (int)$m['id'] ?>" title="<?= $s ?> star<?= $s > 1 ? 's' : '' ?>"><i class="fas fa-star"></i></label>
                                                <?php endfor; ?>
                                            </div>
                                            <span class="rate-hint">Tap a star</span>
                                        </div>
                                        <textarea name="review" class="form-control form-control-sm mb-2" rows="2" maxlength="1000" placeholder="Was the client clear, fair, and on time with payment? (optional)"></textarea>
                                        <div class="text-end">
                                            <button type="submit" class="btn btn-brand btn-sm rounded-pill px-3"><i class="fas fa-paper-plane me-1"></i> Submit Rating</button>
                                        </div>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="empty no-match mt-3" id="noMatch">
                <i class="fas fa-search"></i>
                <h5>No matching applications</h5>
                <p class="text-muted mb-0">Try a different search term.</p>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Rating word next to the stars
        const RATING_WORDS = { 1: 'Poor', 2: 'Fair', 3: 'Good', 4: 'Very good', 5: 'Excellent!' };
        document.querySelectorAll('.rate-box').forEach(form => {
            const hint = form.querySelector('.rate-hint');
            form.querySelectorAll('input[name="rating"]').forEach(input => input.addEventListener('change', () => {
                hint.textContent = RATING_WORDS[input.value];
                hint.classList.add('set');
            }));
        });

        const searchInput = document.getElementById('searchInput');
        if (searchInput) {
            const items = document.querySelectorAll('.app-item');
            const noMatch = document.getElementById('noMatch');
            searchInput.addEventListener('input', function () {
                const q = this.value.toLowerCase().trim();
                let shown = 0;
                items.forEach(el => {
                    const hit = !q || el.dataset.search.includes(q);
                    el.style.display = hit ? '' : 'none';
                    if (hit) shown++;
                });
                noMatch.style.display = shown ? 'none' : 'block';
            });
        }
    </script>
</body>
</html>
