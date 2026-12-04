<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('client');

$uid = $_SESSION['user_id'];

$stmt = $pdo->prepare("
    SELECT j.*, c.name AS category,
           (SELECT COUNT(*) FROM job_matches WHERE job_id = j.id) AS applicant_count
    FROM job_requests j
    JOIN service_categories c ON j.category_id = c.id
    WHERE j.client_id = ?
    ORDER BY j.created_at DESC
");
$stmt->execute([$uid]);
$all_jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

$groups = [
    'open'        => ['label' => 'Open',        'icon' => 'fa-folder-open',  'jobs' => []],
    'in_progress' => ['label' => 'In Progress', 'icon' => 'fa-spinner',      'jobs' => []],
    'completed'   => ['label' => 'Completed',   'icon' => 'fa-check-circle', 'jobs' => []],
    'cancelled'   => ['label' => 'Cancelled',   'icon' => 'fa-times-circle', 'jobs' => []],
];
foreach ($all_jobs as $j) {
    if (isset($groups[$j['status']])) {
        $groups[$j['status']]['jobs'][] = $j;
    }
}

$total_jobs = count($all_jobs);

// ---------- Workers hired on completed jobs (for rating) ----------
$stmt = $pdo->prepare("
    SELECT jm.job_id, u.id AS worker_id, u.full_name, u.profile_picture
    FROM job_matches jm
    JOIN job_requests j ON j.id = jm.job_id
    JOIN users u ON u.id = jm.worker_id
    WHERE j.client_id = ? AND j.status = 'completed' AND jm.status IN ('accepted', 'booked')
    ORDER BY u.full_name
");
$stmt->execute([$uid]);
$hired = [];   // job_id => [workers]
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $w) {
    $hired[$w['job_id']][] = $w;
}

// Ratings this client already gave: "jobId-workerId" => stars
$stmt = $pdo->prepare("
    SELECT CONCAT(b.job_id, '-', r.reviewee_id) AS k, r.rating
    FROM ratings r JOIN bookings b ON b.id = r.booking_id
    WHERE r.reviewer_id = ?
");
$stmt->execute([$uid]);
$my_ratings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
?>
<!DOCTYPE html>
<html>
<head>
    <title>My Jobs – TrabaHanap</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        body { background: var(--th-bg); }

        .my-jobs-page { max-width: 1200px; margin: 30px auto; padding: 0 16px; }

        .page-head {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 8px; /* reduced so back button sits close underneath */
        }
        .page-head h3 {
            margin: 0;
            font-weight: 700;
            color: var(--th-text);
            font-size: 22px;
        }
        .page-head h3 i { color: #4e73df; margin-right: 8px; }

        /* ✅ New class for the back-button row */
        .back-row {
            margin-bottom: 20px;
        }

        .job-section { margin-bottom: 34px; }
        .job-section-header {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 14px;
            padding-bottom: 10px;
            border-bottom: 2px solid #eef1f7;
        }
        .job-section-header .section-icon {
            width: 34px; height: 34px;
            border-radius: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            color: #fff;
        }
        .job-section-header h5 {
            margin: 0;
            font-weight: 700;
            font-size: 16.5px;
            color: var(--th-text);
        }
        .job-section-header .section-count {
            background: #f0f4ff;
            color: #4e73df;
            padding: 3px 12px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            margin-left: 4px;
        }
        .job-section-header .section-hint {
            margin-left: auto;
            font-size: 12.5px;
            color: var(--th-muted);
        }

        .section-open        .section-icon { background: linear-gradient(135deg, #0f766e, #2dd4bf); }
        .section-open        .section-count { background: #e6f4f1; color: #2dd4bf; }
        .section-in_progress .section-icon { background: linear-gradient(135deg, #f6c23e, #e0a800); }
        .section-in_progress .section-count { background: #fff5d6; color: #b38600; }
        .section-completed   .section-icon { background: linear-gradient(135deg, #4e73df, #224abe); }
        .section-completed   .section-count { background: #e7ecff; color: #4e73df; }
        .section-cancelled   .section-icon { background: linear-gradient(135deg, #e74a3b, #c0392b); }
        .section-cancelled   .section-count { background: #fde8e6; color: #e74a3b; }

        .postcard-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 16px;
        }

        .postcard {
            background: var(--th-surface);
            border-radius: 6px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            border-top: 4px solid #4e73df;
            display: flex;
            flex-direction: column;
            transition: transform 0.2s, box-shadow 0.2s;
            position: relative;
        }
        .postcard:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 22px rgba(78,115,223,0.15);
        }

        .postcard.status-open        { border-top-color: #2dd4bf; }
        .postcard.status-in_progress { border-top-color: #f6c23e; }
        .postcard.status-completed   { border-top-color: #4e73df; }
        .postcard.status-cancelled   { border-top-color: #e74a3b; }

        .postcard .status-pill {
            position: absolute;
            top: 10px;
            right: 10px;
            font-size: 11px;
            font-weight: 700;
            padding: 3px 12px;
            border-radius: 6px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .status-open        .status-pill { background: #e6f4f1; color: #2dd4bf; }
        .status-in_progress .status-pill { background: #fff5d6; color: #b38600; }
        .status-completed   .status-pill { background: #e7ecff; color: #4e73df; }
        .status-cancelled   .status-pill { background: #fde8e6; color: #e74a3b; }

        .postcard .pc-body {
            padding: 16px 18px 14px;
            flex: 1;
            display: flex;
            flex-direction: column;
        }

        .postcard .pc-category {
            font-size: 11px;
            color: var(--th-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-weight: 700;
            margin-bottom: 4px;
        }

        .postcard .pc-title {
            font-size: 16px;
            font-weight: 700;
            color: var(--th-text);
            margin: 0 0 8px;
            line-height: 1.35;
            padding-right: 80px;
        }

        .postcard .pc-desc {
            font-size: 13px;
            color: var(--th-muted);
            line-height: 1.55;
            margin-bottom: 12px;
            flex: 1;
        }

        .postcard .pc-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            font-size: 12.5px;
            color: var(--th-muted);
            padding-top: 12px;
            border-top: 1px dashed #eef1f7;
        }
        .postcard .pc-meta i { color: #4e73df; margin-right: 4px; }
        .postcard .pc-meta .applicants {
            background: #eef3ff;
            color: #4e73df;
            padding: 2px 10px;
            border-radius: 6px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .postcard .pc-footer {
            display: flex;
            gap: 8px;
            padding: 10px 16px;
            background: #fafbfc;
            border-top: 1px solid #eef1f7;
        }
        .postcard .pc-footer .btn {
            font-size: 12.5px;
            font-weight: 600;
            padding: 6px 14px;
            border-radius: 6px;
            flex: 1;
        }

        .section-empty {
            background: var(--th-surface);
            border-radius: 6px;
            border: 1.5px dashed #e5e9f2;
            padding: 30px 20px;
            text-align: center;
            color: var(--th-muted);
            font-size: 13.5px;
        }
        .section-empty i {
            color: #d1d9e6;
            font-size: 28px;
            display: block;
            margin-bottom: 8px;
        }

        .empty-state-card {
            background: var(--th-surface);
            border-radius: 6px;
            border: 1.5px dashed #e5e9f2;
            padding: 60px 20px;
            text-align: center;
        }
        .empty-state-card i { font-size: 56px; color: #d1d9e6; margin-bottom: 14px; }
        .empty-state-card h5 { color: #4a5568; font-weight: 700; margin-bottom: 6px; }
        .empty-state-card p { color: var(--th-muted); font-size: 14px; margin: 0 0 16px; }

        /* ---------- Rate workers (completed jobs) ---------- */
        .btn-rate { background: #f5b301; color: #3d2c00; border: none; }
        .btn-rate:hover { background: #e0a400; color: #3d2c00; }
        .btn-rated { background: rgba(245,179,1,0.15); color: #a37800; border: none; }
        html[data-bs-theme="dark"] .btn-rated { color: #f5c542; }

        @media (max-width: 640px) {
            .postcard-grid { grid-template-columns: 1fr; }
            .page-head h3 { font-size: 18px; }
            .job-section-header .section-hint { display: none; }
        }
    </style>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=5"></script>
</head>
<body>

<div class="my-jobs-page">

    <!-- Page header: title + Post New Job -->
    <div class="page-head">
        <h3><i class="fas fa-briefcase"></i> My Job Posts</h3>
        <a href="post_job.php" class="btn btn-sm btn-success">
            <i class="fas fa-plus me-1"></i> Post New Job
        </a>
    </div>

    <div class="back-row">
        <a href="dashboard.php" class="btn btn-sm btn-outline-secondary">
            <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
        </a>
    </div>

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

    <?php if ($total_jobs === 0): ?>

        <div class="empty-state-card">
            <i class="fas fa-folder-open"></i>
            <h5>No jobs yet</h5>
            <p>You haven't posted any jobs. Create your first one and reach verified workers instantly.</p>
            <a href="post_job.php" class="btn btn-success">
                <i class="fas fa-plus me-1"></i> Post Your First Job
            </a>
        </div>

    <?php else: ?>

        <?php foreach ($groups as $key => $group): ?>
            <?php $count = count($group['jobs']); ?>

            <div class="job-section section-<?= $key ?>" id="<?= $key ?>">

                <div class="job-section-header">
                    <div class="section-icon"><i class="fas <?= $group['icon'] ?>"></i></div>
                    <h5><?= $group['label'] ?></h5>
                    <span class="section-count"><?= $count ?></span>
                    <?php if ($key === 'open' && $count > 0): ?>
                        <span class="section-hint">Awaiting your review of applicants</span>
                    <?php elseif ($key === 'in_progress' && $count > 0): ?>
                        <span class="section-hint">Work currently underway</span>
                    <?php elseif ($key === 'completed' && $count > 0): ?>
                        <span class="section-hint">All finished jobs</span>
                    <?php elseif ($key === 'cancelled' && $count > 0): ?>
                        <span class="section-hint">Cancelled or removed jobs</span>
                    <?php endif; ?>
                </div>

                <?php if ($count === 0): ?>

                    <div class="section-empty">
                        <i class="fas <?= $group['icon'] ?>"></i>
                        No <?= strtolower($group['label']) ?> jobs.
                    </div>

                <?php else: ?>

                    <div class="postcard-grid">
                        <?php foreach ($group['jobs'] as $j): ?>
                            <?php
                                $job_workers = $hired[$j['id']] ?? [];
                                $unrated = 0;
                                foreach ($job_workers as $w) {
                                    if (!isset($my_ratings[$j['id'] . '-' . $w['worker_id']])) $unrated++;
                                }
                            ?>
                            <div class="postcard status-<?= htmlspecialchars($j['status']) ?>" id="job-<?= (int)$j['id'] ?>">

                                <span class="status-pill">
                                    <?= ucwords(str_replace('_', ' ', $j['status'])) ?>
                                </span>

                                <div class="pc-body">
                                    <div class="pc-category"><?= htmlspecialchars($j['category']) ?></div>

                                    <h6 class="pc-title">
                                        <?= htmlspecialchars($j['title'] ?: 'Untitled Job') ?>
                                    </h6>

                                    <?php if (!empty(trim((string)$j['description']))): ?>
                                        <div class="pc-desc">
                                            <?= htmlspecialchars(mb_strimwidth($j['description'], 0, 120, '…')) ?>
                                        </div>
                                    <?php endif; ?>

                                    <div class="pc-meta">
                                        <span><i class="fas fa-coins"></i>₱<?= number_format($j['budget'], 2) ?></span>
                                        <span><i class="fas fa-users"></i><?= (int)$j['required_workers'] ?> worker(s)</span>
                                        <?php if (!empty($j['preferred_date'])): ?>
                                            <span><i class="fas fa-calendar"></i><?= date('M d', strtotime($j['preferred_date'])) ?></span>
                                        <?php endif; ?>
                                        <?php if ($j['applicant_count'] > 0): ?>
                                            <span class="applicants">
                                                <i class="fas fa-user-check"></i><?= (int)$j['applicant_count'] ?> applicant(s)
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                </div>

                                <div class="pc-footer">
                                    <a href="job_details.php?id=<?= $j['id'] ?>" class="btn btn-primary">
                                        <i class="fas fa-eye me-1"></i> View
                                    </a>
                                    <?php if ($j['status'] === 'open'): ?>
                                        <a href="edit_job.php?id=<?= $j['id'] ?>" class="btn btn-outline-warning">
                                            <i class="fas fa-edit me-1"></i> Edit
                                        </a>
                                    <?php elseif ($j['status'] === 'in_progress'): ?>
                                        <a href="job_details.php?id=<?= $j['id'] ?>&complete=1"
                                           class="btn btn-outline-success"
                                           onclick="return confirm('Mark this job as completed?')">
                                            <i class="fas fa-check me-1"></i> Complete
                                        </a>
                                    <?php elseif ($j['status'] === 'completed' && $job_workers): ?>
                                        <a href="job_details.php?id=<?= (int)$j['id'] ?>#rate-workers" class="btn <?= $unrated ? 'btn-rate' : 'btn-rated' ?>">
                                            <i class="fas fa-star me-1"></i>
                                            <?= $unrated ? 'Rate Worker' . (count($job_workers) > 1 ? 's' : '') : 'Rated' ?>
                                        </a>
                                    <?php else: ?>
                                        <span class="btn btn-outline-secondary disabled">
                                            <i class="fas fa-lock me-1"></i> Locked
                                        </span>
                                    <?php endif; ?>
                                    <?php if ($j['applicant_count'] > 0): ?>
                                        <a href="../shared/report.php?job=<?= (int)$j['id'] ?>" class="btn btn-report-flag" title="Report a problem with a worker on this job" aria-label="Report a problem">
                                            <i class="fas fa-flag"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>

                            </div>
                        <?php endforeach; ?>
                    </div>

                <?php endif; ?>

            </div>
        <?php endforeach; ?>

    <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
