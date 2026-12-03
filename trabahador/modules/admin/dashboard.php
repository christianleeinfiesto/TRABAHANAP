<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('admin');

// Stats
$unverified = $pdo->query("SELECT COUNT(*) FROM users WHERE role='worker' AND is_verified=0")->fetchColumn();
$open_complaints = $pdo->query("SELECT COUNT(*) FROM complaints WHERE status='open'")->fetchColumn();
$total_jobs = $pdo->query("SELECT COUNT(*) FROM job_requests")->fetchColumn();
$total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();

// Chart data
$registrations = [];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-$i days"));
    $count = $pdo->query("SELECT COUNT(*) FROM users WHERE DATE(created_at) = '$date'")->fetchColumn();
    $registrations['labels'][] = date('M d', strtotime($date));
    $registrations['data'][] = (int)$count;
}

$job_statuses = ['open', 'in_progress', 'completed', 'cancelled'];
$job_status_counts = [];
foreach ($job_statuses as $status) {
    $count = $pdo->query("SELECT COUNT(*) FROM job_requests WHERE status = '$status'")->fetchColumn();
    $job_status_counts[] = (int)$count;
}

$cat_query = $pdo->query("SELECT c.name, COUNT(j.id) as count FROM job_requests j JOIN service_categories c ON j.category_id = c.id GROUP BY j.category_id ORDER BY count DESC LIMIT 5");
$category_labels = []; $category_data = [];
while ($row = $cat_query->fetch(PDO::FETCH_ASSOC)) { $category_labels[] = $row['name']; $category_data[] = (int)$row['count']; }

$verified = $pdo->query("SELECT COUNT(*) FROM users WHERE role='worker' AND is_verified=1")->fetchColumn();
$not_verified = $pdo->query("SELECT COUNT(*) FROM users WHERE role='worker' AND is_verified=0")->fetchColumn();

// For header
$page_title = 'Dashboard';
$breadcrumb = 'Home / Dashboard';
$page_css = '
    .stat-card .number { color: #0f766e; }
    a.stat-card {
        text-decoration: none;
        color: inherit;
        display: block;
        transition: transform 0.2s, box-shadow 0.2s;
        cursor: pointer;
    }
    a.stat-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 16px rgba(15, 118, 110,0.18);
    }
';
$page_js = "
<script src='https://cdn.jsdelivr.net/npm/chart.js'></script>
<script>
    new Chart(document.getElementById('regChart'), {
        type: 'line',
        data: {
            labels: " . json_encode($registrations['labels']) . ",
            datasets: [{
                label: 'New Users',
                data: " . json_encode($registrations['data']) . ",
                borderColor: '#0f766e',
                backgroundColor: 'rgba(15, 118, 110,0.1)',
                tension: 0.3,
                fill: true,
                pointRadius: 4
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
    });
    new Chart(document.getElementById('statusChart'), {
        type: 'doughnut',
        data: {
            labels: ['Open','In Progress','Completed','Cancelled'],
            datasets: [{ data: " . json_encode($job_status_counts) . ", backgroundColor: ['#2dd4bf','#f6c23e','#0f766e','#e74a3b'] }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });
    new Chart(document.getElementById('catChart'), {
        type: 'bar',
        data: {
            labels: " . json_encode($category_labels) . ",
            datasets: [{ label: 'Jobs', data: " . json_encode($category_data) . ", backgroundColor: ['#0f766e','#2dd4bf','#36b9cc','#f6c23e','#e74a3b'], borderRadius: 6 }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
    });
    new Chart(document.getElementById('verifyChart'), {
        type: 'pie',
        data: {
            labels: ['Verified','Not Verified'],
            datasets: [{ data: [$verified, $not_verified], backgroundColor: ['#2dd4bf','#f6c23e'] }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } }
    });
</script>
";

include 'header.php';
?>

<div class="stat-grid">
    <a href="manage_users.php" class="stat-card">
        <div class="number"><?= $total_users ?></div>
        <div class="label">Total Users</div>
    </a>

    <a href="manage_jobs.php" class="stat-card">
        <div class="number"><?= $total_jobs ?></div>
        <div class="label">Total Jobs</div>
    </a>

    <a href="verify_docs.php" class="stat-card">
        <div class="number"><?= $unverified ?></div>
        <div class="label">Unverified Workers</div>
    </a>

    <a href="complaints.php" class="stat-card">
        <div class="number"><?= $open_complaints ?></div>
        <div class="label">Open Complaints</div>
    </a>
</div>

<div class="row">
    <div class="col-md-6"><div class="card"><div class="card-title"><i class="fas fa-chart-line me-2"></i>User Registrations (7 days)</div><div class="chart-container"><canvas id="regChart"></canvas></div></div></div>
    <div class="col-md-6"><div class="card"><div class="card-title"><i class="fas fa-chart-pie me-2"></i>Job Status</div><div class="chart-container"><canvas id="statusChart"></canvas></div></div></div>
</div>
<div class="row">
    <div class="col-md-6"><div class="card"><div class="card-title"><i class="fas fa-tags me-2"></i>Jobs by Category</div><div class="chart-container tall"><canvas id="catChart"></canvas></div></div></div>
    <div class="col-md-6"><div class="card"><div class="card-title"><i class="fas fa-shield-alt me-2"></i>Worker Verification</div><div class="chart-container tall"><canvas id="verifyChart"></canvas></div></div></div>
</div>

<?php include 'footer.php'; ?>