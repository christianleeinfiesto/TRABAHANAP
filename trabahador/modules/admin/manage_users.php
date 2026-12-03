<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('admin');

$role_filter = $_GET['role'] ?? 'all';
if (!in_array($role_filter, ['all', 'client', 'worker', 'admin'], true)) $role_filter = 'all';

// Handle delete / ban / unban (POST, confirmed in the browser)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['delete', 'ban', 'unban'], true)) {
    $id = (int)($_POST['user_id'] ?? 0);
    $who = getUser($pdo, $id);
    $name = $who['full_name'] ?? ('User #' . $id);
    if ($_POST['action'] === 'delete') {
        $result = deleteUserAccount($pdo, $id, $_SESSION['user_id'], 'Deleted from Manage Users');
        $ok_msg = "$name was deleted.";
    } else {
        $result = setUserBan($pdo, $id, $_SESSION['user_id'], $_POST['action'] === 'ban', $_POST['action'] === 'ban' ? 'Banned from Manage Users' : '');
        $ok_msg = $_POST['action'] === 'ban' ? "$name was banned and can no longer log in." : "$name was unbanned.";
    }
    $_SESSION[$result === true ? 'success' : 'error'] = $result === true ? $ok_msg : $result;
    header("Location: manage_users.php" . ($role_filter !== 'all' ? '?role=' . $role_filter : ''));
    exit;
}

// Build query
$sql = "SELECT id, full_name, email, role, is_verified, is_banned, trust_score, profile_picture, created_at FROM users";
$params = [];
if ($role_filter !== 'all') {
    $sql .= " WHERE role = ?";
    $params[] = $role_filter;
}
$sql .= " ORDER BY created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

$page_title = 'Manage Users';
$breadcrumb = 'Home / Users';

// Page-specific CSS (layout is handled by header.php — no overrides here)
$page_css = "
    /* ---- Search Box ---- */
    .search-box { max-width: 400px; }
    .search-box input {
        border-radius: 6px;
        padding-left: 40px;
        border: 2px solid var(--th-border);
        transition: 0.2s;
        background: var(--th-surface-2);
    }
    .search-box input:focus {
        border-color: #0f766e;
        box-shadow: 0 0 0 0.2rem rgba(15, 118, 110,0.15);
        background: var(--th-surface);
    }
    .search-box .search-icon {
        position: absolute;
        left: 15px;
        top: 50%;
        transform: translateY(-50%);
        color: #aaa;
    }

    /* ---- Filter Buttons ---- */
    .filter-group { display: flex; flex-wrap: wrap; gap: 6px; }
    .filter-btn {
        border-radius: 6px;
        padding: 6px 20px;
        font-size: 14px;
        border: 1px solid var(--th-border);
        background: var(--th-surface);
        color: var(--th-text);
        transition: 0.3s;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
    }
    .filter-btn i { margin-right: 6px; }
    .filter-btn:hover {
        border-color: #0f766e;
        color: #0f766e;
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(15, 118, 110,0.15);
    }
    .filter-btn.active {
        background: #0f766e;
        color: #fff;
        border-color: #0f766e;
        box-shadow: 0 4px 12px rgba(15, 118, 110,0.3);
    }

    /* ---- Table Avatars ---- */
    .table-avatar {
        width: 42px; height: 42px; border-radius: 50%;
        object-fit: cover; border: 2px solid #fff;
        box-shadow: 0 2px 6px rgba(0,0,0,0.08);
    }
    .avatar-placeholder {
        width: 42px; height: 42px; border-radius: 50%;
        background: var(--th-surface-3);
        display: inline-flex; align-items: center; justify-content: center;
        color: var(--th-muted); border: 2px solid var(--th-surface);
        box-shadow: 0 2px 6px rgba(0,0,0,0.08);
    }

    /* ---- Badges ---- */
    .badge-role {
        padding: 6px 16px; font-weight: 600;
        border-radius: 6px; letter-spacing: 0.3px;
    }
    .badge-role i { margin-right: 4px; }

    .badge-verified {
        padding: 6px 14px; font-weight: 600; border-radius: 6px;
    }
    .badge-verified i { margin-right: 4px; }

    /* ---- Table ---- */
    /* Cells take the row colour below; text follows light/dark mode */
    .table { --bs-table-bg: transparent; --bs-table-color: var(--th-text); --bs-table-hover-bg: transparent; color: var(--th-text); }
    .table thead th {
        background: var(--th-surface-2);
        border-bottom: 2px solid var(--th-border);
        font-weight: 700;
        color: var(--th-text-2);
        text-transform: uppercase;
        font-size: 12px;
        letter-spacing: 0.5px;
        padding: 14px 8px;
        white-space: nowrap;
    }
    .table tbody tr { background: var(--th-surface); transition: background 0.15s; border-left: 3px solid transparent; }
    .table tbody tr:nth-child(even) { background: var(--th-surface-2); }
    .table tbody tr:hover,
    .table tbody tr:nth-child(even):hover { background: var(--th-brand-soft); border-left-color: #0f766e; }
    .table tbody td { color: var(--th-text); }
    .table td { padding: 14px 8px; vertical-align: middle; border-bottom: 1px solid var(--th-border); }

    .action-btn { padding: 4px 12px; font-size: 14px; border-radius: 6px; transition: 0.2s; }
    .action-btn:hover { transform: scale(1.05); }

    .trust-score { font-weight: 700; color: #0f766e; }
    .trust-score.high { color: #2dd4bf; }
    .trust-score.medium { color: #f6c23e; }
    .trust-score.low { color: #e74a3b; }

    .empty-state { padding: 50px 0; text-align: center; }
    .empty-state i { font-size: 56px; color: #d1d9e6; margin-bottom: 15px; }
    .empty-state h5 { color: var(--th-text-2); }

    /* ---- Card ---- */
    .card {
        background: var(--th-surface);
        border-radius: 6px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        overflow: hidden;
    }
    .card-header-custom {
        background: linear-gradient(135deg, #0f766e, #115e59);
        padding: 16px 20px;
        color: #fff;
    }
    .card-header-custom h5 { margin: 0; font-weight: 600; }
    .card-header-custom h5 i { margin-right: 10px; }
";

// Custom JS for live search
$page_js = "
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const searchInput = document.getElementById('liveSearch');
        const tableRows = document.querySelectorAll('#userTable tbody tr');

        searchInput.addEventListener('keyup', function() {
            const query = this.value.toLowerCase().trim();
            tableRows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
        });
    });
</script>
";

include 'header.php';
?>

<!-- Alerts -->
<?php if(isset($_SESSION['success'])): ?>
    <div class="alert alert-success alert-dismissible fade show"><?= $_SESSION['success']; unset($_SESSION['success']); ?></div>
<?php endif; ?>
<?php if(isset($_SESSION['error'])): ?>
    <div class="alert alert-danger alert-dismissible fade show"><?= $_SESSION['error']; unset($_SESSION['error']); ?></div>
<?php endif; ?>

<!-- Filter Buttons + Search -->
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div class="filter-group">
        <a href="?role=all" class="filter-btn <?= $role_filter=='all'?'active':'' ?>"><i class="fas fa-users"></i> All</a>
        <a href="?role=client" class="filter-btn <?= $role_filter=='client'?'active':'' ?>"><i class="fas fa-user-circle"></i> Clients</a>
        <a href="?role=worker" class="filter-btn <?= $role_filter=='worker'?'active':'' ?>"><i class="fas fa-hard-hat"></i> Workers</a>
        <a href="?role=admin" class="filter-btn <?= $role_filter=='admin'?'active':'' ?>"><i class="fas fa-user-shield"></i> Admins</a>
    </div>
    <div class="search-box position-relative">
        <span class="search-icon"><i class="fas fa-search"></i></span>
        <input type="text" id="liveSearch" class="form-control" placeholder="Search users...">
    </div>
</div>

<!-- User Table -->
<div class="card">
    <div class="card-header-custom">
        <h5><i class="fas fa-user-friends"></i> User List (<?= count($users) ?> total)</h5>
    </div>
    <div class="table-responsive">
        <table class="table table-hover" id="userTable">
            <thead>
                <tr>
                    <th>Avatar</th>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Verified</th>
                    <th>Trust</th>
                    <th>Joined</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if(empty($users)): ?>
                    <tr><td colspan="8">
                        <div class="empty-state">
                            <i class="fas fa-user-slash"></i>
                            <h5>No users found</h5>
                            <p class="text-muted">Try adjusting the filter or search.</p>
                        </div>
                    </td></tr>
                <?php else: ?>
                    <?php foreach($users as $u): 
                        $trust = $u['trust_score'];
                        $trust_class = $trust >= 4 ? 'high' : ($trust >= 2.5 ? 'medium' : 'low');
                    ?>
                    <tr>
                        <td>
                            <?php if(!empty($u['profile_picture']) && file_exists('../../' . $u['profile_picture'])): ?>
                                <img src="../../<?= htmlspecialchars($u['profile_picture']) ?>" class="table-avatar" alt="Avatar">
                            <?php else: ?>
                                <span class="avatar-placeholder"><i class="fas fa-user"></i></span>
                            <?php endif; ?>
                        </td>
                        <td><strong><?= htmlspecialchars($u['full_name']) ?></strong></td>
                        <td><?= htmlspecialchars($u['email']) ?></td>
                        <td>
                            <span class="badge badge-role <?= $u['role']=='admin' ? 'bg-danger' : ($u['role']=='worker' ? 'bg-success' : 'bg-primary') ?>">
                                <i class="fas fa-<?= $u['role']=='admin' ? 'user-shield' : ($u['role']=='worker' ? 'hard-hat' : 'user') ?>"></i>
                                <?= ucfirst($u['role']) ?>
                            </span>
                        </td>
                        <td>
                            <?php if (!empty($u['is_banned'])): ?>
                                <span class="badge badge-verified bg-danger"><i class="fas fa-ban"></i> Banned</span>
                            <?php elseif($u['is_verified']): ?>
                                <span class="badge badge-verified bg-success"><i class="fas fa-check-circle"></i> Verified</span>
                            <?php else: ?>
                                <span class="badge badge-verified bg-warning"><i class="fas fa-clock"></i> Pending</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="trust-score <?= $trust_class ?>"><?= number_format($trust, 2) ?></span>
                        </td>
                        <td><?= date('M d, Y', strtotime($u['created_at'])) ?></td>
                        <td>
                            <a href="view_user.php?id=<?= $u['id'] ?>" class="btn btn-sm btn-outline-primary action-btn" title="View Profile">
                                <i class="fas fa-eye"></i>
                            </a>
                            <?php if($u['id'] != $_SESSION['user_id']): ?>
                                <?php $js_name = htmlspecialchars(addslashes($u['full_name']), ENT_QUOTES); ?>
                                <form method="POST" class="d-inline">
                                    <input type="hidden" name="user_id" value="<?= (int)$u['id'] ?>">
                                    <?php if ($u['role'] !== 'admin'): ?>
                                        <?php if (!empty($u['is_banned'])): ?>
                                            <button type="submit" name="action" value="unban" class="btn btn-sm btn-outline-success action-btn" title="Unban"
                                                    onclick="return confirm('Unban <?= $js_name ?>?')"><i class="fas fa-unlock"></i></button>
                                        <?php else: ?>
                                            <button type="submit" name="action" value="ban" class="btn btn-sm btn-outline-warning action-btn" title="Ban"
                                                    onclick="return confirm('Ban <?= $js_name ?>? They will be signed out and cannot log in.')"><i class="fas fa-ban"></i></button>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                    <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger action-btn delete-btn" title="Delete"
                                            onclick="return confirm('PERMANENTLY delete <?= $js_name ?> and all their jobs, messages and ratings? This cannot be undone.')"><i class="fas fa-trash"></i></button>
                                </form>
                            <?php else: ?>
                                <span class="text-muted" title="You cannot delete yourself">
                                    <i class="fas fa-user-shield"></i>
                                </span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php include 'footer.php'; ?>