<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('worker');

$worker_id = $_SESSION['user_id'];
$user = getUser($pdo, $worker_id);
$job_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Fetch job details (any status – access is checked below)
$stmt = $pdo->prepare("
    SELECT j.*, c.name AS category_name,
           u.full_name AS client_name, u.phone AS client_phone, u.profile_picture AS client_picture,
           u.is_verified AS client_verified, u.trust_score AS client_trust, u.created_at AS client_since
    FROM job_requests j
    JOIN service_categories c ON j.category_id = c.id
    JOIN users u ON j.client_id = u.id
    WHERE j.id = ?
");
$stmt->execute([$job_id]);
$job = $job_id ? $stmt->fetch(PDO::FETCH_ASSOC) : false;

// Check if worker has already applied
$application = false;
if ($job) {
    $stmt = $pdo->prepare("SELECT status, matched_at FROM job_matches WHERE job_id = ? AND worker_id = ?");
    $stmt->execute([$job_id, $worker_id]);
    $application = $stmt->fetch(PDO::FETCH_ASSOC);
}
$has_applied = ($application !== false);
$application_status = $has_applied ? $application['status'] : null;
$is_open = $job && $job['status'] === 'open';

// Workers can see open jobs, plus any job they applied to (even after it closes)
$not_found = !$job || (!$is_open && !$has_applied);

// Job offer sent to this worker (SMS + notification) and their answer, if any
$invite_status = null;
if ($job) {
    $stmt = $pdo->prepare("SELECT status FROM job_invites WHERE job_id = ? AND worker_id = ?");
    $stmt->execute([$job_id, $worker_id]);
    $invite_status = $stmt->fetchColumn() ?: null;
}

// Handle Apply action (same as replying YES to the SMS)
if (!$not_found && $_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['apply'])) {
    $r = applyWorkerToJob($pdo, $worker_id, $job_id, 'app');
    if ($r['ok']) {
        $_SESSION['success'] = "Application submitted successfully!";
    } else {
        $_SESSION['error'] = $r['code'] === 'already' ? "You have already applied to this job." : "This job is no longer accepting applications.";
    }
    header("Location: view_job.php?id=$job_id");
    exit;
}

// Handle "Not interested" (same as replying NO to the SMS)
if (!$not_found && $_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['decline'])) {
    $r = declineJobInvite($pdo, $worker_id, $job_id, 'app');
    if ($r['ok']) {
        $_SESSION['success'] = "You declined this job. It won't appear in your available jobs anymore.";
        header("Location: dashboard.php");
        exit;
    }
    $_SESSION['error'] = "You already applied to this job.";
    header("Location: view_job.php?id=$job_id");
    exit;
}

if (!$not_found) {
    $stmt = $pdo->prepare("SELECT COUNT(*) AS applicants, SUM(status IN ('accepted','booked')) AS hired FROM job_matches WHERE job_id = ?");
    $stmt->execute([$job_id]);
    $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    $applicants = (int)$stats['applicants'];
    $hired = (int)$stats['hired'];
    $slots_left = max(0, (int)$job['required_workers'] - $hired);
    $is_accepted = in_array($application_status, ['accepted', 'booked'], true);
}

function timeAgo($datetime) {
    $diff = time() - strtotime($datetime);
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . ' min ago';
    if ($diff < 86400) return floor($diff / 3600) . ' hr ago';
    if ($diff < 604800) return floor($diff / 86400) . ' day' . (floor($diff / 86400) > 1 ? 's' : '') . ' ago';
    return date('M d, Y', strtotime($datetime));
}

$job_status_labels = [
    'open'        => ['Open',        'open'],
    'in_progress' => ['In Progress', 'progress'],
    'completed'   => ['Completed',   'completed'],
    'cancelled'   => ['Cancelled',   'cancelled'],
];
$app_status_meta = [
    'pending'  => ['Application Pending', 'fa-hourglass-half', 'pending',  'The client is reviewing applicants. You\'ll get a notification when they decide.'],
    'accepted' => ['You\'re Accepted!',   'fa-handshake',      'accepted', 'The client accepted your application. Message them to confirm the details.'],
    'booked'   => ['You\'re Booked!',     'fa-calendar-check', 'booked',   'This job is booked. Be there on the scheduled date and time.'],
    'declined' => ['Not Selected',        'fa-times-circle',   'declined', 'The client chose other workers for this job. Keep applying – more jobs are waiting.'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $not_found ? 'Job Not Found' : htmlspecialchars($job['title']) ?> – TrabaHanap</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --brand: #0f766e; --brand-dark: #115e59; --brand-soft: #e6f4f1;
            --ink: #1a1a2e; --muted: #6c757d; --line: #e9ecef;
        }
        body { background: var(--th-bg); font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; color: var(--ink); }
        .page { max-width: 1100px; }
        .panel { background: var(--th-surface); border-radius: 6px; box-shadow: 0 4px 16px rgba(0,0,0,0.05); padding: 24px 26px; }
        .panel + .panel { margin-top: 18px; }
        .panel-title { font-size: 13px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.8px; color: var(--muted); margin-bottom: 14px; }

        /* Hero */
        .hero { background: linear-gradient(135deg, #0f766e, #2dd4bf); color: white; border-radius: 6px; padding: 30px; position: relative; overflow: hidden; }
        .hero::after { content: ''; position: absolute; right: -50px; bottom: -70px; width: 240px; height: 240px; border-radius: 50%; background: rgba(255,255,255,0.08); }
        .hero .chip { background: rgba(255,255,255,0.2); padding: 4px 14px; border-radius: 6px; font-size: 13px; font-weight: 600; }
        .hero h2 { font-weight: 700; margin: 14px 0 6px; }
        .hero .sub { opacity: 0.9; font-size: 14px; }
        .hero .budget-box { background: var(--th-surface); color: var(--ink); border-radius: 6px; padding: 14px 22px; text-align: right; position: relative; z-index: 1; }
        .hero .budget-box .amount { font-size: 28px; font-weight: 800; color: var(--brand-dark); line-height: 1.1; }
        .hero .budget-box .lbl { font-size: 12px; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; }
        .job-status { font-size: 12px; font-weight: 700; padding: 4px 12px; border-radius: 6px; background: var(--th-surface); }
        .job-status.open { color: var(--brand-dark); }
        .job-status.progress { color: #0d6efd; }
        .job-status.completed { color: #6f42c1; }
        .job-status.cancelled { color: #dc3545; }

        /* Facts */
        .facts { display: grid; grid-template-columns: repeat(2, 1fr); gap: 14px; }
        .fact { display: flex; gap: 12px; align-items: flex-start; background: var(--th-surface-2); border-radius: 6px; padding: 14px 16px; }
        .fact .ico { width: 40px; height: 40px; border-radius: 6px; background: var(--brand-soft); color: var(--brand); display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .fact .k { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px; color: var(--muted); }
        .fact .v { font-weight: 600; font-size: 15px; word-break: break-word; }
        .fact.full { grid-column: 1 / -1; }
        .description { font-size: 15px; line-height: 1.7; color: var(--th-text); white-space: pre-line; }

        /* Sidebar */
        .sticky-side { position: sticky; top: 20px; }
        .apply-panel { text-align: center; }
        .apply-panel .big-ico { width: 64px; height: 64px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 26px; margin: 0 auto 12px; }
        .apply-panel h5 { font-weight: 700; margin-bottom: 6px; }
        .apply-panel p { font-size: 14px; color: var(--muted); }
        .state-open .big-ico { background: var(--brand-soft); color: var(--brand); }
        .state-pending .big-ico { background: #fff6e6; color: #f0ad4e; }
        .state-accepted .big-ico, .state-booked .big-ico { background: var(--brand-soft); color: var(--brand); }
        .state-declined .big-ico, .state-closed .big-ico { background: #fdecee; color: #dc3545; }
        .btn-apply { background: var(--brand); color: white; border: none; border-radius: 6px; padding: 12px; font-weight: 700; font-size: 16px; width: 100%; }
        .btn-apply:hover { background: var(--brand-dark); color: white; }
        .btn-soft { background: var(--brand-soft); color: var(--brand-dark); border: none; border-radius: 6px; padding: 10px; font-weight: 600; width: 100%; }
        .btn-soft:hover { background: var(--th-brand-soft); color: var(--brand-dark); }

        .slots { display: flex; justify-content: space-around; border-top: 1px solid var(--line); margin-top: 18px; padding-top: 16px; }
        .slots .n { font-size: 20px; font-weight: 700; }
        .slots .l { font-size: 11px; color: var(--muted); font-weight: 600; text-transform: uppercase; }

        .client-row { display: flex; align-items: center; gap: 14px; }
        .client-row img, .client-row .initial { width: 56px; height: 56px; border-radius: 50%; object-fit: cover; flex-shrink: 0; }
        .client-row .initial { background: var(--brand); color: white; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 22px; }
        .client-row .name { font-weight: 700; font-size: 16px; }
        .verified { color: var(--brand); font-size: 12px; font-weight: 600; }
        .unverified { color: var(--muted); font-size: 12px; font-weight: 600; }
        .stars { color: #f6c23e; font-size: 13px; }
        .client-info { list-style: none; padding: 0; margin: 16px 0 0; font-size: 14px; }
        .client-info li { display: flex; justify-content: space-between; padding: 8px 0; border-top: 1px solid var(--line); }
        .client-info li span:first-child { color: var(--muted); }
        .locked { font-size: 12px; color: var(--muted); }

        .not-found { text-align: center; padding: 60px 20px; }
        .not-found i { font-size: 56px; color: #cfd8dc; margin-bottom: 14px; }

        @media (max-width: 768px) {
            .hero { padding: 22px; }
            .hero .budget-box { text-align: left; }
            .facts { grid-template-columns: 1fr; }
            .sticky-side { position: static; }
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
        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i><?= $_SESSION['success']; unset($_SESSION['success']); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-danger alert-dismissible fade show"><i class="fas fa-exclamation-circle me-2"></i><?= $_SESSION['error']; unset($_SESSION['error']); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
        <?php endif; ?>

        <?php if ($not_found): ?>
            <div class="panel not-found">
                <i class="fas fa-briefcase"></i>
                <h4 class="fw-bold">Job not available</h4>
                <p class="text-muted">This job doesn't exist or is no longer accepting applications.</p>
                <a href="dashboard.php" class="btn btn-apply" style="width:auto; padding:10px 28px;"><i class="fas fa-search me-1"></i> Browse Open Jobs</a>
            </div>
        <?php else:
            [$status_label, $status_class] = $job_status_labels[$job['status']] ?? ['Unknown', 'open'];
        ?>
            <!-- Hero -->
            <div class="hero">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
                    <div style="position:relative; z-index:1; max-width: 680px;">
                        <span class="chip"><i class="fas fa-tag me-1"></i><?= htmlspecialchars($job['category_name']) ?></span>
                        <span class="job-status <?= $status_class ?> ms-1"><?= $status_label ?></span>
                        <h2><?= htmlspecialchars($job['title']) ?></h2>
                        <div class="sub"><i class="far fa-clock me-1"></i> Posted <?= timeAgo($job['created_at']) ?> · <i class="fas fa-map-marker-alt ms-1 me-1"></i><?= htmlspecialchars(mb_strimwidth($job['address'], 0, 60, '…')) ?></div>
                    </div>
                    <div class="budget-box">
                        <div class="lbl">Budget</div>
                        <div class="amount">₱<?= number_format((float)$job['budget'], 2) ?></div>
                    </div>
                </div>
            </div>

            <div class="row g-4 mt-1">
                <!-- Main column -->
                <div class="col-lg-8">
                    <div class="panel">
                        <div class="panel-title">Job Details</div>
                        <div class="facts">
                            <div class="fact">
                                <span class="ico"><i class="fas fa-calendar-alt"></i></span>
                                <div><div class="k">Preferred Date</div><div class="v"><?= $job['preferred_date'] ? date('l, M d, Y', strtotime($job['preferred_date'])) : 'Flexible' ?></div></div>
                            </div>
                            <div class="fact">
                                <span class="ico"><i class="fas fa-clock"></i></span>
                                <div><div class="k">Preferred Time</div><div class="v"><?= $job['preferred_time'] ? date('h:i A', strtotime($job['preferred_time'])) : 'Flexible' ?></div></div>
                            </div>
                            <div class="fact">
                                <span class="ico"><i class="fas fa-hourglass-half"></i></span>
                                <div><div class="k">Estimated Duration</div><div class="v"><?= $job['estimated_days'] ? rtrim(rtrim($job['estimated_days'], '0'), '.') . ((float)$job['estimated_days'] == 1 ? ' day' : ' days') : 'Not specified' ?></div></div>
                            </div>
                            <div class="fact">
                                <span class="ico"><i class="fas fa-users"></i></span>
                                <div><div class="k">Workers Needed</div><div class="v"><?= (int)$job['required_workers'] ?></div></div>
                            </div>
                            <div class="fact full">
                                <span class="ico"><i class="fas fa-map-marker-alt"></i></span>
                                <div>
                                    <div class="k">Location</div>
                                    <div class="v"><?= htmlspecialchars($job['address']) ?></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="panel">
                        <div class="panel-title">Description</div>
                        <div class="description"><?= htmlspecialchars($job['description']) ?></div>
                    </div>
                </div>

                <!-- Sidebar -->
                <div class="col-lg-4">
                    <div class="sticky-side">
                        <!-- Apply / status -->
                        <?php if ($has_applied):
                            [$s_title, $s_icon, $s_class, $s_text] = $app_status_meta[$application_status] ?? $app_status_meta['pending']; ?>
                            <div class="panel apply-panel state-<?= $s_class ?>">
                                <div class="big-ico"><i class="fas <?= $s_icon ?>"></i></div>
                                <h5><?= $s_title ?></h5>
                                <p><?= $s_text ?></p>
                                <div class="small text-muted mb-3">Applied <?= timeAgo($application['matched_at']) ?></div>
                                <?php if ($is_accepted): ?>
                                    <a href="../shared/messaging.php?with=<?= (int)$job['client_id'] ?>" class="btn btn-apply mb-2"><i class="fas fa-comment me-2"></i>Message Client</a>
                                <?php endif; ?>
                                <a href="job_requests.php" class="btn btn-soft"><i class="fas fa-briefcase me-2"></i>My Applications</a>
                                <div class="slots">
                                    <div><div class="n"><?= $applicants ?></div><div class="l">Applicants</div></div>
                                    <div><div class="n"><?= $slots_left ?></div><div class="l">Slots Left</div></div>
                                </div>
                            </div>
                        <?php elseif ($is_open): ?>
                            <div class="panel apply-panel state-open">
                                <div class="big-ico"><i class="fas fa-paper-plane"></i></div>
                                <h5>Interested in this job?</h5>
                                <?php if ($invite_status === 'declined'): ?>
                                    <p>You declined this job earlier. You can still apply if you changed your mind.</p>
                                <?php else: ?>
                                    <p>Apply now and the client will be notified right away.</p>
                                <?php endif; ?>
                                <form method="POST">
                                    <button type="submit" name="apply" class="btn btn-apply" onclick="return confirm('Apply to this job?')"><i class="fas fa-check me-2"></i>Apply Now</button>
                                    <?php if ($invite_status !== 'declined'): ?>
                                        <button type="submit" name="decline" class="btn btn-link btn-sm text-muted d-block mx-auto mt-2" onclick="return confirm('Decline this job? It will be hidden from your available jobs.')"><i class="fas fa-times me-1"></i>Not interested</button>
                                    <?php endif; ?>
                                </form>
                                <?php if ($invite_status === 'sent'): ?>
                                    <p class="small text-muted mt-2 mb-0"><i class="fas fa-sms me-1"></i>We also texted you this job. You can reply <strong>YES <?= (int)$job_id ?></strong> or <strong>NO <?= (int)$job_id ?></strong>.</p>
                                <?php endif; ?>
                                <div class="slots">
                                    <div><div class="n"><?= $applicants ?></div><div class="l">Applicants</div></div>
                                    <div><div class="n"><?= $slots_left ?></div><div class="l">Slots Left</div></div>
                                </div>
                            </div>
                        <?php endif; ?>

                        <!-- Client -->
                        <div class="panel">
                            <div class="panel-title">About the Client</div>
                            <div class="client-row">
                                <?php if (!empty($job['client_picture'])): ?>
                                    <img src="../../<?= htmlspecialchars($job['client_picture']) ?>" alt="">
                                <?php else: ?>
                                    <span class="initial"><?= htmlspecialchars(mb_strtoupper(mb_substr($job['client_name'] ?? '?', 0, 1))) ?></span>
                                <?php endif; ?>
                                <div>
                                    <div class="name"><?= htmlspecialchars($job['client_name']) ?></div>
                                    <?php if ($job['client_verified']): ?>
                                        <div class="verified"><i class="fas fa-check-circle me-1"></i>Verified client</div>
                                    <?php else: ?>
                                        <div class="unverified"><i class="fas fa-user me-1"></i>Not yet verified</div>
                                    <?php endif; ?>
                                    <div class="stars">
                                        <?php $score = (float)$job['client_trust']; for ($i = 1; $i <= 5; $i++): ?>
                                            <i class="<?= $score >= $i ? 'fas fa-star' : ($score >= $i - 0.5 ? 'fas fa-star-half-alt' : 'far fa-star') ?>"></i>
                                        <?php endfor; ?>
                                        <span class="text-muted ms-1"><?= $score > 0 ? number_format($score, 1) : 'No ratings' ?></span>
                                    </div>
                                </div>
                            </div>
                            <ul class="client-info">
                                <li><span>Member since</span><span><?= date('M Y', strtotime($job['client_since'])) ?></span></li>
                                <li>
                                    <span>Phone</span>
                                    <?php if ($is_accepted && !empty($job['client_phone'])): ?>
                                        <a href="tel:<?= htmlspecialchars($job['client_phone']) ?>" class="fw-semibold text-success text-decoration-none"><?= htmlspecialchars($job['client_phone']) ?></a>
                                    <?php else: ?>
                                        <span class="locked"><i class="fas fa-lock me-1"></i>Shown once accepted</span>
                                    <?php endif; ?>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
