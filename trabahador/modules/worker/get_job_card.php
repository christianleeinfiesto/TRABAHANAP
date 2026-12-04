<?php
session_start();
require_once '../../includes/config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'worker') {
    exit;
}

$job_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$job_id) {
    exit;
}

// Same rules as the dashboard's "available jobs" list: any open job the worker
// hasn't applied to or declined (the dashboard's filters narrow it by category)
$worker_id = $_SESSION['user_id'];
$stmt = $pdo->prepare("
    SELECT j.*, c.name as category_name
    FROM job_requests j
    JOIN service_categories c ON j.category_id = c.id
    WHERE j.id = ? AND j.status = 'open'
      AND j.id NOT IN (SELECT job_id FROM job_matches WHERE worker_id = ?)
      AND j.id NOT IN (SELECT job_id FROM job_invites WHERE worker_id = ? AND status = 'declined')
");
$stmt->execute([$job_id, $worker_id, $worker_id]);
$job = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$job) {
    exit; // job not available or not in worker's category
}
?>
<div class="col-md-6 mb-3">
    <div class="card h-100 shadow-sm job-card new-job border-success">
        <div class="card-header bg-success text-white py-1">
            <small>🆕 Newly Posted</small>
        </div>
        <div class="card-body">
            <h5 class="card-title"><?= htmlspecialchars($job['title']) ?></h5>
            <h6 class="card-subtitle mb-2 text-muted"><?= htmlspecialchars($job['category_name']) ?></h6>
            <p class="card-text"><?= htmlspecialchars(mb_strimwidth($job['description'], 0, 120, '...')) ?></p>
            <ul class="list-unstyled small">
                <li><strong>Budget:</strong> ₱<?= number_format($job['budget'], 2) ?></li>
                <li><strong>Workers needed:</strong> <?= $job['required_workers'] ?></li>
                <li><strong>Location:</strong> <?= htmlspecialchars($job['address']) ?></li>
                <li><strong>Preferred date:</strong> <?= $job['preferred_date'] ? date('M d, Y', strtotime($job['preferred_date'])) : 'Flexible' ?></li>
                <li><small class="text-muted">Posted: <?= date('M d, Y h:i A', strtotime($job['created_at'])) ?></small></li>
            </ul>
            <a href="dashboard.php?apply=<?= $job['id'] ?>" class="btn btn-success btn-sm" onclick="return confirm('Apply to this job?')">Apply Now</a>
            <a href="view_job.php?id=<?= $job['id'] ?>" class="btn btn-outline-primary btn-sm">View Details</a>
        </div>
    </div>
</div>