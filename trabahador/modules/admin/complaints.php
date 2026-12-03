<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('admin');

/*
 * Complaint flow
 *   1. A client/worker sends a report (modules/shared/report.php) → status "open", admins are notified.
 *   2. The admin reviews it here and makes ONE decision, with a remark:
 *        dismiss  – no violation found                         → status "dismissed"
 *        warn     – confirmed; the reported user gets a warning → status "resolved"
 *        suspend  – confirmed; the account is banned            → status "resolved"
 *        delete   – confirmed; the account is removed for good
 *      Suspend/Delete unlock once the user already has a warning or another report,
 *      or straight away for scam/fraud and harassment/safety reports.
 *   3. The reporter is always notified of the outcome; the reported user is told about warnings.
 *      Suspending or deleting also closes that user's other open reports and notifies those reporters.
 */
const SEVERE_REASONS = ['Scam or fraud', 'Harassment or safety concern'];

function reportReason($subject) { return explode(' – ', (string)$subject)[0]; }
function ordinal($n) { return $n . (($n % 100 >= 11 && $n % 100 <= 13) ? 'th' : (['th','st','nd','rd'][$n % 10] ?? 'th')); }

/**
 * What the admin may do with an open report, and which step is recommended.
 * $stats comes from getUserReportStats() and still counts this report as open.
 */
function complaintOptions(array $c, array $stats) {
    $earlier_reports = $stats['warnings'] + max(0, $stats['open'] - 1);   // confirmed or pending reports besides this one
    $severe = in_array(reportReason($c['subject']), SEVERE_REASONS, true);
    $can_escalate = $severe || $earlier_reports >= 1;
    if (!empty($c['respondent_banned']))                       $recommended = 'suspend';  // already banned: just close it
    elseif ($stats['warnings'] >= 2 || ($severe && $stats['warnings'] >= 1)) $recommended = 'suspend';
    else                                                        $recommended = 'warn';
    return ['can_escalate' => $can_escalate, 'severe' => $severe, 'recommended' => $recommended];
}

/** Close every other open report about $user_id (after a suspension/deletion) and tell those reporters. */
function closeOtherReports($pdo, $user_id, $except_id, $why) {
    $s = $pdo->prepare("SELECT id, complainant_id, subject FROM complaints WHERE respondent_id = ? AND status = 'open' AND id <> ?");
    $s->execute([$user_id, $except_id]);
    $rows = $s->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $pdo->prepare("UPDATE complaints SET status = 'resolved', admin_remarks = ?, resolved_at = NOW() WHERE id = ?")->execute([$why, $r['id']]);
        notifyUser($pdo, $r['complainant_id'], 'system', 'Your report was reviewed',
            "Your report \"{$r['subject']}\" was reviewed and action was taken: {$why}", 'modules/shared/report.php');
    }
    return count($rows);
}

$back = 'complaints.php?status=' . urlencode($_POST['return_status'] ?? 'open');

// =============================================
// DECIDE ON A REPORT
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'decide') {
    $id      = (int)($_POST['complaint_id'] ?? 0);
    $outcome = (string)($_POST['outcome'] ?? '');
    $remarks = trim((string)($_POST['remarks'] ?? ''));

    $s = $pdo->prepare("SELECT c.*, u.full_name AS respondent, u.is_banned AS respondent_banned
                        FROM complaints c JOIN users u ON u.id = c.respondent_id WHERE c.id = ? AND c.status = 'open'");
    $s->execute([$id]);
    $c = $s->fetch(PDO::FETCH_ASSOC);

    if (!$c) {
        $_SESSION['error'] = 'That report was already handled.';
    } elseif (!in_array($outcome, ['dismiss', 'warn', 'suspend', 'delete'], true)) {
        $_SESSION['error'] = 'Choose what to do with the report.';
    } elseif ($remarks === '') {
        $_SESSION['error'] = 'Please write a short remark before you submit your decision.';
    } else {
        $stats = getUserReportStats($pdo, $c['respondent_id']);
        $opt = complaintOptions($c, $stats);
        $name = $c['respondent'];
        $reason = reportReason($c['subject']);
        $remarks = mb_substr($remarks, 0, 1000);

        if (in_array($outcome, ['suspend', 'delete'], true) && !$opt['can_escalate']) {
            $_SESSION['error'] = "$name has no earlier warnings or reports. Give a warning first – suspension and deletion unlock after repeated reports.";
        } elseif ($outcome === 'dismiss') {
            $pdo->prepare("UPDATE complaints SET status = 'dismissed', admin_remarks = ?, resolved_at = NOW() WHERE id = ?")->execute([$remarks, $id]);
            notifyUser($pdo, $c['complainant_id'], 'system', 'Your report was reviewed',
                "Your report \"{$c['subject']}\" was reviewed. We did not find a rule violation this time. Admin remarks: {$remarks}",
                'modules/shared/report.php');
            $_SESSION['success'] = "Report #$id was dismissed and the reporter was notified.";

        } elseif ($outcome === 'warn') {
            $pdo->prepare("UPDATE complaints SET status = 'resolved', admin_remarks = ?, resolved_at = NOW() WHERE id = ?")->execute([$remarks, $id]);
            $w = getUserReportStats($pdo, $c['respondent_id'])['warnings'];
            notifyUser($pdo, $c['respondent_id'], 'system', '⚠️ Warning from TrabaHanap (' . ordinal($w) . ' warning)',
                "You were reported for \"{$reason}\" and an admin confirmed the report. Admin note: {$remarks} "
                . "Please follow the community rules. More confirmed reports can lead to your account being suspended or deleted.",
                'modules/{role}/profile.php#account-standing');
            notifyUser($pdo, $c['complainant_id'], 'system', 'Your report was reviewed',
                "Your report \"{$c['subject']}\" was confirmed and the user received a warning. Admin remarks: {$remarks}",
                'modules/shared/report.php');
            $_SESSION['success'] = "$name received their " . ordinal($w) . " warning and the reporter was notified.";

        } elseif ($outcome === 'suspend') {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE complaints SET status = 'resolved', admin_remarks = ?, resolved_at = NOW() WHERE id = ?")->execute([$remarks, $id]);
            $result = $c['respondent_banned'] ? true : setUserBan($pdo, $c['respondent_id'], $_SESSION['user_id'], true, "Report #$id: $reason");
            if ($result !== true) {
                $pdo->rollBack();
                $_SESSION['error'] = $result;
            } else {
                notifyUser($pdo, $c['complainant_id'], 'system', 'Your report was reviewed',
                    "Your report \"{$c['subject']}\" was confirmed and the account was suspended. Admin remarks: {$remarks}",
                    'modules/shared/report.php');
                $closed = closeOtherReports($pdo, $c['respondent_id'], $id, 'the account was suspended.');
                $pdo->commit();
                $_SESSION['success'] = ($c['respondent_banned'] ? "Report #$id was closed ($name was already suspended)." : "$name's account was suspended. They are signed out and can no longer log in.")
                    . ($closed ? " $closed other open " . ($closed === 1 ? 'report about them was' : 'reports about them were') . " closed too." : '')
                    . ' Reporters were notified.';
            }

        } else { // delete
            // Deleting the account also deletes every report involving it, so collect the reporters first
            $s = $pdo->prepare("SELECT DISTINCT complainant_id, subject FROM complaints WHERE respondent_id = ? AND (status = 'open' OR id = ?)");
            $s->execute([$c['respondent_id'], $id]);
            $reporters = $s->fetchAll(PDO::FETCH_ASSOC);
            $result = deleteUserAccount($pdo, $c['respondent_id'], $_SESSION['user_id'], "Report #$id: $reason. $remarks");
            if ($result === true) {
                foreach ($reporters as $r) {
                    notifyUser($pdo, $r['complainant_id'], 'system', 'Your report was reviewed',
                        "Your report \"{$r['subject']}\" was confirmed and the account was removed from TrabaHanap." . ((int)$r['complainant_id'] === (int)$c['complainant_id'] ? " Admin remarks: {$remarks}" : ''),
                        'modules/shared/report.php');
                }
                $people = count(array_unique(array_column($reporters, 'complainant_id')));
                $_SESSION['success'] = "$name's account was permanently deleted. $people " . ($people === 1 ? 'reporter was' : 'reporters were') . ' notified.';
            } else {
                $_SESSION['error'] = $result;
            }
        }
    }
    header("Location: $back");
    exit;
}

// =============================================
// UNBAN / DELETE an already suspended account
// =============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['unban', 'delete_user'], true)) {
    $target = (int)($_POST['user_id'] ?? 0);
    $who    = getUser($pdo, $target);
    $name   = $who['full_name'] ?? ('User #' . $target);

    if (!$who || empty($who['is_banned'])) {
        $_SESSION['error'] = "$name is not suspended. Use the decision form on an open report instead.";
    } elseif ($_POST['action'] === 'unban') {
        $result = setUserBan($pdo, $target, $_SESSION['user_id'], false);
        $_SESSION[$result === true ? 'success' : 'error'] = $result === true ? "$name's account was restored and they were notified." : $result;
    } else {
        $result = deleteUserAccount($pdo, $target, $_SESSION['user_id'], 'Suspended account deleted from Complaints');
        $_SESSION[$result === true ? 'success' : 'error'] = $result === true ? "$name's account was permanently deleted." : $result;
    }
    header("Location: $back");
    exit;
}

// =============================================
// LIST
// =============================================
$filters = ['open' => 'Open', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed', 'all' => 'All'];
$status_filter = $_GET['status'] ?? 'open';
if (!isset($filters[$status_filter])) $status_filter = 'open';

$counts = ['open' => 0, 'resolved' => 0, 'dismissed' => 0];
foreach ($pdo->query("SELECT status, COUNT(*) n FROM complaints GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR) as $st => $n) {
    if (isset($counts[$st])) $counts[$st] = (int)$n;
}
$counts['all'] = array_sum($counts);

$sql = "
    SELECT c.*,
           u1.full_name AS complainant, u1.role AS complainant_role, u1.profile_picture AS complainant_pic,
           u2.full_name AS respondent,  u2.role AS respondent_role,  u2.profile_picture AS respondent_pic,
           u2.is_banned AS respondent_banned
    FROM complaints c
    JOIN users u1 ON c.complainant_id = u1.id
    JOIN users u2 ON c.respondent_id = u2.id
";
if ($status_filter !== 'all') $sql .= " WHERE c.status = " . $pdo->quote($status_filter);
// Open reports first, oldest first (first come, first served); handled ones newest first
$sql .= " ORDER BY (c.status = 'open') DESC,
                   CASE WHEN c.status = 'open' THEN c.created_at END ASC,
                   COALESCE(c.resolved_at, c.created_at) DESC";
$complaints = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

/** Split the stored description into the user's text and the job it was about. */
function parseComplaint($description) {
    $job_id = null; $job_title = null;
    if (preg_match('/\[Job #(\d+): (.*?)\]/s', (string)$description, $m)) {
        $job_id = (int)$m[1];
        $job_title = $m[2];
    }
    $text = trim(preg_replace('/\n*\[Job #\d+:.*$/s', '', (string)$description));
    return [$text, $job_id, $job_title];
}

function personChip($name, $role, $pic, $user_id) {
    $initial = htmlspecialchars(mb_strtoupper(mb_substr(trim($name) ?: '?', 0, 1)));
    $avatar = (!empty($pic) && file_exists('../../' . $pic))
        ? '<img src="../../' . htmlspecialchars($pic) . '" class="cp-avatar" alt="">'
        : '<span class="cp-avatar cp-initial">' . $initial . '</span>';
    return '<a href="view_user.php?id=' . (int)$user_id . '" class="cp-person">' . $avatar
        . '<span><span class="cp-name">' . htmlspecialchars($name) . '</span>'
        . '<span class="cp-role ' . htmlspecialchars($role) . '">' . ucfirst(htmlspecialchars($role)) . '</span></span></a>';
}

$page_title = 'Complaints';
$breadcrumb = 'Home / Complaints';
include 'header.php';
?>

<style>
    .cp-wrap { animation: cpIn 0.3s ease both; }
    @keyframes cpIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
    @media (prefers-reduced-motion: reduce) { .cp-wrap, .cp-card { animation: none !important; } }

    /* Stat tiles */
    .cp-stats { display: grid; grid-template-columns: repeat(3, 1fr); gap: 16px; margin-bottom: 20px; }
    @media (max-width: 768px) { .cp-stats { grid-template-columns: 1fr; } }
    .cp-stat { display: flex; align-items: center; gap: 14px; background: var(--th-surface); border: 1px solid var(--th-border); border-left-width: 4px; border-radius: 6px; padding: 16px 18px; }
    .cp-stat .ico { width: 46px; height: 46px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0; }
    .cp-stat .num { font-family: var(--font-head); font-size: 26px; font-weight: 800; line-height: 1; color: var(--th-text); }
    .cp-stat .lbl { font-size: 12px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; color: var(--th-muted); margin-top: 4px; }
    .cp-stat.open { border-left-color: #e74a3b; } .cp-stat.open .ico { background: rgba(231,74,59,0.12); color: #e74a3b; }
    .cp-stat.resolved { border-left-color: var(--brand); } .cp-stat.resolved .ico { background: var(--th-brand-soft); color: var(--brand-dark); }
    .cp-stat.dismissed { border-left-color: #858796; } .cp-stat.dismissed .ico { background: var(--th-surface-3); color: var(--th-muted); }

    /* Toolbar: tabs + search */
    .cp-toolbar { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
    .cp-tabs { display: inline-flex; flex-wrap: wrap; gap: 4px; padding: 4px; background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 6px; }
    .cp-tabs a { font-family: var(--font-head); font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; padding: 7px 14px; border-radius: 4px; text-decoration: none; color: var(--th-text-2); }
    .cp-tabs a:hover { background: var(--th-surface-3); color: var(--th-text); }
    .cp-tabs a.active { background: var(--brand); color: #fff; }
    .cp-tabs .n { opacity: 0.75; margin-left: 4px; }
    .cp-search { position: relative; width: 260px; max-width: 100%; }
    .cp-search i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--th-muted); }
    .cp-search input { padding-left: 34px; }

    /* Complaint card */
    .cp-card { background: var(--th-surface); border: 1px solid var(--th-border); border-left: 4px solid #e74a3b; border-radius: 6px; margin-bottom: 14px; animation: cpIn 0.3s ease both; }
    .cp-card.resolved { border-left-color: var(--brand); }
    .cp-card.dismissed { border-left-color: #858796; }
    .cp-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 10px; flex-wrap: wrap; padding: 16px 18px 10px; }
    .cp-subject { font-family: var(--font-head); font-weight: 700; font-size: 1rem; color: var(--th-text); margin: 0; }
    .cp-date { font-size: 0.8rem; color: var(--th-muted); }
    .cp-status { font-family: var(--font-head); font-size: 0.68rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; padding: 4px 10px; border-radius: 3px; }
    .cp-status.open { background: rgba(231,74,59,0.12); color: #c0392b; }
    .cp-status.resolved { background: var(--th-brand-soft); color: var(--brand-dark); }
    .cp-status.dismissed { background: var(--th-surface-3); color: var(--th-muted); }
    html[data-bs-theme="dark"] .cp-status.open { color: #ff8a7f; }
    html[data-bs-theme="dark"] .cp-status.resolved { color: var(--brand-light); }

    .cp-body { padding: 0 18px 16px; }
    .cp-people { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; padding: 12px; background: var(--th-surface-2); border-radius: 4px; }
    .cp-people .arrow { color: var(--th-muted); font-size: 0.75rem; text-transform: uppercase; font-weight: 700; letter-spacing: 0.4px; display: flex; align-items: center; gap: 6px; }
    .cp-people .arrow i { color: #e74a3b; }
    .cp-person { display: inline-flex; align-items: center; gap: 8px; text-decoration: none; color: var(--th-text); }
    .cp-person:hover .cp-name { text-decoration: underline; }
    .cp-avatar { width: 34px; height: 34px; border-radius: 50%; object-fit: cover; flex-shrink: 0; }
    .cp-initial { display: flex; align-items: center; justify-content: center; font-weight: 700; background: var(--th-brand-soft); color: var(--brand-dark); }
    .cp-name { display: block; font-weight: 700; font-size: 0.9rem; line-height: 1.2; }
    .cp-role { display: inline-block; font-size: 0.65rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; padding: 1px 6px; border-radius: 3px; }
    .cp-role.worker { background: var(--th-brand-soft); color: var(--brand-dark); }
    .cp-role.client { background: rgba(78,115,223,0.14); color: #4e73df; }
    html[data-bs-theme="dark"] .cp-role.client { color: #8faaf5; }
    .cp-history { display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap; margin-top: 10px; padding: 10px 12px; border-radius: 4px; background: var(--th-surface-2); font-size: 0.85rem; color: var(--th-text-2); }
    .cp-history .what i { color: var(--th-muted); margin-right: 4px; }
    .cp-history.repeat { background: rgba(246,194,62,0.14); border: 1px solid rgba(246,194,62,0.45); }
    .cp-history.repeat .what i { color: #d69e00; }
    .banned-tag { margin-left: 8px; font-family: var(--font-head); font-size: 0.65rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; padding: 2px 7px; border-radius: 3px; background: #e74a3b; color: #fff; }
    .cp-job { display: inline-flex; align-items: center; gap: 6px; margin-top: 10px; font-size: 0.85rem; color: var(--th-text-2); }
    .cp-job i { color: var(--brand); }
    .cp-desc { margin-top: 10px; padding: 12px 14px; border-left: 3px solid var(--th-border); color: var(--th-text-2); white-space: pre-line; }
    .cp-desc.none { font-style: italic; color: var(--th-muted); }

    .cp-actions { border-top: 1px dashed var(--th-border); padding: 14px 18px; }
    .cp-actions textarea { resize: vertical; }

    /* Decision form */
    .cp-step-label { display: flex; align-items: center; gap: 8px; font-family: var(--font-head); font-size: 0.72rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; color: var(--th-text-2); margin-bottom: 8px; }
    .cp-step-label .n { width: 20px; height: 20px; border-radius: 50%; background: var(--brand); color: #fff; display: inline-flex; align-items: center; justify-content: center; font-size: 0.7rem; }
    .cp-outcomes { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
    @media (max-width: 1100px) { .cp-outcomes { grid-template-columns: repeat(2, 1fr); } }
    @media (max-width: 520px)  { .cp-outcomes { grid-template-columns: 1fr; } }
    .cp-outcome { --c: #858796; }
    .cp-outcome.warn { --c: #d69e00; }
    .cp-outcome.suspend { --c: #e67e22; }
    .cp-outcome.delete { --c: #e74a3b; }
    .cp-outcome input { position: absolute; opacity: 0; pointer-events: none; }
    .cp-outcome label { display: flex; flex-direction: column; gap: 3px; height: 100%; padding: 10px 12px; border: 1.5px solid var(--th-border); border-radius: 4px; background: var(--th-surface); cursor: pointer; transition: border-color 0.15s, background 0.15s; }
    .cp-outcome label:hover { border-color: var(--c); }
    .cp-outcome .t { font-weight: 700; font-size: 0.88rem; color: var(--th-text); display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .cp-outcome .t i { color: var(--c); }
    .cp-outcome .h { font-size: 0.76rem; color: var(--th-muted); line-height: 1.35; }
    .cp-outcome .rec { font-size: 0.6rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.4px; padding: 1px 6px; border-radius: 3px; background: var(--brand); color: #fff; }
    .cp-outcome input:checked + label { border-color: var(--c); background: color-mix(in srgb, var(--c) 10%, var(--th-surface)); box-shadow: inset 0 0 0 1px var(--c); }
    .cp-outcome input:focus-visible + label { outline: 2px solid var(--c); outline-offset: 2px; }
    .cp-outcome input:disabled + label { opacity: 0.5; cursor: not-allowed; border-style: dashed; }
    .cp-severe { margin-top: 8px; font-size: 0.8rem; color: #c0392b; }
    html[data-bs-theme="dark"] .cp-severe { color: #ff8a7f; }
    .cp-note { font-size: 0.76rem; color: var(--th-muted); }
    .cp-note .warn-only { display: none; }
    .cp-decide.is-warn .cp-note .warn-only { display: inline; }
    .cp-submit.delete { background: #e74a3b; border-color: #e74a3b; }
    .cp-submit.suspend { background: #e67e22; border-color: #e67e22; }
    .cp-submit.dismiss { background: #6c757d; border-color: #6c757d; }
    .cp-remarks { margin-top: 12px; padding: 12px 14px; background: var(--th-surface-2); border-radius: 4px; font-size: 0.9rem; color: var(--th-text-2); }
    .cp-remarks strong { color: var(--th-text); }

    .cp-empty { text-align: center; padding: 50px 20px; background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 6px; }
    .cp-empty .icon { width: 80px; height: 80px; margin: 0 auto 12px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 32px; background: var(--th-brand-soft); color: var(--brand); }
    #cpNoMatch { display: none; }
</style>

<div class="cp-wrap">
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
    <?php endif; ?>

    <!-- Stat tiles -->
    <div class="cp-stats">
        <div class="cp-stat open"><div class="ico"><i class="fas fa-flag"></i></div><div><div class="num"><?= $counts['open'] ?></div><div class="lbl">Open reports</div></div></div>
        <div class="cp-stat resolved"><div class="ico"><i class="fas fa-check"></i></div><div><div class="num"><?= $counts['resolved'] ?></div><div class="lbl">Resolved</div></div></div>
        <div class="cp-stat dismissed"><div class="ico"><i class="fas fa-ban"></i></div><div><div class="num"><?= $counts['dismissed'] ?></div><div class="lbl">Dismissed</div></div></div>
    </div>

    <!-- Tabs + search -->
    <div class="cp-toolbar">
        <nav class="cp-tabs" aria-label="Filter reports">
            <?php foreach ($filters as $key => $label): ?>
                <a href="?status=<?= $key ?>" class="<?= $status_filter === $key ? 'active' : '' ?>"><?= $label ?><span class="n"><?= $counts[$key] ?></span></a>
            <?php endforeach; ?>
        </nav>
        <?php if ($complaints): ?>
            <div class="cp-search">
                <i class="fas fa-search"></i>
                <input type="text" id="cpSearch" class="form-control form-control-sm" placeholder="Search name, reason or job…" autocomplete="off">
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$complaints): ?>
        <div class="cp-empty">
            <div class="icon"><i class="fas fa-check"></i></div>
            <h5 class="fw-bold"><?= $status_filter === 'open' ? 'No open reports' : 'Nothing here' ?></h5>
            <p class="text-muted mb-0"><?= $status_filter === 'open' ? 'All reports have been handled.' : 'No reports in this list yet.' ?></p>
        </div>
    <?php else: ?>
        <div id="cpList">
            <?php foreach ($complaints as $idx => $c): ?>
                <?php [$text, $job_id, $job_title] = parseComplaint($c['description']); ?>
                <div class="cp-card <?= htmlspecialchars($c['status']) ?>" style="animation-delay: <?= min($idx, 8) * 40 ?>ms"
                     data-search="<?= htmlspecialchars(strtolower($c['subject'] . ' ' . $c['complainant'] . ' ' . $c['respondent'] . ' ' . $job_title)) ?>">
                    <div class="cp-head">
                        <div>
                            <h6 class="cp-subject"><?= htmlspecialchars(explode(' – ', $c['subject'])[0]) ?></h6>
                            <div class="cp-date">Report #<?= (int)$c['id'] ?> · <?= date('M d, Y h:i A', strtotime($c['created_at'])) ?></div>
                        </div>
                        <span class="cp-status <?= htmlspecialchars($c['status']) ?>"><?= ucfirst(htmlspecialchars($c['status'])) ?></span>
                    </div>

                    <div class="cp-body">
                        <div class="cp-people">
                            <?= personChip($c['complainant'], $c['complainant_role'], $c['complainant_pic'], $c['complainant_id']) ?>
                            <span class="arrow"><i class="fas fa-flag"></i> reported <i class="fas fa-arrow-right"></i></span>
                            <?= personChip($c['respondent'], $c['respondent_role'], $c['respondent_pic'], $c['respondent_id']) ?>
                        </div>

                        <?php
                            $rs = getUserReportStats($pdo, $c['respondent_id']);
                            $rs_dismissed = max(0, $rs['total'] - $rs['warnings'] - $rs['open']);
                            $flagged = $rs['warnings'] >= 1 || $rs['open'] >= 2;
                        ?>
                        <div class="cp-history <?= $flagged ? 'repeat' : '' ?>">
                            <span class="what">
                                <i class="fas fa-<?= $flagged ? 'triangle-exclamation' : 'circle-info' ?>"></i>
                                <?= htmlspecialchars($c['respondent']) ?>:
                                <strong><?= $rs['warnings'] ?></strong> warning<?= $rs['warnings'] != 1 ? 's' : '' ?>
                                · <strong><?= $rs['open'] ?></strong> open report<?= $rs['open'] != 1 ? 's' : '' ?>
                                <?php if ($rs_dismissed): ?>· <?= $rs_dismissed ?> dismissed<?php endif; ?>
                                <?php if ($c['respondent_banned']): ?><span class="banned-tag"><i class="fas fa-ban"></i> Suspended</span><?php endif; ?>
                            </span>
                            <?php if ($c['respondent_banned']): ?>
                                <form method="POST" class="d-inline-flex gap-2">
                                    <input type="hidden" name="user_id" value="<?= (int)$c['respondent_id'] ?>">
                                    <input type="hidden" name="return_status" value="<?= htmlspecialchars($status_filter) ?>">
                                    <button type="submit" name="action" value="unban" class="btn btn-sm btn-outline-success"
                                            onclick="return confirm('Restore <?= htmlspecialchars(addslashes($c['respondent']), ENT_QUOTES) ?>\'s account?')"><i class="fas fa-unlock me-1"></i> Unban</button>
                                    <button type="submit" name="action" value="delete_user" class="btn btn-sm btn-danger"
                                            onclick="return confirm('PERMANENTLY delete <?= htmlspecialchars(addslashes($c['respondent']), ENT_QUOTES) ?>\'s account and all their jobs, messages, ratings and reports? This cannot be undone.')"><i class="fas fa-trash me-1"></i> Delete account</button>
                                </form>
                            <?php endif; ?>
                        </div>

                        <?php if ($job_title): ?>
                            <div class="cp-job"><i class="fas fa-briefcase"></i> Job #<?= (int)$job_id ?>: <strong><?= htmlspecialchars($job_title) ?></strong></div>
                        <?php endif; ?>

                        <?php if ($text !== ''): ?>
                            <div class="cp-desc"><?= htmlspecialchars($text) ?></div>
                        <?php else: ?>
                            <div class="cp-desc none">No description given.</div>
                        <?php endif; ?>

                        <?php if ($c['status'] !== 'open'): ?>
                            <div class="cp-remarks">
                                <strong><i class="fas fa-user-shield me-1"></i> Admin remarks:</strong> <?= nl2br(htmlspecialchars($c['admin_remarks'] ?? '')) ?>
                                <?php if (!empty($c['resolved_at'])): ?>
                                    <div class="small text-muted mt-1"><?= ucfirst(htmlspecialchars($c['status'])) ?> <?= date('M d, Y h:i A', strtotime($c['resolved_at'])) ?></div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($c['status'] === 'open'):
                        $opt = complaintOptions($c, $rs);
                        $cid = (int)$c['id'];
                        $next_warning = ordinal($rs['warnings'] + 1);
                        $choices = [
                            'dismiss' => ['fa-xmark',        'Dismiss',        'No rule was broken. Only the reporter is told.', true],
                            'warn'    => ['fa-triangle-exclamation', 'Warn',   "Confirm the report and send {$next_warning} warning.", !$c['respondent_banned']],
                            'suspend' => ['fa-ban',          $c['respondent_banned'] ? 'Close (suspended)' : 'Suspend', $c['respondent_banned'] ? 'Already suspended: confirm and close this report.' : 'Confirm and block the account from logging in. Can be undone.', $opt['can_escalate'] || $c['respondent_banned']],
                            'delete'  => ['fa-trash',        'Delete account', 'Confirm and remove the account and its data for good.', $opt['can_escalate']],
                        ];
                    ?>
                        <form method="POST" class="cp-actions cp-decide" data-name="<?= htmlspecialchars($c['respondent']) ?>">
                            <input type="hidden" name="action" value="decide">
                            <input type="hidden" name="complaint_id" value="<?= $cid ?>">
                            <input type="hidden" name="return_status" value="<?= htmlspecialchars($status_filter) ?>">

                            <div class="cp-step-label"><span class="n">1</span> Decide what to do</div>
                            <div class="cp-outcomes" role="radiogroup" aria-label="Decision">
                                <?php foreach ($choices as $key => [$icon, $label, $help, $enabled]): ?>
                                    <div class="cp-outcome <?= $key ?>">
                                        <input type="radio" name="outcome" id="o<?= $cid . $key ?>" value="<?= $key ?>" <?= $enabled ? '' : 'disabled' ?> required>
                                        <label for="o<?= $cid . $key ?>">
                                            <span class="t"><i class="fas <?= $icon ?>"></i> <?= $label ?>
                                                <?php if ($key === $opt['recommended'] && $enabled): ?><span class="rec">Suggested</span><?php endif; ?>
                                            </span>
                                            <span class="h"><?= $enabled ? $help : ($key === 'warn' ? 'The account is already suspended.' : 'Unlocks after a warning or another report.') ?></span>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <?php if ($opt['severe'] && !$c['respondent_banned']): ?>
                                <div class="cp-severe"><i class="fas fa-shield-halved me-1"></i> <?= htmlspecialchars(reportReason($c['subject'])) ?> is a serious reason, so suspension is available right away.</div>
                            <?php endif; ?>

                            <div class="cp-step-label mt-3"><span class="n">2</span> <label for="remarks<?= $cid ?>" class="m-0">Remarks</label></div>
                            <textarea name="remarks" id="remarks<?= $cid ?>" class="form-control form-control-sm mb-1" rows="2" maxlength="1000" required
                                      placeholder="e.g. We checked the messages and confirmed the worker did not show up."></textarea>
                            <div class="cp-note">Sent to the reporter<span class="warn-only">, and included in the warning to <?= htmlspecialchars($c['respondent']) ?></span>.</div>

                            <div class="d-flex justify-content-end mt-2">
                                <button type="submit" class="btn btn-sm btn-success cp-submit" disabled><i class="fas fa-gavel me-1"></i> <span>Choose a decision</span></button>
                            </div>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
            <div class="cp-empty" id="cpNoMatch"><h5 class="fw-bold mb-1">No matches</h5><p class="text-muted mb-0">Try a different search.</p></div>
        </div>
    <?php endif; ?>
</div>

<script>
    // Decision forms: label the button after the chosen outcome and confirm before sending
    document.querySelectorAll('.cp-decide').forEach(function (form) {
        const btn = form.querySelector('.cp-submit');
        const name = form.dataset.name;
        const labels = { dismiss: 'Dismiss report', warn: 'Confirm & warn', suspend: 'Confirm & suspend', delete: 'Confirm & delete account' };
        const confirms = {
            dismiss: 'Dismiss this report? Only the reporter will be notified.',
            warn:    'Confirm this report and send ' + name + ' a warning? The reporter will be notified.',
            suspend: 'Suspend ' + name + '? They will be signed out and cannot log in until you unban them. Their other open reports will be closed and all reporters notified.',
            delete:  'PERMANENTLY delete ' + name + '\'s account with all their jobs, messages, ratings and reports? This cannot be undone.'
        };
        form.addEventListener('change', function (e) {
            if (e.target.name !== 'outcome') return;
            const v = e.target.value;
            btn.disabled = false;
            btn.className = 'btn btn-sm btn-success cp-submit ' + v;
            btn.querySelector('span').textContent = labels[v];
            form.classList.toggle('is-warn', v === 'warn');
        });
        form.addEventListener('submit', function (e) {
            const chosen = form.querySelector('input[name="outcome"]:checked');
            if (!chosen || !form.checkValidity()) { e.preventDefault(); form.reportValidity(); return; }
            if (!confirm(confirms[chosen.value])) e.preventDefault();
        });
    });

    document.addEventListener('DOMContentLoaded', function () {
        const input = document.getElementById('cpSearch');
        if (!input) return;
        const cards = document.querySelectorAll('#cpList .cp-card');
        const noMatch = document.getElementById('cpNoMatch');
        input.addEventListener('input', function () {
            const q = this.value.toLowerCase().trim();
            let shown = 0;
            cards.forEach(card => {
                const hit = !q || card.dataset.search.includes(q);
                card.style.display = hit ? '' : 'none';
                if (hit) shown++;
            });
            noMatch.style.display = shown ? 'none' : 'block';
        });
    });
</script>

<?php include 'footer.php'; ?>
