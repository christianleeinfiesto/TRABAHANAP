<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('admin');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if (!$id) die("Invalid user ID.");

// Fetch user
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();
if (!$user) die("User not found.");

// Fetch worker profile if applicable
$profile = null;
if ($user['role'] === 'worker') {
    $p = $pdo->prepare("SELECT * FROM worker_profiles WHERE user_id = ?");
    $p->execute([$id]);
    $profile = $p->fetch();
}

// Get category name
$category_name = '';
if ($profile && $profile['service_category_id']) {
    $cat = $pdo->prepare("SELECT name FROM service_categories WHERE id = ?");
    $cat->execute([$profile['service_category_id']]);
    $category_name = $cat->fetchColumn();
}

// Stats
$jobs_posted = 0;
if ($user['role'] === 'client') {
    $c = $pdo->prepare("SELECT COUNT(*) FROM job_requests WHERE client_id = ?");
    $c->execute([$id]);
    $jobs_posted = $c->fetchColumn();
}
$applications = $bookings = 0;
if ($user['role'] === 'worker') {
    $a = $pdo->prepare("SELECT COUNT(*) FROM job_matches WHERE worker_id = ?");
    $a->execute([$id]);
    $applications = $a->fetchColumn();
    $b = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE worker_id = ? AND status='confirmed'");
    $b->execute([$id]);
    $bookings = $b->fetchColumn();
}

// Page setup
$page_title = 'User Profile';
$breadcrumb = 'Home / Users / Profile';

$page_css = "
    .profile-header { background: linear-gradient(135deg, #0f766e 0%, #115e59 100%); padding: 30px; border-radius: 6px 6px 0 0; color: #fff; }
    .profile-avatar { width: 130px; height: 130px; border-radius: 50%; border: 4px solid #fff; object-fit: cover; box-shadow: 0 6px 20px rgba(0,0,0,0.15); }
    .avatar-placeholder { width: 130px; height: 130px; border-radius: 50%; border: 4px solid #fff; background: rgba(255,255,255,0.15); display: flex; align-items: center; justify-content: center; font-size: 60px; color: #fff; box-shadow: 0 6px 20px rgba(0,0,0,0.15); }
    .stat-card { background: var(--th-surface); border-radius: 6px; padding: 15px 20px; box-shadow: 0 2px 10px rgba(0,0,0,0.04); text-align: center; }
    .stat-card .number { font-size: 26px; font-weight: 700; color: #0f766e; }
    .stat-card .label { font-size: 13px; color: var(--th-muted); }
    .info-section { background: var(--th-surface-2); border-radius: 6px; padding: 20px; margin-bottom: 20px; }
    .info-section h5 { font-weight: 600; color: var(--th-text); margin-bottom: 15px; border-bottom: 2px solid var(--th-border); padding-bottom: 8px; }
    .info-row { display: flex; flex-wrap: wrap; margin-bottom: 6px; }
    .info-label { font-weight: 600; color: var(--th-muted); width: 140px; flex-shrink: 0; }
    .info-value { color: var(--th-text); }
    .skill-badge { background: var(--th-surface-3); color: var(--th-text-2); padding: 4px 14px; border-radius: 6px; font-size: 13px; display: inline-block; margin: 2px 4px; }
    .badge-role { font-size: 1rem; padding: 0.5rem 1.2rem; }
    .badge-verified { font-size: 0.9rem; padding: 0.4rem 1rem; }
    .btn-back { border-radius: 6px; padding: 8px 24px; }
    .btn-danger { border-radius: 6px; padding: 8px 24px; }
    .profile-actions { margin-top: 20px; display: flex; gap: 10px; flex-wrap: wrap; }
";

$page_js = "
<script>
    document.querySelectorAll('.delete-btn').forEach(btn => {
        btn.addEventListener('click', function(e) {
            if (!confirm('Delete this user permanently?')) e.preventDefault();
        });
    });
</script>
";

include 'header.php';
?>

<!-- User Profile Card -->
<div class="card">
    <!-- Header with gradient -->
    <div class="profile-header d-flex align-items-center flex-wrap gap-4">
        <div>
            <?php if(!empty($user['profile_picture']) && file_exists('../../' . $user['profile_picture'])): ?>
                <img src="../../<?= htmlspecialchars($user['profile_picture']) ?>" class="profile-avatar" alt="Avatar">
            <?php else: ?>
                <div class="avatar-placeholder"><i class="fas fa-user"></i></div>
            <?php endif; ?>
        </div>
        <div class="flex-grow-1">
            <h2 class="mb-1"><?= htmlspecialchars($user['full_name']) ?></h2>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                <span class="badge badge-role bg-<?= $user['role']=='admin'?'danger':($user['role']=='worker'?'success':'primary') ?>">
                    <i class="fas fa-<?= $user['role']=='admin'?'user-shield':($user['role']=='worker'?'hard-hat':'user') ?> me-1"></i>
                    <?= ucfirst($user['role']) ?>
                </span>
                <?php if($user['is_verified']): ?>
                    <span class="badge badge-verified bg-success"><i class="fas fa-check-circle me-1"></i> Verified</span>
                <?php else: ?>
                    <span class="badge badge-verified bg-warning"><i class="fas fa-clock me-1"></i> Pending</span>
                <?php endif; ?>
                <span class="text-white-50">Joined <?= date('F d, Y', strtotime($user['created_at'])) ?></span>
            </div>
        </div>
    </div>

    <!-- Body -->
    <div class="card-body">
        <!-- Stats Row -->
        <div class="row g-3 mb-4">
            <div class="col-md-3 col-6">
                <div class="stat-card"><div class="number"><?= number_format($user['trust_score'],2) ?></div><div class="label">⭐ Trust Score</div></div>
            </div>
            <?php if($user['role'] === 'client'): ?>
                <div class="col-md-3 col-6">
                    <div class="stat-card"><div class="number"><?= $jobs_posted ?></div><div class="label">📋 Jobs Posted</div></div>
                </div>
            <?php endif; ?>
            <?php if($user['role'] === 'worker'): ?>
                <div class="col-md-3 col-6">
                    <div class="stat-card"><div class="number"><?= $applications ?></div><div class="label">📩 Applications</div></div>
                </div>
                <div class="col-md-3 col-6">
                    <div class="stat-card"><div class="number"><?= $bookings ?></div><div class="label">📅 Bookings</div></div>
                </div>
            <?php endif; ?>
            <div class="col-md-3 col-6">
                <div class="stat-card"><div class="number"><?= date('M d, Y', strtotime($user['created_at'])) ?></div><div class="label">📅 Joined</div></div>
            </div>
        </div>

        <!-- Personal Info -->
        <div class="info-section">
            <h5><i class="fas fa-id-card text-primary me-2"></i> Personal Information</h5>
            <div class="info-row"><span class="info-label">Email:</span><span class="info-value"><?= htmlspecialchars($user['email']) ?></span></div>
            <div class="info-row"><span class="info-label">Phone:</span><span class="info-value"><?= htmlspecialchars($user['phone'] ?? 'Not set') ?></span></div>
            <div class="info-row"><span class="info-label">Gender:</span><span class="info-value"><?= htmlspecialchars($user['gender'] ?? 'Rather not say') ?></span></div>
            <div class="info-row"><span class="info-label">Language:</span><span class="info-value"><?= normalizeLanguage($user['language'] ?? '') ?></span></div>
            <div class="info-row"><span class="info-label">Address:</span><span class="info-value"><?= htmlspecialchars($user['address'] ?? 'Not set') ?></span></div>
        </div>

        <!-- Worker Details (if worker) -->
        <?php if($user['role'] === 'worker' && $profile): ?>
        <div class="info-section" style="border-left: 4px solid #2dd4bf;">
            <h5><i class="fas fa-hard-hat text-success me-2"></i> Worker Details</h5>
            <div class="info-row"><span class="info-label">Category:</span><span class="info-value"><?= $category_name ?: 'Not set' ?></span></div>
            <div class="info-row">
                <span class="info-label">Skills:</span>
                <span class="info-value">
                    <?php if($profile['skills']): ?>
                        <?php $skills = array_map('trim', explode(',', $profile['skills'])); ?>
                        <?php foreach($skills as $s): ?>
                            <span class="skill-badge"><?= htmlspecialchars($s) ?></span>
                        <?php endforeach; ?>
                    <?php else: ?> Not set <?php endif; ?>
                </span>
            </div>
            <div class="info-row"><span class="info-label">Experience:</span><span class="info-value"><?= $profile['years_experience'] ?? 0 ?> years</span></div>
            <div class="info-row"><span class="info-label">Service Area:</span><span class="info-value"><?= htmlspecialchars($profile['service_area'] ?? 'Not set') ?></span></div>
            <div class="info-row"><span class="info-label">Availability:</span><span class="info-value"><?= htmlspecialchars($profile['availability'] ?? 'Not set') ?></span></div>
            <?php $vdocs = getVerificationDocs($user['verification_docs']); ?>
            <?php if ($vdocs): ?>
                <div class="info-row">
                    <span class="info-label">Verification Docs:</span>
                    <span class="info-value">
                        <a href="view_document.php?user=<?= (int)$user['id'] ?>&from=user" class="btn btn-sm btn-outline-primary">
                            <i class="fas fa-file-alt me-1"></i> View <?= count($vdocs) ?> Document<?= count($vdocs) > 1 ? 's' : '' ?>
                        </a>
                    </span>
                </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Action Buttons -->
        <div class="profile-actions">
            <a href="manage_users.php" class="btn btn-secondary btn-back"><i class="fas fa-arrow-left me-2"></i> Back to Users</a>
            <?php if($user['id'] != $_SESSION['user_id']): ?>
                <?php $js_name = htmlspecialchars(addslashes($user['full_name']), ENT_QUOTES); ?>
                <form method="POST" action="manage_users.php" class="d-inline-flex gap-2 flex-wrap">
                    <input type="hidden" name="user_id" value="<?= (int)$user['id'] ?>">
                    <?php if ($user['role'] !== 'admin'): ?>
                        <?php if (!empty($user['is_banned'])): ?>
                            <button type="submit" name="action" value="unban" class="btn btn-outline-success" onclick="return confirm('Unban <?= $js_name ?>?')"><i class="fas fa-unlock me-2"></i> Unban</button>
                        <?php else: ?>
                            <button type="submit" name="action" value="ban" class="btn btn-warning" onclick="return confirm('Ban <?= $js_name ?>? They will be signed out and cannot log in.')"><i class="fas fa-ban me-2"></i> Ban</button>
                        <?php endif; ?>
                    <?php endif; ?>
                    <button type="submit" name="action" value="delete" class="btn btn-danger delete-btn" onclick="return confirm('PERMANENTLY delete <?= $js_name ?> and all their jobs, messages and ratings? This cannot be undone.')"><i class="fas fa-trash me-2"></i> Delete User</button>
                </form>
            <?php else: ?>
                <button class="btn btn-secondary" disabled><i class="fas fa-user-shield me-2"></i> Cannot delete yourself</button>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>