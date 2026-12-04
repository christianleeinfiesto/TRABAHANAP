<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('worker');

$uid  = $_SESSION['user_id'];
$user = getUser($pdo, $uid);

// =============================================
// HANDLE SUBMIT RATING (worker rates a client)
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['submit_rating'])) {
    $job_id = (int)($_POST['job_id'] ?? 0);
    $rating = (int)($_POST['rating'] ?? 0);
    $review = trim($_POST['review'] ?? '');

    // The worker must have been accepted/booked on this job; the client comes from the job itself
    $s = $pdo->prepare("
        SELECT j.client_id, j.title
        FROM job_matches jm
        JOIN job_requests j ON j.id = jm.job_id
        WHERE jm.job_id = ? AND jm.worker_id = ? AND jm.status IN ('accepted', 'booked')
          AND j.status = 'completed'
        LIMIT 1
    ");
    $s->execute([$job_id, $uid]);
    $job = $s->fetch(PDO::FETCH_ASSOC);

    if (!$job) {
        $_SESSION['error'] = "You can rate a client only after a job you worked on is completed.";
    } elseif ($rating < 1 || $rating > 5) {
        $_SESSION['error'] = "Please choose a rating from 1 to 5 stars.";
    } elseif (mb_strlen($review) > 1000) {
        $_SESSION['error'] = "Your review can be at most 1000 characters.";
    } else {
        $client_id = (int)$job['client_id'];

        // Already rated this client for this job?
        $s = $pdo->prepare("
            SELECT 1 FROM ratings r JOIN bookings b ON r.booking_id = b.id
            WHERE r.reviewer_id = ? AND r.reviewee_id = ? AND b.job_id = ? LIMIT 1
        ");
        $s->execute([$uid, $client_id, $job_id]);

        if ($s->fetchColumn()) {
            $_SESSION['error'] = "You have already rated this client for this job.";
        } else {
            // Use this job's booking for the worker, creating one if it doesn't exist yet
            $s = $pdo->prepare("SELECT id FROM bookings WHERE job_id = ? AND worker_id = ? AND client_id = ? LIMIT 1");
            $s->execute([$job_id, $uid, $client_id]);
            $booking_id = $s->fetchColumn();
            if (!$booking_id) {
                $pdo->prepare("INSERT INTO bookings (job_id, worker_id, client_id, status) VALUES (?, ?, ?, 'confirmed')")
                    ->execute([$job_id, $uid, $client_id]);
                $booking_id = $pdo->lastInsertId();
            }

            $pdo->prepare("INSERT INTO ratings (booking_id, reviewer_id, reviewee_id, rating, review, created_at) VALUES (?, ?, ?, ?, ?, NOW())")
                ->execute([$booking_id, $uid, $client_id, $rating, $review]);

            updateTrustScore($pdo, $client_id);
            notifyUser($pdo, $client_id, 'system', 'New Rating Received', "A worker gave you a {$rating}-star rating for \"{$job['title']}\".",
                'modules/client/profile.php');

            $_SESSION['success'] = "Thank you! Your rating has been submitted.";
        }
    }
    // Ratings are submitted from the "Done" tab of My Applications
    header("Location: " . (($_POST['return'] ?? '') === 'applications' ? 'job_requests.php?status=done' : 'reviews.php'));
    exit;
}

// =============================================
// 1. CLIENTS TO RATE (jobs where this worker was accepted/booked)
// =============================================
$stmt = $pdo->prepare("
    SELECT
        jm.id AS match_id,
        jm.status AS match_status,
        j.id AS job_id,
        j.title AS job_title,
        j.status AS job_status,
        u.id AS client_id,
        u.full_name AS client_name,
        u.profile_picture AS client_picture,
        u.trust_score AS client_trust,
        EXISTS (
            SELECT 1 FROM ratings r JOIN bookings b ON r.booking_id = b.id
            WHERE r.reviewer_id = ? AND r.reviewee_id = u.id AND b.job_id = j.id
        ) AS already_rated
    FROM job_matches jm
    JOIN job_requests j ON jm.job_id = j.id
    JOIN users u ON j.client_id = u.id
    WHERE jm.worker_id = ? AND jm.status IN ('accepted', 'booked')
      AND j.status = 'completed'
    ORDER BY jm.matched_at DESC
");
$stmt->execute([$uid, $uid]);
$to_rate = [];
$already_rated = [];
foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    if ($row['already_rated']) $already_rated[] = $row; else $to_rate[] = $row;
}

// =============================================
// 2. REVIEWS RECEIVED (clients rating this worker)
// =============================================
$stmt = $pdo->prepare("
    SELECT r.*, u.full_name AS reviewer_name, u.profile_picture AS reviewer_picture, j.title AS job_title
    FROM ratings r
    JOIN users u ON r.reviewer_id = u.id
    LEFT JOIN bookings b ON r.booking_id = b.id
    LEFT JOIN job_requests j ON b.job_id = j.id
    WHERE r.reviewee_id = ?
    ORDER BY r.created_at DESC
");
$stmt->execute([$uid]);
$reviews_received = $stmt->fetchAll(PDO::FETCH_ASSOC);

// =============================================
// 3. REVIEWS GIVEN (this worker rating clients)
// =============================================
$stmt = $pdo->prepare("
    SELECT r.*, u.full_name AS reviewee_name, u.profile_picture AS reviewee_picture, j.title AS job_title
    FROM ratings r
    JOIN users u ON r.reviewee_id = u.id
    LEFT JOIN bookings b ON r.booking_id = b.id
    LEFT JOIN job_requests j ON b.job_id = j.id
    WHERE r.reviewer_id = ?
    ORDER BY r.created_at DESC
");
$stmt->execute([$uid]);
$reviews_given = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Summary of reviews received
$total_received = count($reviews_received);
$star_counts = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
$avg_rating = 0;
if ($total_received > 0) {
    foreach ($reviews_received as $r) {
        $star_counts[max(1, min(5, (int)$r['rating']))]++;
    }
    $avg_rating = array_sum(array_column($reviews_received, 'rating')) / $total_received;
}

/** Avatar: photo if it exists, otherwise a coloured initial. */
function reviewAvatar($picture, $name, $size = 56) {
    $style = "width:{$size}px;height:{$size}px;";
    if (!empty($picture) && file_exists('../../' . $picture)) {
        return '<img src="../../' . htmlspecialchars($picture) . '" class="rv-avatar" style="' . $style . '" alt="">';
    }
    $initial = mb_strtoupper(mb_substr(trim($name ?? '') ?: '?', 0, 1));
    $hue = abs(crc32($name ?? '')) % 360;
    return '<div class="rv-avatar rv-avatar-initial" style="' . $style . 'font-size:' . round($size * 0.4) . 'px;--hue:' . $hue . ';">'
        . htmlspecialchars($initial) . '</div>';
}

/** Five read-only stars. */
function reviewStars($rating, $size = 15) {
    $html = '<span class="rv-stars" aria-label="' . (int)$rating . ' out of 5 stars">';
    for ($i = 1; $i <= 5; $i++) {
        $html .= '<i class="fas fa-star' . ($i <= $rating ? ' on' : '') . '" style="font-size:' . $size . 'px"></i>';
    }
    return $html . '</span>';
}

/** One review card (used for received and given). */
function reviewCard($name, $picture, $role_label, $role_icon, $r, $idx) {
    ob_start(); ?>
    <div class="rv-card" style="animation-delay: <?= min($idx, 8) * 50 ?>ms">
        <div class="d-flex align-items-start gap-3">
            <?= reviewAvatar($picture, $name, 52) ?>
            <div class="flex-grow-1 min-w-0">
                <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                    <div>
                        <h6 class="rv-name"><?= htmlspecialchars($name) ?></h6>
                        <div class="rv-meta"><i class="fas <?= $role_icon ?> me-1"></i> <?= $role_label ?><?php if (!empty($r['job_title'])): ?> · <?= htmlspecialchars($r['job_title']) ?><?php endif; ?></div>
                    </div>
                    <div class="text-end">
                        <?= reviewStars((int)$r['rating']) ?>
                        <div class="rv-meta"><?= date('M d, Y', strtotime($r['created_at'])) ?></div>
                    </div>
                </div>
                <?php if (!empty($r['review'])): ?>
                    <div class="rv-quote"><?= nl2br(htmlspecialchars($r['review'])) ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php return ob_get_clean();
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Rate Clients – TrabaHanap</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --rv-gold: #f5b301; --rv-gold-soft: rgba(245, 179, 1, 0.12); --rv-green: #0f766e; }
        body { background: var(--th-bg); }

        /* Hero */
        .rv-hero {
            position: relative; overflow: hidden;
            border-radius: 6px; padding: 28px 30px; color: #fff;
            background: linear-gradient(135deg, #115e59 0%, #0f766e 60%, #2dd4bf 100%);
            box-shadow: 0 10px 30px rgba(15, 118, 110, 0.22);
        }
        .rv-hero::after {
            content: "\f005"; font-family: "Font Awesome 6 Free"; font-weight: 900;
            position: absolute; right: -20px; top: -40px; font-size: 200px;
            color: rgba(255, 255, 255, 0.08); transform: rotate(-12deg); pointer-events: none;
        }
        .rv-hero h2 { font-weight: 800; margin: 0; font-size: 1.7rem; position: relative; }
        .rv-hero p { margin: 4px 0 0; opacity: 0.9; position: relative; }
        .rv-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-top: 22px; position: relative; z-index: 1; }
        .rv-stat { background: rgba(255,255,255,0.14); border: 1px solid rgba(255,255,255,0.2); border-radius: 6px; padding: 12px 16px; }
        .rv-stat .num { font-size: 1.6rem; font-weight: 800; line-height: 1.1; }
        .rv-stat .num small { font-size: 0.9rem; font-weight: 600; opacity: 0.85; }
        .rv-stat .lbl { font-size: 0.8rem; opacity: 0.9; }
        @media (max-width: 576px) {
            .rv-hero { padding: 22px 18px; }
            .rv-stat { padding: 10px; }
            .rv-stat .num { font-size: 1.25rem; }
        }

        /* Pill tabs */
        .rv-tabs {
            display: inline-flex; flex-wrap: wrap; gap: 6px; padding: 6px;
            border-radius: 6px; background: var(--th-surface); border: 1px solid var(--th-border);
            margin: 22px 0 18px;
        }
        .rv-tabs .nav-link { border: 0; border-radius: 6px; padding: 8px 18px; font-weight: 600; font-size: 0.92rem; color: var(--th-text-2); background: transparent; }
        .rv-tabs .nav-link:hover { background: var(--th-surface-3); color: var(--th-text); }
        .rv-tabs .nav-link.active { background: var(--rv-green); color: #fff; box-shadow: 0 3px 10px rgba(15, 118, 110,0.3); }
        .rv-tabs .count { display: inline-block; min-width: 22px; padding: 1px 7px; margin-left: 6px; border-radius: 6px; font-size: 0.75rem; background: var(--th-surface-3); color: var(--th-text-2); }
        .rv-tabs .nav-link.active .count { background: rgba(255,255,255,0.25); color: #fff; }
        .rv-tabs .count.alert-count { background: #dc3545; color: #fff; }

        /* Cards */
        .rv-card {
            background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 6px;
            padding: 20px; margin-bottom: 14px;
            transition: transform 0.18s ease, box-shadow 0.18s ease;
            animation: rvIn 0.35s ease both;
        }
        .rv-card:hover { transform: translateY(-2px); box-shadow: 0 10px 24px rgba(0,0,0,0.07); }
        .rv-card.to-rate { border-top: 4px solid var(--rv-green); }
        .rv-card.rated { padding: 14px 18px; }
        .rv-card.rated:hover { transform: none; }
        @keyframes rvIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        @media (prefers-reduced-motion: reduce) { .rv-card { animation: none; transition: none; } .rv-card:hover { transform: none; } }

        .rv-avatar { border-radius: 50%; object-fit: cover; flex-shrink: 0; border: 3px solid var(--th-surface); box-shadow: 0 0 0 2px var(--th-border); }
        .rv-avatar-initial { display: flex; align-items: center; justify-content: center; font-weight: 700; color: hsl(var(--hue), 55%, 32%); background: hsl(var(--hue), 70%, 90%); }
        html[data-bs-theme="dark"] .rv-avatar-initial { color: hsl(var(--hue), 70%, 82%); background: hsl(var(--hue), 35%, 24%); }

        .rv-name { font-weight: 700; margin: 0; color: var(--th-text); }
        .rv-meta { font-size: 0.85rem; color: var(--th-muted); }
        .rv-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }
        .rv-chip { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 6px; font-size: 0.8rem; background: var(--th-surface-2); border: 1px solid var(--th-border); color: var(--th-text-2); }
        .rv-chip i { color: var(--th-muted); }
        .rv-chip.gold { background: var(--rv-gold-soft); border-color: transparent; }
        .rv-chip.gold i { color: var(--rv-gold); }

        .rv-status { padding: 4px 12px; border-radius: 6px; font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.03em; background: rgba(15, 118, 110,0.14); color: #115e59; }
        html[data-bs-theme="dark"] .rv-status { color: #5eead4; }

        .rv-stars i { color: var(--th-border); margin-right: 1px; }
        .rv-stars i.on { color: var(--rv-gold); }
        .rv-quote {
            position: relative; margin-top: 12px; padding: 12px 16px 12px 40px; border-radius: 6px;
            background: var(--rv-gold-soft); color: var(--th-text-2); font-style: italic;
        }
        .rv-quote::before {
            content: "\f10d"; font-family: "Font Awesome 6 Free"; font-weight: 900; font-style: normal;
            position: absolute; left: 14px; top: 12px; color: var(--rv-gold); font-size: 14px;
        }

        /* Rating form */
        .rv-form { margin-top: 16px; padding: 16px; border-radius: 6px; background: var(--th-surface-2); border: 1px dashed var(--th-border); }
        .star-rating-input { display: inline-flex; gap: 4px; flex-direction: row-reverse; }
        .star-rating-input input { position: absolute; opacity: 0; pointer-events: none; }
        .star-rating-input label { font-size: 30px; color: var(--th-border); cursor: pointer; transition: color 0.12s ease, transform 0.12s ease; line-height: 1; }
        .star-rating-input label:hover { transform: scale(1.15); }
        .star-rating-input input:checked ~ label,
        .star-rating-input label:hover,
        .star-rating-input label:hover ~ label { color: var(--rv-gold); }
        .star-rating-input input:focus-visible + label { outline: 2px solid var(--rv-gold); outline-offset: 2px; border-radius: 4px; }
        .rv-hint { font-size: 0.85rem; font-weight: 600; color: var(--th-muted); min-width: 80px; }
        .rv-hint.set { color: var(--rv-gold); }

        /* Summary */
        .rv-summary { background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 6px; padding: 24px; margin-bottom: 18px; }
        .rv-big { font-size: 3.4rem; font-weight: 800; line-height: 1; color: var(--th-text); }
        .rv-bar { height: 8px; border-radius: 8px; background: var(--th-surface-3); overflow: hidden; }
        .rv-bar > span { display: block; height: 100%; border-radius: 8px; background: linear-gradient(90deg, #f5b301, #ffcf40); }

        /* Empty state */
        .rv-empty { text-align: center; padding: 48px 20px; background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 6px; }
        .rv-empty .icon { width: 84px; height: 84px; margin: 0 auto 14px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 34px; background: var(--th-brand-soft); color: var(--rv-green); }

        .rv-section-title { font-size: 0.8rem; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: var(--th-muted); margin: 26px 0 12px; }
    </style>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=5"></script>
</head>
<body>
    <div class="container mt-3 mb-5">
        <a href="dashboard.php" class="btn btn-outline-secondary btn-sm mb-3">
            <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
        </a>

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
        <div class="rv-hero">
            <h2><i class="fas fa-star me-2" style="color:#ffd84d"></i>Rate Your Clients</h2>
            <p>Share how it was to work with your clients, and see what they say about you.</p>
            <div class="rv-stats">
                <div class="rv-stat">
                    <div class="num"><?= count($to_rate) ?></div>
                    <div class="lbl">Clients to rate</div>
                </div>
                <div class="rv-stat">
                    <div class="num"><?= $total_received ? number_format($avg_rating, 1) : '–' ?> <small><i class="fas fa-star" style="color:#ffd84d"></i></small></div>
                    <div class="lbl">Your rating (<?= $total_received ?>)</div>
                </div>
                <div class="rv-stat">
                    <div class="num"><?= count($reviews_given) ?></div>
                    <div class="lbl">Reviews you gave</div>
                </div>
            </div>
        </div>

        <!-- Tabs -->
        <ul class="nav rv-tabs" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#toRate" type="button" role="tab">
                    <i class="fas fa-user-check me-1"></i> To Rate
                    <span class="count <?= count($to_rate) > 0 ? 'alert-count' : '' ?>"><?= count($to_rate) ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#received" type="button" role="tab">
                    <i class="fas fa-inbox me-1"></i> Received <span class="count"><?= $total_received ?></span>
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link" data-bs-toggle="tab" data-bs-target="#given" type="button" role="tab">
                    <i class="fas fa-paper-plane me-1"></i> Given <span class="count"><?= count($reviews_given) ?></span>
                </button>
            </li>
        </ul>

        <div class="tab-content">

            <!-- TAB 1: CLIENTS TO RATE -->
            <div class="tab-pane fade show active" id="toRate" role="tabpanel">
                <?php if (empty($to_rate)): ?>
                    <div class="rv-empty">
                        <div class="icon"><i class="fas fa-user-check"></i></div>
                        <h5 class="fw-bold">You're all caught up</h5>
                        <p class="text-muted mb-3">Once a job you worked on is marked as completed, the client will appear here for you to rate.</p>
                        <a href="job_requests.php" class="btn btn-success"><i class="fas fa-briefcase me-1"></i> View My Applications</a>
                    </div>
                <?php else: ?>
                    <?php foreach ($to_rate as $idx => $c): ?>
                        <div class="rv-card to-rate" style="animation-delay: <?= min($idx, 8) * 50 ?>ms">
                            <div class="d-flex align-items-start gap-3">
                                <?= reviewAvatar($c['client_picture'], $c['client_name'], 58) ?>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                                        <div>
                                            <h5 class="rv-name"><?= htmlspecialchars($c['client_name']) ?></h5>
                                            <div class="rv-meta"><i class="fas fa-briefcase me-1"></i><?= htmlspecialchars($c['job_title']) ?></div>
                                        </div>
                                        <span class="rv-status"><?= ucwords(str_replace('_', ' ', htmlspecialchars($c['job_status']))) ?></span>
                                    </div>
                                    <div class="rv-chips">
                                        <span class="rv-chip"><i class="fas fa-user"></i> Client</span>
                                        <span class="rv-chip gold"><i class="fas fa-shield-alt"></i> Trust <?= number_format((float)$c['client_trust'], 2) ?></span>
                                    </div>
                                </div>
                            </div>

                            <form method="POST" class="rv-form">
                                <input type="hidden" name="job_id" value="<?= (int)$c['job_id'] ?>">
                                <div class="d-flex align-items-center flex-wrap gap-3 mb-2">
                                    <span class="fw-semibold">How was working with <?= htmlspecialchars(explode(' ', trim($c['client_name']))[0]) ?>?</span>
                                    <div class="star-rating-input">
                                        <?php for ($s = 5; $s >= 1; $s--): ?>
                                            <input type="radio" id="star<?= $s ?>_<?= $c['match_id'] ?>" name="rating" value="<?= $s ?>" <?= $s === 5 ? 'required' : '' ?>>
                                            <label for="star<?= $s ?>_<?= $c['match_id'] ?>" title="<?= $s ?> star<?= $s > 1 ? 's' : '' ?>"><i class="fas fa-star"></i></label>
                                        <?php endfor; ?>
                                    </div>
                                    <span class="rv-hint">Tap a star</span>
                                </div>
                                <textarea name="review" class="form-control mb-2" rows="2" maxlength="1000"
                                    placeholder="Was the client clear, fair, and on time with payment? (optional)"></textarea>
                                <div class="text-end">
                                    <button type="submit" name="submit_rating" class="btn btn-success">
                                        <i class="fas fa-paper-plane me-1"></i> Submit Rating
                                    </button>
                                </div>
                            </form>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <?php if (!empty($already_rated)): ?>
                    <div class="rv-section-title"><i class="fas fa-check-circle me-1"></i> Already rated (<?= count($already_rated) ?>)</div>
                    <?php foreach ($already_rated as $c): ?>
                        <div class="rv-card rated">
                            <div class="d-flex align-items-center gap-3">
                                <?= reviewAvatar($c['client_picture'], $c['client_name'], 44) ?>
                                <div class="flex-grow-1 min-w-0">
                                    <div class="rv-name"><?= htmlspecialchars($c['client_name']) ?></div>
                                    <div class="rv-meta text-truncate"><?= htmlspecialchars($c['job_title']) ?></div>
                                </div>
                                <span class="rv-status"><i class="fas fa-check me-1"></i> Rated</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- TAB 2: REVIEWS RECEIVED -->
            <div class="tab-pane fade" id="received" role="tabpanel">
                <?php if ($total_received === 0): ?>
                    <div class="rv-empty">
                        <div class="icon"><i class="fas fa-star"></i></div>
                        <h5 class="fw-bold">No reviews yet</h5>
                        <p class="text-muted mb-0">When clients rate your work, their feedback will appear here.</p>
                    </div>
                <?php else: ?>
                    <div class="rv-summary">
                        <div class="row align-items-center g-4">
                            <div class="col-md-4 text-center">
                                <div class="rv-big"><?= number_format($avg_rating, 1) ?></div>
                                <div class="my-2"><?= reviewStars(round($avg_rating), 20) ?></div>
                                <div class="rv-meta"><?= $total_received ?> review<?= $total_received != 1 ? 's' : '' ?></div>
                            </div>
                            <div class="col-md-8">
                                <?php for ($star = 5; $star >= 1; $star--): ?>
                                    <?php $pct = $star_counts[$star] / $total_received * 100; ?>
                                    <div class="d-flex align-items-center gap-2 mb-2">
                                        <span class="rv-meta" style="min-width: 34px;"><?= $star ?> <i class="fas fa-star" style="font-size:11px;color:var(--rv-gold)"></i></span>
                                        <div class="rv-bar flex-grow-1"><span style="width: <?= round($pct, 1) ?>%;"></span></div>
                                        <span class="rv-meta" style="min-width: 28px; text-align: right;"><?= $star_counts[$star] ?></span>
                                    </div>
                                <?php endfor; ?>
                            </div>
                        </div>
                    </div>
                    <?php foreach ($reviews_received as $idx => $r): ?>
                        <?= reviewCard($r['reviewer_name'], $r['reviewer_picture'], 'Client', 'fa-user', $r, $idx) ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <!-- TAB 3: REVIEWS GIVEN -->
            <div class="tab-pane fade" id="given" role="tabpanel">
                <?php if (empty($reviews_given)): ?>
                    <div class="rv-empty">
                        <div class="icon"><i class="fas fa-paper-plane"></i></div>
                        <h5 class="fw-bold">No reviews given yet</h5>
                        <p class="text-muted mb-0">Rating your clients helps other workers know who they're working with.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($reviews_given as $idx => $r): ?>
                        <?= reviewCard($r['reviewee_name'], $r['reviewee_picture'], 'Client', 'fa-user', $r, $idx) ?>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        const RATING_WORDS = { 1: 'Poor', 2: 'Fair', 3: 'Good', 4: 'Very good', 5: 'Excellent!' };
        document.querySelectorAll('.rv-form').forEach(form => {
            const hint = form.querySelector('.rv-hint');
            form.querySelectorAll('input[name="rating"]').forEach(input => {
                input.addEventListener('change', () => {
                    hint.textContent = RATING_WORDS[input.value];
                    hint.classList.add('set');
                });
            });
        });
    </script>
</body>
</html>
