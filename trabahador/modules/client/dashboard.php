<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/chatbot.php';
requireLogin();
requireRole('client');

$user = getUser($pdo, $_SESSION['user_id']);
$uid  = $_SESSION['user_id'];

// Stats
$stmt = $pdo->prepare("SELECT COUNT(*) FROM job_requests WHERE client_id = ? AND status = 'open'");
$stmt->execute([$uid]); $open_jobs = $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM job_requests WHERE client_id = ? AND status = 'completed'");
$stmt->execute([$uid]); $completed_jobs = $stmt->fetchColumn();

// All jobs grouped by status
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

// Chart data
$statuses = ['open', 'in_progress', 'completed', 'cancelled'];
$job_status_counts = [];
foreach ($statuses as $status) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM job_requests WHERE client_id = ? AND status = ?");
    $stmt->execute([$uid, $status]);
    $job_status_counts[] = (int)$stmt->fetchColumn();
}

$job_labels = []; $job_data = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM job_requests WHERE client_id = ? AND DATE(created_at) = ?");
    $stmt->execute([$uid, $date]);
    $job_labels[] = date('M d', strtotime($date));
    $job_data[]   = (int)$stmt->fetchColumn();
}

// ---- Sidebar: things that need the client's attention ----
$stmt = $pdo->prepare("SELECT COUNT(*) FROM job_matches jm JOIN job_requests j ON jm.job_id = j.id WHERE j.client_id = ? AND jm.status = 'pending'");
$stmt->execute([$uid]); $pending_applicants = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("
    SELECT COUNT(*) FROM job_matches jm
    JOIN job_requests j ON jm.job_id = j.id
    WHERE j.client_id = ? AND jm.status IN ('accepted', 'booked') AND j.status = 'completed'
      AND NOT EXISTS (
          SELECT 1 FROM ratings r JOIN bookings b ON r.booking_id = b.id
          WHERE r.reviewer_id = ? AND r.reviewee_id = jm.worker_id AND b.job_id = j.id
      )
");
$stmt->execute([$uid, $uid]); $workers_to_rate = (int)$stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0");
$stmt->execute([$uid]); $unread_messages = (int)$stmt->fetchColumn();

// ---- Sidebar: latest applicants ----
$stmt = $pdo->prepare("
    SELECT jm.status, jm.matched_at, j.id AS job_id, j.title AS job_title,
           u.full_name AS worker_name, u.profile_picture
    FROM job_matches jm
    JOIN job_requests j ON jm.job_id = j.id
    JOIN users u ON jm.worker_id = u.id
    WHERE j.client_id = ?
    ORDER BY jm.matched_at DESC
    LIMIT 4
");
$stmt->execute([$uid]);
$recent_applicants = $stmt->fetchAll(PDO::FETCH_ASSOC);

/** "5m ago", "3h ago", "2d ago" */
function timeAgoShort($ts) {
    $d = time() - strtotime($ts);
    if ($d < 60) return 'just now';
    if ($d < 3600) return floor($d / 60) . 'm ago';
    if ($d < 86400) return floor($d / 3600) . 'h ago';
    if ($d < 604800) return floor($d / 86400) . 'd ago';
    return date('M d', strtotime($ts));
}

$stmt = $pdo->prepare("
    SELECT c.name, COUNT(j.id) AS count
    FROM job_requests j
    JOIN service_categories c ON j.category_id = c.id
    WHERE j.client_id = ?
    GROUP BY j.category_id
    ORDER BY count DESC LIMIT 5
");
$stmt->execute([$uid]);
$category_labels = []; $category_data = [];
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $category_labels[] = $row['name'];
    $category_data[]   = (int)$row['count'];
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Client Dashboard – TrabaHanap</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        :root {
            --brand: #0f766e;
            --brand-dark: #115e59;
            --brand-light: #2dd4bf;
            --brand-bg: #e6f4f1;
            --brand-bg-soft: #e6f4f1;
        }

        .stat-card { border-radius: 6px; transition: 0.2s; cursor: pointer; }
        .stat-card:hover { transform: translateY(-4px); box-shadow: 0 8px 20px rgba(15, 118, 110,0.15); }

        .chart-card {
            border-radius: 6px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.06);
            padding: 14px 16px;
        }
        .chart-card .card-title {
            font-size: 13.5px;
            font-weight: 600;
            color: var(--th-text);
            margin-bottom: 8px;
        }
        .chart-card .card-title i { color: var(--brand) !important; }
        .chart-container { position: relative; height: 170px; }
        .chart-container.tall { height: 180px; }

        /* ---- Post job + my job posts row ---- */
        .action-jobs-row {
            display: grid;
            grid-template-columns: 240px 1fr;
            gap: 18px;
            align-items: start;
        }
        @media (max-width: 768px) {
            .action-jobs-row { grid-template-columns: 1fr; }
        }

        /* Post job card */
        .post-job-card {
            background: linear-gradient(135deg, #0f766e, #2dd4bf);
            color: #fff;
            border-radius: 6px;
            padding: 22px;
            text-align: center;
            box-shadow: 0 4px 16px rgba(15, 118, 110,0.28);
        }

        /* ---- Left sidebar under "Post New Job" ---- */
        .side-col { display: flex; flex-direction: column; gap: 14px; }
        @media (min-width: 769px) and (min-height: 820px) {
            .side-col { position: sticky; top: 90px; }
        }
        .side-card {
            background: var(--th-surface);
            border: 1px solid var(--th-border);
            border-radius: 6px;
            padding: 14px;
        }
        .side-title {
            font-size: 11.5px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--th-muted);
            margin-bottom: 10px;
        }
        .side-title i { color: var(--brand); margin-right: 6px; }
        .side-empty { font-size: 12.5px; color: var(--th-muted); line-height: 1.5; }

        .todo-row, .app-row {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 7px 8px;
            margin: 0 -8px;
            border-radius: 6px;
            text-decoration: none;
            color: var(--th-text);
            transition: background 0.15s ease;
        }
        .todo-row:hover, .app-row:hover { background: var(--th-surface-2); color: var(--th-text); }
        .todo-icon {
            width: 30px; height: 30px;
            border-radius: 9px;
            display: flex; align-items: center; justify-content: center;
            font-size: 13px;
            flex-shrink: 0;
        }
        .t-blue  { background: rgba(78,115,223,0.14); color: #4e73df; }
        .t-gold  { background: rgba(246,194,62,0.18); color: #d69e00; }
        .t-green { background: rgba(15, 118, 110,0.14); color: var(--brand); }
        .todo-text { flex: 1; font-size: 13px; font-weight: 600; }
        .todo-num {
            min-width: 26px;
            text-align: center;
            padding: 1px 8px;
            border-radius: 6px;
            font-size: 12px;
            font-weight: 700;
            background: var(--th-surface-3);
            color: var(--th-muted);
        }
        .todo-num.hot { background: #e74a3b; color: #fff; }

        .app-avatar {
            width: 34px; height: 34px;
            border-radius: 50%;
            object-fit: cover;
            flex-shrink: 0;
        }
        .app-initial {
            display: flex; align-items: center; justify-content: center;
            background: var(--brand-bg);
            color: var(--brand);
            font-weight: 700;
            font-size: 14px;
        }
        .app-text { flex: 1; min-width: 0; display: flex; flex-direction: column; line-height: 1.25; }
        .app-name { font-size: 13px; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .app-job { font-size: 11.5px; color: var(--th-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .app-side { display: flex; flex-direction: column; align-items: flex-end; gap: 3px; flex-shrink: 0; }
        .app-time { font-size: 10.5px; color: var(--th-muted); }
        .app-dot { width: 8px; height: 8px; border-radius: 50%; }
        .app-dot.s-pending  { background: #f6c23e; }
        .app-dot.s-accepted { background: #4e73df; }
        .app-dot.s-booked   { background: #2dd4bf; }
        .app-dot.s-declined { background: #e74a3b; }

        .quick-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        .quick-grid a {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 5px;
            padding: 10px 6px;
            border-radius: 6px;
            background: var(--th-surface-2);
            border: 1px solid var(--th-border);
            font-size: 12px;
            font-weight: 600;
            color: var(--th-text-2);
            text-decoration: none;
            transition: border-color 0.15s ease, color 0.15s ease, transform 0.15s ease;
        }
        .quick-grid a i { font-size: 16px; color: var(--brand); }
        .quick-grid a:hover { border-color: var(--brand); color: var(--brand); transform: translateY(-1px); }

        /* Dark mode: card footers / dividers that were hard-coded light */
        html[data-bs-theme="dark"] .postcard .pc-footer { background: var(--th-surface-2); border-top-color: var(--th-border); }
        html[data-bs-theme="dark"] .postcard .pc-meta { border-top-color: var(--th-border); }
        html[data-bs-theme="dark"] .mini-section-head { border-bottom-color: var(--th-border); }
        html[data-bs-theme="dark"] .mini-empty { background: var(--th-surface-2); border-color: var(--th-border); color: var(--th-muted); }
        html[data-bs-theme="dark"] .jobs-empty { border-color: var(--th-border); }
        html[data-bs-theme="dark"] .jobs-empty h6 { color: var(--th-text); }
        html[data-bs-theme="dark"] { --brand-bg: rgba(15, 118, 110,0.16); }
        .post-job-card .icon-circle {
            width: 56px; height: 56px;
            border-radius: 50%;
            background: rgba(255,255,255,0.2);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 12px;
            font-size: 22px;
        }
        .post-job-card h5 { font-weight: 700; margin: 0 0 6px; font-size: 17px; }
        .post-job-card p { font-size: 13px; opacity: 0.92; margin: 0 0 16px; line-height: 1.5; }
        .post-job-card .btn-post {
            background: var(--th-surface);
            color: #2dd4bf;
            border: none;
            padding: 10px 22px;
            border-radius: 6px;
            font-weight: 700;
            font-size: 14px;
            width: 100%;
            transition: all 0.2s;
        }
        .post-job-card .btn-post:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(0,0,0,0.2);
            color: #0f766e;
        }

        /* My job posts panel */
        .jobs-panel-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            margin-bottom: 14px;
        }
        .jobs-panel-header .label {
            font-size: 13px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: var(--th-muted);
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .jobs-panel-header .label i { color: var(--brand); }
        .jobs-panel-header .label .count {
            background: var(--brand-bg);
            color: var(--brand);
            padding: 2px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
        }
        .jobs-panel-header .btn-all {
            font-size: 12px;
            font-weight: 600;
            color: var(--brand);
            text-decoration: none;
        }
        .jobs-panel-header .btn-all:hover { text-decoration: underline; }

        /* Mini section per status */
        .mini-section { margin-bottom: 18px; }
        .mini-section:last-child { margin-bottom: 0; }

        .mini-section-head {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 10px;
            padding-bottom: 6px;
            border-bottom: 1.5px solid #eef1f7;
        }
        .mini-section-head .ms-icon {
            width: 26px; height: 26px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 11px;
            color: #fff;
        }
        .mini-section-head h6 {
            margin: 0;
            font-weight: 700;
            font-size: 13.5px;
            color: var(--th-text);
        }
        .mini-section-head .ms-count {
            background: var(--brand-bg);
            color: var(--brand);
            padding: 1px 9px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
        }
        .mini-section-head .ms-empty {
            margin-left: auto;
            font-size: 12px;
            color: #a0aec0;
            font-style: italic;
        }

        /* Section color themes */
        .mini-open        .ms-icon { background: linear-gradient(135deg, #0f766e, #2dd4bf); }
        .mini-open        .ms-count { background: #e6f4f1; color: #2dd4bf; }
        .mini-in_progress .ms-icon { background: linear-gradient(135deg, #f6c23e, #e0a800); }
        .mini-in_progress .ms-count { background: #fff5d6; color: #b38600; }
        .mini-completed   .ms-icon { background: linear-gradient(135deg, #4e73df, #224abe); }
        .mini-completed   .ms-count { background: #e7ecff; color: #4e73df; }
        .mini-cancelled   .ms-icon { background: linear-gradient(135deg, #e74a3b, #c0392b); }
        .mini-cancelled   .ms-count { background: #fde8e6; color: #e74a3b; }

        /* Postcard grid */
        .pc-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
            gap: 12px;
        }

        .postcard {
            background: var(--th-surface);
            border-radius: 6px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            border-top: 3px solid var(--brand);
            display: flex;
            flex-direction: column;
            transition: transform 0.2s, box-shadow 0.2s;
            position: relative;
        }
        .postcard:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 18px rgba(15, 118, 110,0.15);
        }
        .postcard.status-open        { border-top-color: #2dd4bf; }
        .postcard.status-in_progress { border-top-color: #f6c23e; }
        .postcard.status-completed   { border-top-color: #4e73df; }
        .postcard.status-cancelled   { border-top-color: #e74a3b; }

        .postcard .status-pill {
            position: absolute;
            top: 8px;
            right: 8px;
            font-size: 10px;
            font-weight: 700;
            padding: 2px 9px;
            border-radius: 6px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
        }
        .status-open        .status-pill { background: #e6f4f1; color: #2dd4bf; }
        .status-in_progress .status-pill { background: #fff5d6; color: #b38600; }
        .status-completed   .status-pill { background: #e7ecff; color: #4e73df; }
        .status-cancelled   .status-pill { background: #fde8e6; color: #e74a3b; }

        .postcard .pc-body {
            padding: 12px 14px 10px;
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        .postcard .pc-category {
            font-size: 10.5px;
            color: var(--th-muted);
            text-transform: uppercase;
            letter-spacing: 0.4px;
            font-weight: 700;
            margin-bottom: 3px;
        }
        .postcard .pc-title {
            font-size: 14px;
            font-weight: 700;
            color: var(--th-text);
            margin: 0 0 8px;
            line-height: 1.35;
            padding-right: 70px;
        }
        .postcard .pc-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            font-size: 12px;
            color: var(--th-muted);
            padding-top: 8px;
            border-top: 1px dashed #eef1f7;
            margin-top: auto;
        }
        .postcard .pc-meta i { color: var(--brand); margin-right: 3px; }
        .postcard .pc-meta .applicants {
            background: var(--brand-bg);
            color: var(--brand);
            padding: 1px 8px;
            border-radius: 6px;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            gap: 3px;
            font-size: 11px;
        }
        .postcard .pc-footer {
            display: flex;
            gap: 6px;
            padding: 8px 12px;
            background: #fafbfc;
            border-top: 1px solid #eef1f7;
        }
        .postcard .pc-footer .btn {
            font-size: 11.5px;
            font-weight: 600;
            padding: 5px 10px;
            border-radius: 6px;
            flex: 1;
        }
        /* Override Bootstrap primary buttons to green */
        .postcard .pc-footer .btn.btn-primary {
            background: var(--brand);
            border-color: var(--brand);
        }
        .postcard .pc-footer .btn.btn-primary:hover {
            background: var(--brand-dark);
            border-color: var(--brand-dark);
        }

        /* Empty states */
        .mini-empty {
            background: #fafbfc;
            border: 1.5px dashed #eef1f7;
            border-radius: 6px;
            padding: 16px;
            text-align: center;
            font-size: 12.5px;
            color: #a0aec0;
        }
        .mini-empty i {
            color: #d1d9e6;
            font-size: 18px;
            margin-right: 6px;
            vertical-align: middle;
        }

        .jobs-empty {
            background: var(--th-surface);
            border-radius: 6px;
            border: 1.5px dashed #e5e9f2;
            padding: 40px 20px;
            text-align: center;
        }
        .jobs-empty i { font-size: 44px; color: #d1d9e6; margin-bottom: 10px; }
        .jobs-empty h6 { color: #4a5568; font-weight: 700; margin-bottom: 4px; }
        .jobs-empty p { color: var(--th-muted); font-size: 13px; margin: 0; }
    </style>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=5"></script>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-success sticky-top shadow-sm">
        <div class="container">
            <?= navProfileChip($user, 'profile.php') ?>            <div class="collapse navbar-collapse">
                <ul class="navbar-nav me-auto">
                    <li class="nav-item"><a class="nav-link active" href="dashboard.php">Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link" href="post_job.php">Post Job</a></li>
                    <li class="nav-item"><a class="nav-link" href="my_jobs.php">My Jobs</a></li>
                    <li class="nav-item"><a class="nav-link" href="../shared/notifications.php">Notifications <span class="badge bg-danger"><?= getUnreadCount($pdo, $_SESSION['user_id']) ?></span></a></li>
                    <li class="nav-item"><a class="nav-link" href="../shared/messaging.php">Messages</a></li>
                </ul>
                <a class="navbar-brand ms-3 me-0" href="dashboard.php">🛠️ TrabaHanap</a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <h3>Client Dashboard</h3>

        <!-- Stat cards -->
        <div class="row mt-3">
            <div class="col-md-6 mb-3">
                <div class="card text-center p-3 stat-card h-100">
                    <h5>Open Jobs</h5>
                    <h2><?= $open_jobs ?></h2>
                </div>
            </div>
            <div class="col-md-6 mb-3">
                <div class="card text-center p-3 stat-card h-100">
                    <h5>Completed</h5>
                    <h2><?= $completed_jobs ?></h2>
                </div>
            </div>
        </div>

        <!-- Charts (compact) -->
        <div class="row">
            <div class="col-md-6 mb-3">
                <div class="card chart-card">
                    <div class="card-title"><i class="fas fa-chart-line me-2"></i>Jobs Posted (Last 7 Days)</div>
                    <div class="chart-container"><canvas id="jobActivityChart"></canvas></div>
                </div>
            </div>
            <div class="col-md-6 mb-3">
                <div class="card chart-card">
                    <div class="card-title"><i class="fas fa-chart-pie me-2"></i>Job Status Breakdown</div>
                    <div class="chart-container"><canvas id="jobStatusChart"></canvas></div>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12 mb-3">
                <div class="card chart-card">
                    <div class="card-title"><i class="fas fa-tags me-2"></i>Jobs by Category</div>
                    <div class="chart-container tall"><canvas id="categoryChart"></canvas></div>
                </div>
            </div>
        </div>

        <!-- POST JOB + MY JOB POSTS -->
        <div class="action-jobs-row">

            <aside class="side-col">
                <div class="post-job-card">
                    <div class="icon-circle"><i class="fas fa-plus"></i></div>
                    <h5>Post New Job</h5>
                    <p>Reach verified workers instantly in your category.</p>
                    <a href="post_job.php" class="btn btn-post">
                        <i class="fas fa-bullhorn me-1"></i> Post a Job
                    </a>
                </div>

                <!-- Needs attention -->
                <div class="side-card">
                    <div class="side-title"><i class="fas fa-bell"></i> Needs your attention</div>
                    <a href="my_jobs.php" class="todo-row">
                        <span class="todo-icon t-blue"><i class="fas fa-user-clock"></i></span>
                        <span class="todo-text">New applicants</span>
                        <span class="todo-num <?= $pending_applicants ? 'hot' : '' ?>"><?= $pending_applicants ?></span>
                    </a>
                    <a href="my_jobs.php#completed" class="todo-row">
                        <span class="todo-icon t-gold"><i class="fas fa-star"></i></span>
                        <span class="todo-text">Workers to rate</span>
                        <span class="todo-num <?= $workers_to_rate ? 'hot' : '' ?>"><?= $workers_to_rate ?></span>
                    </a>
                    <a href="../shared/messaging.php" class="todo-row">
                        <span class="todo-icon t-green"><i class="fas fa-comment-dots"></i></span>
                        <span class="todo-text">Unread messages</span>
                        <span class="todo-num <?= $unread_messages ? 'hot' : '' ?>"><?= $unread_messages ?></span>
                    </a>
                </div>

                <!-- Recent applicants -->
                <div class="side-card">
                    <div class="side-title"><i class="fas fa-user-friends"></i> Recent applicants</div>
                    <?php if (empty($recent_applicants)): ?>
                        <div class="side-empty">No applicants yet. They'll show up here as soon as workers apply.</div>
                    <?php else: ?>
                        <?php foreach ($recent_applicants as $a): ?>
                            <a href="job_details.php?id=<?= (int)$a['job_id'] ?>" class="app-row">
                                <?php if (!empty($a['profile_picture']) && file_exists('../../' . $a['profile_picture'])): ?>
                                    <img src="../../<?= htmlspecialchars($a['profile_picture']) ?>" class="app-avatar" alt="">
                                <?php else: ?>
                                    <span class="app-avatar app-initial"><?= htmlspecialchars(strtoupper(mb_substr(trim($a['worker_name']) ?: '?', 0, 1))) ?></span>
                                <?php endif; ?>
                                <span class="app-text">
                                    <span class="app-name"><?= htmlspecialchars($a['worker_name']) ?></span>
                                    <span class="app-job"><?= htmlspecialchars($a['job_title']) ?></span>
                                </span>
                                <span class="app-side">
                                    <span class="app-dot s-<?= htmlspecialchars($a['status']) ?>" title="<?= ucfirst(htmlspecialchars($a['status'])) ?>"></span>
                                    <span class="app-time"><?= timeAgoShort($a['matched_at']) ?></span>
                                </span>
                            </a>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Quick links -->
                <div class="side-card">
                    <div class="side-title"><i class="fas fa-bolt"></i> Quick links</div>
                    <div class="quick-grid">
                        <a href="my_jobs.php"><i class="fas fa-briefcase"></i>My Jobs</a>
                        <a href="post_job.php"><i class="fas fa-plus-circle"></i>Post Job</a>
                        <a href="../shared/messaging.php"><i class="fas fa-comments"></i>Messages</a>
                        <a href="profile.php"><i class="fas fa-user-cog"></i>Profile</a>
                    </div>
                </div>
            </aside>

            <div>
                <div class="jobs-panel-header">
                    <div class="label">
                        <i class="fas fa-briefcase"></i>
                        My Job Posts
                        <span class="count"><?= $total_jobs ?></span>
                    </div>
                    <?php if ($total_jobs > 0): ?>
                        <a href="my_jobs.php" class="btn-all">
                            View Full List <i class="fas fa-arrow-right ms-1"></i>
                        </a>
                    <?php endif; ?>
                </div>

                <?php if ($total_jobs === 0): ?>
                    <div class="jobs-empty">
                        <i class="fas fa-folder-open"></i>
                        <h6>No job posts yet</h6>
                        <p>Click "Post a Job" to create your first job posting.</p>
                    </div>
                <?php else: ?>

                    <?php foreach ($groups as $key => $group): ?>
                        <?php $count = count($group['jobs']); ?>
                        <div class="mini-section mini-<?= $key ?>">

                            <div class="mini-section-head">
                                <div class="ms-icon"><i class="fas <?= $group['icon'] ?>"></i></div>
                                <h6><?= $group['label'] ?></h6>
                                <span class="ms-count"><?= $count ?></span>
                                <?php if ($count === 0): ?>
                                    <span class="ms-empty">None</span>
                                <?php endif; ?>
                            </div>

                            <?php if ($count === 0): ?>
                                <div class="mini-empty">
                                    <i class="fas <?= $group['icon'] ?>"></i>
                                    No <?= strtolower($group['label']) ?> jobs.
                                </div>
                            <?php else: ?>
                                <div class="pc-grid">
                                    <?php foreach ($group['jobs'] as $j): ?>
                                        <div class="postcard status-<?= htmlspecialchars($j['status']) ?>">

                                            <span class="status-pill">
                                                <?= ucwords(str_replace('_', ' ', $j['status'])) ?>
                                            </span>

                                            <div class="pc-body">
                                                <div class="pc-category"><?= htmlspecialchars($j['category']) ?></div>

                                                <h6 class="pc-title">
                                                    <?= htmlspecialchars($j['title'] ?: 'Untitled Job') ?>
                                                </h6>

                                                <div class="pc-meta">
                                                    <span><i class="fas fa-coins"></i>₱<?= number_format($j['budget'], 2) ?></span>
                                                    <span><i class="fas fa-users"></i><?= (int)$j['required_workers'] ?></span>
                                                    <?php if ($j['applicant_count'] > 0): ?>
                                                        <span class="applicants">
                                                            <i class="fas fa-user-check"></i><?= (int)$j['applicant_count'] ?>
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
                                                <?php else: ?>
                                                    <span class="btn btn-outline-secondary disabled">
                                                        <i class="fas fa-lock"></i>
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
        </div>

    </div>

    <!-- Assistant chat widget (includes/chatbot.php) -->
    <?php chatbotWidget($user); ?>

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        // ===== CHARTS =====
        new Chart(document.getElementById('jobActivityChart'), {
            type: 'line',
            data: {
                labels: <?= json_encode($job_labels) ?>,
                datasets: [{
                    label: 'Jobs Posted',
                    data: <?= json_encode($job_data) ?>,
                    borderColor: '#0f766e',
                    backgroundColor: 'rgba(15, 118, 110,0.12)',
                    tension: 0.3, fill: true, pointRadius: 3,
                    pointBackgroundColor: '#0f766e'
                }]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0, font: { size: 10 } } }, x: { ticks: { font: { size: 10 } } } } }
        });
        new Chart(document.getElementById('jobStatusChart'), {
            type: 'doughnut',
            data: {
                labels: ['Open', 'In Progress', 'Completed', 'Cancelled'],
                datasets: [{ data: <?= json_encode($job_status_counts) ?>, backgroundColor: ['#2dd4bf', '#f6c23e', '#0f766e', '#e74a3b'], borderWidth: 0 }]
            },
            options: { responsive: true, maintainAspectRatio: false,
                plugins: { legend: { position: 'bottom', labels: { font: { size: 10 }, boxWidth: 12 } } }, cutout: '60%' }
        });
        new Chart(document.getElementById('categoryChart'), {
            type: 'bar',
            data: {
                labels: <?= json_encode($category_labels) ?>,
                datasets: [{ label: 'Jobs', data: <?= json_encode($category_data) ?>,
                    backgroundColor: ['#0f766e', '#2dd4bf', '#36b9cc', '#f6c23e', '#e74a3b'], borderRadius: 6, maxBarThickness: 45 }]
            },
            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0, font: { size: 10 } } }, x: { ticks: { font: { size: 10 } } } } }
        });
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>