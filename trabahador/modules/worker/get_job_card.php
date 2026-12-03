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

// Optionally check if this job matches worker's category
$worker_id = $_SESSION['user_id'];
$profile = $pdo->prepare("SELECT service_category_id FROM worker_profiles WHERE user_id = ?");
$profile->execute([$worker_id]);
$profile_data = $profile->fetch(PDO::FETCH_ASSOC);
$worker_category = $profile_data ? $profile_data['service_category_id'] : null;
$category_filter = $worker_category ? "AND j.category_id = $worker_category" : "";

// Fetch job, but only if it matches the worker's category (or if no category set)
$sql = "
    SELECT j.*, c.name as category_name
    FROM job_requests j
    JOIN service_categories c ON j.category_id = c.id
    WHERE j.id = ? AND j.status = 'open'
    $category_filter
";
$stmt = $pdo->prepare($sql);
$stmt->execute([$job_id]);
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
            <p class="card-text"><?= substr(htmlspecialchars($job['description']), 0, 120) ?>...</p>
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