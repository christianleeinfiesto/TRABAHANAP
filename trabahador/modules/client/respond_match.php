<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('client');

$match_id = $_GET['match_id'] ?? 0;
$job_id = $_GET['job_id'] ?? 0;
$action = $_GET['action'] ?? '';

if (!$match_id || !$job_id || !in_array($action, ['accept', 'decline'])) {
    die("Invalid request.");
}

// Get match details
$stmt = $pdo->prepare("SELECT worker_id, job_id FROM job_matches WHERE id = ? AND job_id = ?");
$stmt->execute([$match_id, $job_id]);
$match = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$match) {
    die("Match not found.");
}

// Update match status
$new_status = ($action == 'accept') ? 'accepted' : 'declined';
$update = $pdo->prepare("UPDATE job_matches SET status = ? WHERE id = ?");
$update->execute([$new_status, $match_id]);

// Notify worker
$title = ($action == 'accept') ? 'Application Accepted' : 'Application Declined';
$message = ($action == 'accept') ? 'Your application for job has been accepted by the client.' : 'Your application for job has been declined.';
notifyUser($pdo, $match['worker_id'], 'booking_update', $title, $message,
    'modules/worker/job_requests.php?status=' . ($action == 'accept' ? 'booked' : 'declined'));

$_SESSION['success'] = "Worker " . ($action == 'accept' ? 'accepted' : 'declined') . " successfully.";
header("Location: job_details.php?id=$job_id");
exit;