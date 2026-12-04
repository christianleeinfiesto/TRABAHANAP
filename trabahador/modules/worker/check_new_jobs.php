<?php
session_start();
require_once '../../includes/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'worker') {
    echo json_encode(['new_jobs' => 0, 'total' => 0, 'new_job_ids' => [], 'pending' => 0, 'unread_notifications' => 0]);
    exit;
}

$worker_id = $_SESSION['user_id'];

// Get current available job IDs (all open jobs not yet applied to)
$stmt = $pdo->prepare("
    SELECT j.id, j.created_at
    FROM job_requests j
    WHERE j.status = 'open'
    AND j.id NOT IN (SELECT job_id FROM job_matches WHERE worker_id = ?)
    AND j.id NOT IN (SELECT job_id FROM job_invites WHERE worker_id = ? AND status = 'declined')
    ORDER BY j.created_at DESC
");
$stmt->execute([$worker_id, $worker_id]);
$current_jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);
$current_ids = array_column($current_jobs, 'id');
$current_count = count($current_ids);

// Compare with session
$previous_ids = isset($_SESSION['last_job_ids']) ? $_SESSION['last_job_ids'] : [];
$new_job_ids = array_diff($current_ids, $previous_ids);
$_SESSION['last_job_ids'] = $current_ids;

// Count pending applications
$stmt = $pdo->prepare("SELECT COUNT(*) FROM job_matches WHERE worker_id = ? AND status = 'pending'");
$stmt->execute([$worker_id]);
$pending = $stmt->fetchColumn();

// Unread notifications
$unread = getUnreadNotifications($pdo, $worker_id);

$response = [
    'new_jobs' => count($new_job_ids),
    'total' => $current_count,
    'new_job_ids' => array_values($new_job_ids),
    'pending' => $pending,
    'unread_notifications' => $unread
];

echo json_encode($response);
exit;
?>