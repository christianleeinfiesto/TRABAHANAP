<?php
/**
 * Reports (Objective 5): system summary for a chosen date range, with Print and CSV export.
 * Also shows chatbot performance from chatbot_logs (Objective 7).
 */
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('admin');

// ---------- Date range ----------
$valid = fn($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
$from = $valid($_GET['from'] ?? '') ? $_GET['from'] : '';
$to   = $valid($_GET['to'] ?? '')   ? $_GET['to']   : '';
if ($from && $to && $from > $to) [$from, $to] = [$to, $from];
$rangeLabel = $from || $to
    ? ($from ? date('M j, Y', strtotime($from)) : 'Start') . ' – ' . ($to ? date('M j, Y', strtotime($to)) : 'Today')
    : 'All time';

/** "AND col >= … AND col <= …" for the chosen range, plus its parameters. */
function rangeSql($col, $from, $to) {
    $sql = ''; $p = [];
    if ($from) { $sql .= " AND $col >= ?"; $p[] = $from . ' 00:00:00'; }
    if ($to)   { $sql .= " AND $col <= ?"; $p[] = $to . ' 23:59:59'; }
    return [$sql, $p];
}
function rpOne($pdo, $sql, $params = []) {
    $s = $pdo->prepare($sql); $s->execute($params); return $s->fetchColumn();
}
function rpAll($pdo, $sql, $params = []) {
    $s = $pdo->prepare($sql); $s->execute($params); return $s->fetchAll(PDO::FETCH_ASSOC);
}

[$uR, $uP] = rangeSql('created_at', $from, $to);
[$jR, $jP] = rangeSql('j.created_at', $from, $to);
[$mR, $mP] = rangeSql('matched_at', $from, $to);
[$tR, $tP] = rangeSql('created_at', $from, $to);   // bookings, ratings, complaints, chatbot_logs
[$aR, $aP] = rangeSql('l.created_at', $from, $to);

// ---------- Numbers ----------
$users = [
    'New users'                  => rpOne($pdo, "SELECT COUNT(*) FROM users WHERE 1 $uR", $uP),
    'New workers'                => rpOne($pdo, "SELECT COUNT(*) FROM users WHERE role='worker' $uR", $uP),
    'New clients'                => rpOne($pdo, "SELECT COUNT(*) FROM users WHERE role='client' $uR", $uP),
    'Verified workers (total)'   => rpOne($pdo, "SELECT COUNT(*) FROM users WHERE role='worker' AND is_verified=1"),
    'Verified clients (total)'   => rpOne($pdo, "SELECT COUNT(*) FROM users WHERE role='client' AND is_verified=1"),
    'Suspended accounts (total)' => rpOne($pdo, "SELECT COUNT(*) FROM users WHERE is_banned=1"),
];
$jobs = [
    'Jobs posted'       => rpOne($pdo, "SELECT COUNT(*) FROM job_requests j WHERE 1 $jR", $jP),
    'Open'              => rpOne($pdo, "SELECT COUNT(*) FROM job_requests j WHERE status='open' $jR", $jP),
    'In progress'       => rpOne($pdo, "SELECT COUNT(*) FROM job_requests j WHERE status='in_progress' $jR", $jP),
    'Completed'         => rpOne($pdo, "SELECT COUNT(*) FROM job_requests j WHERE status='completed' $jR", $jP),
    'Cancelled'         => rpOne($pdo, "SELECT COUNT(*) FROM job_requests j WHERE status='cancelled' $jR", $jP),
    'Workers requested' => (int)rpOne($pdo, "SELECT COALESCE(SUM(required_workers),0) FROM job_requests j WHERE 1 $jR", $jP),
    'Total budget'      => '₱' . number_format((float)rpOne($pdo, "SELECT COALESCE(SUM(budget),0) FROM job_requests j WHERE 1 $jR", $jP), 2),
];
$matchTotal  = (int)rpOne($pdo, "SELECT COUNT(*) FROM job_matches WHERE 1 $mR", $mP);
$matchBooked = (int)rpOne($pdo, "SELECT COUNT(*) FROM job_matches WHERE status IN ('accepted','booked') $mR", $mP);
$matching = [
    'Worker matches sent'   => $matchTotal,
    'Accepted / booked'     => $matchBooked,
    'Declined'              => rpOne($pdo, "SELECT COUNT(*) FROM job_matches WHERE status='declined' $mR", $mP),
    'Match-to-booking rate' => $matchTotal ? round($matchBooked / $matchTotal * 100, 1) . '%' : '—',
    'Bookings created'      => rpOne($pdo, "SELECT COUNT(*) FROM bookings WHERE 1 $tR", $tP),
    'Bookings completed'    => rpOne($pdo, "SELECT COUNT(*) FROM bookings WHERE status='completed' $tR", $tP),
];
$feedback = [
    'Ratings given'    => rpOne($pdo, "SELECT COUNT(*) FROM ratings WHERE 1 $tR", $tP),
    'Average rating'   => number_format((float)rpOne($pdo, "SELECT COALESCE(AVG(rating),0) FROM ratings WHERE 1 $tR", $tP), 2) . ' / 5',
    'Complaints filed' => rpOne($pdo, "SELECT COUNT(*) FROM complaints WHERE 1 $tR", $tP),
    'Still open'       => rpOne($pdo, "SELECT COUNT(*) FROM complaints WHERE status='open' $tR", $tP),
    'Resolved'         => rpOne($pdo, "SELECT COUNT(*) FROM complaints WHERE status<>'open' $tR", $tP),
];

// Chatbot performance (Objective 7); the table may not exist on an old database
$intents = [];
try {
    $times = array_map('intval', array_column(rpAll($pdo, "SELECT response_ms FROM chatbot_logs WHERE 1 $tR ORDER BY response_ms", $tP), 'response_ms'));
    $cbTotal = count($times);
    $answered = (int)rpOne($pdo, "SELECT COUNT(*) FROM chatbot_logs WHERE intent NOT IN ('fallback','error') $tR", $tP);
    $p95 = $times ? $times[(int)floor(0.95 * ($cbTotal - 1))] : null;
    $chatbot = [
        'Messages answered'         => $cbTotal,
        'Understood (not fallback)' => $cbTotal ? round($answered / $cbTotal * 100, 1) . '%' : '—',
        'Average response time'     => $times ? round(array_sum($times) / $cbTotal) . ' ms' : '—',
        '95% answered within'       => $p95 !== null ? $p95 . ' ms' : '—',
        'Knowledge-base answers'    => rpOne($pdo, "SELECT COUNT(*) FROM chatbot_logs WHERE intent='kb' $tR", $tP),
        'Job drafts completed'      => rpOne($pdo, "SELECT COUNT(*) FROM chatbot_logs WHERE intent='draft_ready' $tR", $tP),
    ];
    $intents = rpAll($pdo, "SELECT intent, COUNT(*) n, ROUND(AVG(response_ms)) avg_ms FROM chatbot_logs WHERE 1 $tR GROUP BY intent ORDER BY n DESC", $tP);
} catch (Throwable $e) {
    $chatbot = ['Chatbot log' => 'Not set up yet (run database/migrations/2026_12_04_chatbot_kb_and_logs.sql)'];
}

$byCategory = rpAll($pdo, "
    SELECT c.name AS category, COUNT(j.id) AS jobs, COALESCE(SUM(j.required_workers),0) AS workers_needed,
           COALESCE(ROUND(AVG(j.budget),2),0) AS avg_budget,
           (SELECT COUNT(*) FROM worker_profiles wp JOIN users u ON u.id = wp.user_id
             WHERE wp.service_category_id = c.id AND u.is_verified = 1) AS verified_workers
    FROM service_categories c
    LEFT JOIN job_requests j ON j.category_id = c.id $jR
    GROUP BY c.id, c.name ORDER BY jobs DESC, c.name", $jP);

$topWorkers = rpAll($pdo, "
    SELECT u.full_name, c.name AS category, u.trust_score,
           (SELECT COUNT(*) FROM ratings r WHERE r.reviewee_id = u.id) AS reviews
    FROM users u LEFT JOIN worker_profiles wp ON wp.user_id = u.id LEFT JOIN service_categories c ON c.id = wp.service_category_id
    WHERE u.role = 'worker' ORDER BY u.trust_score DESC, reviews DESC LIMIT 5");

$activity = rpAll($pdo, "SELECT l.created_at, u.full_name AS admin, l.action, l.details FROM admin_logs l LEFT JOIN users u ON u.id = l.admin_id WHERE 1 $aR ORDER BY l.created_at DESC LIMIT 15", $aP);

$sections = ['Users' => $users, 'Jobs' => $jobs, 'Matching & bookings' => $matching, 'Feedback & complaints' => $feedback, 'Chatbot performance' => $chatbot];
$intentLabels = ['data' => 'Account / data question', 'kb' => 'Knowledge base', 'draft' => 'Job draft (asking details)', 'draft_ready' => 'Job draft completed',
                 'fallback' => 'Not understood', 'smalltalk' => 'Greeting / small talk', 'error' => 'Error'];

// ---------- CSV export ----------
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="trabahanap-report-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // BOM so Excel shows ₱ correctly
    fputcsv($out, ['TrabaHanap System Report']);
    fputcsv($out, ['Period', $rangeLabel]);
    fputcsv($out, ['Generated', date('M j, Y g:i A')]);
    foreach ($sections as $title => $items) {
        fputcsv($out, []); fputcsv($out, [$title]);
        foreach ($items as $k => $v) fputcsv($out, [$k, $v]);
    }
    fputcsv($out, []); fputcsv($out, ['Jobs by category']);
    fputcsv($out, ['Category', 'Jobs', 'Workers needed', 'Average budget', 'Verified workers']);
    foreach ($byCategory as $r) fputcsv($out, array_values($r));
    fputcsv($out, []); fputcsv($out, ['Top workers by trust score']);
    fputcsv($out, ['Worker', 'Category', 'Trust score', 'Reviews']);
    foreach ($topWorkers as $r) fputcsv($out, array_values($r));
    if ($intents) {
        fputcsv($out, []); fputcsv($out, ['Chatbot messages by type']);
        fputcsv($out, ['Type', 'Messages', 'Average ms']);
        foreach ($intents as $r) fputcsv($out, [$intentLabels[$r['intent']] ?? $r['intent'], $r['n'], $r['avg_ms']]);
    }
    fputcsv($out, []); fputcsv($out, ['Recent admin activity']);
    fputcsv($out, ['When', 'Admin', 'Action', 'Details']);
    foreach ($activity as $r) fputcsv($out, array_values($r));
    fclose($out);
    exit;
}

$qs = http_build_query(array_filter(['from' => $from, 'to' => $to]));
$icons = ['Users' => 'fa-users', 'Jobs' => 'fa-briefcase', 'Matching & bookings' => 'fa-handshake', 'Feedback & complaints' => 'fa-star', 'Chatbot performance' => 'fa-robot'];

$page_title = 'Reports';
$breadcrumb = 'Home / Reports';
$page_css = '
    .rp-bar { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; justify-content: space-between; margin-bottom: 14px; }
    .rp-bar form { display: flex; flex-wrap: wrap; gap: 10px; align-items: end; }
    .rp-bar label { font-size: 12px; font-weight: 600; color: var(--th-muted); display: block; margin-bottom: 4px; }
    .rp-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 16px; margin-bottom: 18px; }
    .rp-card { background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 16px; box-shadow: var(--shadow-card); padding: 18px 20px; }
    .rp-card h5 { font-size: 15px; font-weight: 700; margin-bottom: 12px; display: flex; align-items: center; gap: 8px; }
    .rp-card h5 i { color: var(--brand); }
    .rp-row { display: flex; justify-content: space-between; gap: 10px; padding: 7px 0; border-bottom: 1px dashed var(--th-border); font-size: 14px; }
    .rp-row:last-child { border-bottom: 0; }
    .rp-row span:last-child { font-weight: 700; color: var(--th-text); text-align: right; }
    .rp-wide { grid-column: 1 / -1; }
    .rp-table { width: 100%; font-size: 13.5px; }
    .rp-table th { font-size: 12px; text-transform: uppercase; letter-spacing: 0.3px; color: var(--th-muted); font-weight: 700; padding: 8px 10px; border-bottom: 1px solid var(--th-border); }
    .rp-table td { padding: 8px 10px; border-bottom: 1px solid var(--th-border); vertical-align: top; }
    .rp-table tr:last-child td { border-bottom: 0; }
    .rp-print-head { display: none; }
    @media print {
        .sidebar, .top-bar, .rp-bar, .rp-showing, .theme-toggle, .tc-launcher, .tc-panel { display: none !important; }
        .main-content { margin: 0 !important; padding: 0 !important; }
        body, .rp-card { background: #fff !important; color: #000 !important; box-shadow: none !important; }
        .rp-card { border: 1px solid #ccc !important; break-inside: avoid; }
        .rp-print-head { display: block; margin-bottom: 14px; }
        .rp-grid { grid-template-columns: 1fr 1fr; }
    }
';
include 'header.php';
?>

<div class="rp-print-head">
    <h3 class="mb-1">TrabaHanap System Report</h3>
    <div>Period: <?= htmlspecialchars($rangeLabel) ?> · Generated <?= date('M j, Y g:i A') ?></div>
</div>

<div class="rp-bar">
    <form method="get">
        <div><label for="from">From</label><input type="date" class="form-control" id="from" name="from" value="<?= htmlspecialchars($from) ?>"></div>
        <div><label for="to">To</label><input type="date" class="form-control" id="to" name="to" value="<?= htmlspecialchars($to) ?>"></div>
        <button class="btn btn-success" type="submit"><i class="fas fa-filter"></i> Apply</button>
        <?php if ($from || $to): ?><a class="btn btn-outline-secondary" href="reports.php">All time</a><?php endif; ?>
    </form>
    <div class="d-flex gap-2">
        <a class="btn btn-outline-secondary" href="reports.php?<?= $qs ? $qs . '&' : '' ?>export=csv"><i class="fas fa-file-csv"></i> Export CSV</a>
        <button class="btn btn-outline-secondary" type="button" onclick="window.print()"><i class="fas fa-print"></i> Print / PDF</button>
    </div>
</div>
<p class="text-muted mb-3 rp-showing"><i class="far fa-calendar me-1"></i> Showing: <strong><?= htmlspecialchars($rangeLabel) ?></strong></p>

<div class="rp-grid">
    <?php foreach ($sections as $title => $items): ?>
        <div class="rp-card">
            <h5><i class="fas <?= $icons[$title] ?>"></i> <?= $title ?></h5>
            <?php foreach ($items as $k => $v): ?>
                <div class="rp-row"><span><?= htmlspecialchars($k) ?></span><span><?= htmlspecialchars((string)$v) ?></span></div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</div>

<div class="rp-grid">
    <div class="rp-card rp-wide">
        <h5><i class="fas fa-tags"></i> Jobs by category</h5>
        <div class="table-responsive">
            <table class="rp-table">
                <thead><tr><th>Category</th><th>Jobs</th><th>Workers needed</th><th>Avg. budget</th><th>Verified workers</th></tr></thead>
                <tbody>
                <?php foreach ($byCategory as $r): ?>
                    <tr><td><?= htmlspecialchars($r['category']) ?></td><td><?= (int)$r['jobs'] ?></td><td><?= (int)$r['workers_needed'] ?></td><td>₱<?= number_format((float)$r['avg_budget'], 2) ?></td><td><?= (int)$r['verified_workers'] ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="rp-card">
        <h5><i class="fas fa-medal"></i> Top workers by trust score</h5>
        <table class="rp-table">
            <thead><tr><th>Worker</th><th>Category</th><th>Score</th></tr></thead>
            <tbody>
            <?php foreach ($topWorkers as $r): ?>
                <tr><td><?= htmlspecialchars($r['full_name']) ?></td><td><?= htmlspecialchars($r['category'] ?? '—') ?></td><td><?= number_format((float)$r['trust_score'], 2) ?> <span class="text-muted">(<?= (int)$r['reviews'] ?>)</span></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="rp-card">
        <h5><i class="fas fa-comments"></i> Chatbot messages by type</h5>
        <?php if (!$intents): ?>
            <p class="text-muted mb-0">No chatbot messages in this period yet.</p>
        <?php else: ?>
            <table class="rp-table">
                <thead><tr><th>Type</th><th>Messages</th><th>Avg. time</th></tr></thead>
                <tbody>
                <?php foreach ($intents as $r): ?>
                    <tr><td><?= htmlspecialchars($intentLabels[$r['intent']] ?? $r['intent']) ?></td><td><?= (int)$r['n'] ?></td><td><?= (int)$r['avg_ms'] ?> ms</td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="rp-card rp-wide">
        <h5><i class="fas fa-clipboard-list"></i> Recent admin activity</h5>
        <?php if (!$activity): ?>
            <p class="text-muted mb-0">No admin activity in this period.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="rp-table">
                    <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>Details</th></tr></thead>
                    <tbody>
                    <?php foreach ($activity as $r): ?>
                        <tr><td style="white-space:nowrap"><?= date('M j, Y g:i A', strtotime($r['created_at'])) ?></td><td><?= htmlspecialchars($r['admin'] ?? '—') ?></td><td><?= htmlspecialchars(str_replace('_', ' ', $r['action'])) ?></td><td><?= htmlspecialchars((string)$r['details']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php include 'footer.php'; ?>
