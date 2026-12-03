<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('admin');

// Optional status filter
$status_filter = $_GET['status'] ?? 'all';

// Build query
$sql = "SELECT j.id, j.title, j.description, j.status, j.created_at,
               c.name AS category_name,
               u.full_name AS client_name
        FROM job_requests j
        LEFT JOIN service_categories c ON j.category_id = c.id
        LEFT JOIN users u ON j.client_id = u.id";

if ($status_filter !== 'all') {
    $sql .= " WHERE j.status = " . $pdo->quote($status_filter);
}
$sql .= " ORDER BY j.created_at DESC";

$jobs = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);

$page_title = 'Manage Jobs';
$breadcrumb = 'Home / Jobs';

$page_css = "
    /* ---- Filter Buttons ---- */
    .filter-group { display: flex; flex-wrap: wrap; gap: 6px; }
    .filter-btn {
        border-radius: 6px; padding: 6px 20px; font-size: 14px;
        border: 1px solid var(--th-border); background: var(--th-surface); color: var(--th-text);
        transition: 0.3s; text-decoration: none;
        display: inline-flex; align-items: center;
    }
    .filter-btn i { margin-right: 6px; }
    .filter-btn:hover { border-color: #0f766e; color: #0f766e; transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(15, 118, 110,0.15); }
    .filter-btn.active { background: #0f766e; color: #fff; border-color: #0f766e; }

    /* ---- Job Cards ---- */
    .job-card {
        background: var(--th-surface); border-radius: 6px; padding: 20px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        border-left: 4px solid #0f766e;
        margin-bottom: 16px;
        transition: transform 0.15s, box-shadow 0.15s;
    }
    .job-card:hover { transform: translateY(-2px); box-shadow: 0 6px 18px rgba(15, 118, 110,0.12); }
    .job-card .job-title { font-size: 18px; font-weight: 700; color: var(--th-text); margin-bottom: 6px; }
    .job-card .job-meta {
        font-size: 13px; color: var(--th-muted); margin-bottom: 12px;
        display: flex; flex-wrap: wrap; gap: 14px;
    }
    .job-card .job-meta i { margin-right: 5px; color: #0f766e; }
    .job-card .job-desc {
        font-size: 14px; color: var(--th-text-2); line-height: 1.55;
        background: var(--th-surface-2); border-radius: 8px; padding: 12px 14px;
        border: 1px solid #eef1f7;
        white-space: pre-wrap;
        word-break: break-word;
    }
    .job-card .job-desc.empty { color: #a0aec0; font-style: italic; }

    /* ---- Status Badges ---- */
    .badge-status {
        padding: 5px 14px; border-radius: 6px; font-size: 12px;
        font-weight: 600; text-transform: uppercase; letter-spacing: 0.4px;
    }
    .badge-open        { background: #e6f4f1; color: #2dd4bf; }
    .badge-in_progress { background: #fff5d6; color: #b38600; }
    .badge-completed   { background: #e7ecff; color: #0f766e; }
    .badge-cancelled   { background: #fde8e6; color: #e74a3b; }

    .card-header-custom {
        background: linear-gradient(135deg, #0f766e, #115e59);
        padding: 16px 20px; color: #fff;
        border-radius: 6px 6px 0 0;
    }
    .card-header-custom h5 { margin: 0; font-weight: 600; }
    .card-header-custom h5 i { margin-right: 10px; }

    .empty-state { padding: 50px 0; text-align: center; }
    .empty-state i { font-size: 56px; color: #d1d9e6; margin-bottom: 15px; }
    .empty-state h5 { color: var(--th-text-2); }
";

include 'header.php';
?>

<!-- Filter Buttons -->
<div class="filter-group mb-3">
    <a href="?status=all" class="filter-btn <?= $status_filter=='all'?'active':'' ?>">
        <i class="fas fa-list"></i> All
    </a>
    <a href="?status=open" class="filter-btn <?= $status_filter=='open'?'active':'' ?>">
        <i class="fas fa-folder-open"></i> Open
    </a>
    <a href="?status=in_progress" class="filter-btn <?= $status_filter=='in_progress'?'active':'' ?>">
        <i class="fas fa-spinner"></i> In Progress
    </a>
    <a href="?status=completed" class="filter-btn <?= $status_filter=='completed'?'active':'' ?>">
        <i class="fas fa-check-circle"></i> Completed
    </a>
    <a href="?status=cancelled" class="filter-btn <?= $status_filter=='cancelled'?'active':'' ?>">
        <i class="fas fa-times-circle"></i> Cancelled
    </a>
</div>

<!-- Jobs List -->
<div class="card">
    <div class="card-header-custom">
        <h5><i class="fas fa-briefcase"></i> Job List (<?= count($jobs) ?> total)</h5>
    </div>
    <div style="padding: 20px;">
        <?php if (empty($jobs)): ?>
            <div class="empty-state">
                <i class="fas fa-briefcase"></i>
                <h5>No jobs found</h5>
                <p class="text-muted">Try a different status filter.</p>
            </div>
        <?php else: ?>
            <?php foreach ($jobs as $j): ?>
                <div class="job-card">
                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                        <div class="job-title">
                            <?= htmlspecialchars($j['title'] ?: 'Untitled Job') ?>
                        </div>
                        <span class="badge-status badge-<?= htmlspecialchars($j['status']) ?>">
                            <?= ucwords(str_replace('_', ' ', $j['status'])) ?>
                        </span>
                    </div>

                    <div class="job-meta">
                        <?php if (!empty($j['category_name'])): ?>
                            <span><i class="fas fa-tag"></i><?= htmlspecialchars($j['category_name']) ?></span>
                        <?php endif; ?>
                        <?php if (!empty($j['client_name'])): ?>
                            <span><i class="fas fa-user"></i><?= htmlspecialchars($j['client_name']) ?></span>
                        <?php endif; ?>
                        <span><i class="fas fa-calendar"></i><?= date('M d, Y', strtotime($j['created_at'])) ?></span>
                    </div>

                    <?php if (!empty(trim((string)$j['description']))): ?>
                        <div class="job-desc"><?= htmlspecialchars($j['description']) ?></div>
                    <?php else: ?>
                        <div class="job-desc empty">No description provided.</div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>

<?php include 'footer.php'; ?>