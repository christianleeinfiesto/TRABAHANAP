<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('client');

$match_id = (int)($_GET['match_id'] ?? 0);
$job_id   = (int)($_GET['job_id'] ?? 0);
$action   = $_GET['action'] ?? '';

if (!$match_id || !$job_id || !in_array($action, ['accept', 'decline'], true)) {
    $_SESSION['error'] = "Invalid request.";
    header("Location: my_jobs.php");
    exit;
}

// The application must be for a job owned by this client
$stmt = $pdo->prepare("
    SELECT jm.worker_id, jm.status, j.title, j.status AS job_status, u.phone AS worker_phone
    FROM job_matches jm
    JOIN job_requests j ON j.id = jm.job_id
    JOIN users u ON u.id = jm.worker_id
    WHERE jm.id = ? AND jm.job_id = ? AND j.client_id = ?
");
$stmt->execute([$match_id, $job_id, $_SESSION['user_id']]);
$match = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$match) {
    $_SESSION['error'] = "Application not found.";
    header("Location: my_jobs.php");
    exit;
}
if ($match['status'] !== 'pending') {
    $_SESSION['error'] = "You already responded to this application.";
    header("Location: job_details.php?id=$job_id#applicants");
    exit;
}
if ($action === 'accept' && $match['job_status'] !== 'open') {
    $_SESSION['error'] = "This job is no longer open, so new workers can't be accepted.";
    header("Location: job_details.php?id=$job_id#applicants");
    exit;
}

$new_status = $action === 'accept' ? 'accepted' : 'declined';
$pdo->prepare("UPDATE job_matches SET status = ? WHERE id = ? AND status = 'pending'")->execute([$new_status, $match_id]);

// Notify the worker in the app and by SMS (job notifications are texted by notifyUser)
if ($action === 'accept') {
    notifyUser($pdo, $match['worker_id'], 'booking_update', 'Application Accepted',
        'Your application for "' . $match['title'] . '" has been accepted by the client. You can now message them.',
        'modules/worker/job_requests.php?status=booked', false);   // false: the more detailed SMS below is sent instead
    if (isPhMobile($match['worker_phone'] ?? '')) {
        sendSMS($match['worker_phone'], 'TrabaHanap: Good news! Your application for job #' . $job_id . ' (' . smsPlain($match['title'], 40)
            . ') was accepted. Open the app to message the client.');
    }
} else {
    notifyUser($pdo, $match['worker_id'], 'booking_update', 'Application Declined',
        'Your application for "' . $match['title'] . '" was not selected this time.',
        'modules/worker/job_requests.php?status=declined');
}

$_SESSION['success'] = "Worker " . ($action === 'accept' ? 'accepted' : 'declined') . " successfully.";
header("Location: job_details.php?id=$job_id#applicants");
exit;
