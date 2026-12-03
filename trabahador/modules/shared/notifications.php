<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();

$user_id = $_SESSION['user_id'];

// Mark all as read if requested
if (isset($_GET['mark_all_read'])) {
    markAllNotificationsRead($pdo, $user_id);
    header("Location: notifications.php");
    exit;
}

// Mark single as read
if (isset($_GET['mark_read']) && is_numeric($_GET['mark_read'])) {
    markNotificationRead($pdo, $_GET['mark_read'], $user_id);
    header("Location: notifications.php");
    exit;
}

// Open a notification: mark it read, then go to the page it is about
if (isset($_GET['open']) && is_numeric($_GET['open'])) {
    $s = $pdo->prepare("SELECT * FROM notifications WHERE id = ? AND user_id = ?");
    $s->execute([(int)$_GET['open'], $user_id]);
    $n = $s->fetch(PDO::FETCH_ASSOC);
    if ($n) {
        markNotificationRead($pdo, $n['id'], $user_id);
        $target = notificationTarget($n, $_SESSION['role'] ?? '');
        if ($target) {
            header("Location: " . (defined('BASE_URL') ? BASE_URL : '/trabahador/') . $target);
            exit;
        }
    }
    header("Location: notifications.php");
    exit;
}

// Get all notifications
$stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC");
$stmt->execute([$user_id]);
$notifications = $stmt->fetchAll();

$unread_count = getUnreadNotifications($pdo, $user_id);
?>
<!DOCTYPE html>
<html>
<head>
    <title>Notifications – TrabaHanap</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .notif-panel {
            background: var(--th-surface);   /* white in light mode, dark card in dark mode */
            border: 1px solid var(--th-border);
            border-radius: 6px;
            padding: 20px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
        }
        @media (max-width: 576px) { .notif-panel { padding: 14px; } }
        .notif-panel h4 { margin: 0; }
        .notification-item { background: var(--th-surface); border: 1px solid var(--th-border); }
        .notification-item { transition: all 0.3s ease; border-left: 4px solid transparent; }
        .notification-item.unread { background-color: var(--th-brand-soft); border-left-color: #0f766e; }
        .notification-item:hover { background-color: var(--th-surface-2); }
        .notification-item.clickable { position: relative; cursor: pointer; }
        .notification-item.clickable:hover { border-color: rgba(15, 118, 110,0.6); box-shadow: 0 4px 14px rgba(0,0,0,0.06); }
        .notification-item .mark-btn { position: relative; z-index: 2; }   /* stays clickable above the card link */
        .notification-badge { font-size: 12px; padding: 3px 8px; border-radius: 6px; }
        .notification-time { font-size: 12px; color: var(--th-muted); }
        .type-badge { font-size: 11px; padding: 2px 8px; border-radius: 6px; }
    </style>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=3"></script>
</head>
<body>

    <div class="container mt-3">
        <a href="javascript:history.back()" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left me-2"></i> Back</a>
    </div>

    <div class="container mt-3" style="max-width:800px;">
      <div class="notif-panel">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <h4>
                🔔 Notifications
                <?php if($unread_count > 0): ?>
                    <span class="badge bg-danger notification-badge"><?= $unread_count ?> unread</span>
                <?php endif; ?>
            </h4>
            <?php if($unread_count > 0): ?>
                <a href="?mark_all_read=1" class="btn btn-sm btn-outline-success" onclick="return confirm('Mark all as read?')">✅ Mark all as read</a>
            <?php endif; ?>
        </div>

        <?php if(count($notifications) == 0): ?>
            <div class="alert alert-info text-center py-4">
                <h5>📭 No notifications yet</h5>
                <p class="text-muted">When you receive notifications, they'll appear here.</p>
            </div>
        <?php else: ?>
            <?php foreach($notifications as $n): ?>
                <?php $target = notificationTarget($n, $_SESSION['role'] ?? ''); ?>
                <div class="notification-item p-3 mb-2 rounded <?= $n['is_read'] ? '' : 'unread' ?> <?= $target ? 'clickable' : '' ?>">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <h6 class="mb-1">
                                <?php if ($target): ?>
                                    <a href="?open=<?= (int)$n['id'] ?>" class="stretched-link text-reset text-decoration-none"><?= htmlspecialchars($n['title']) ?></a>
                                <?php else: ?>
                                    <?= htmlspecialchars($n['title']) ?>
                                <?php endif; ?>
                                <?php if(!$n['is_read']): ?>
                                    <span class="badge bg-success ms-2">New</span>
                                <?php endif; ?>
                            </h6>
                            <p class="mb-1"><?= htmlspecialchars($n['content']) ?></p>
                            <div class="d-flex gap-2 align-items-center">
                                <span class="type-badge bg-secondary text-white">
                                    <?= str_replace('_', ' ', ucfirst($n['type'])) ?>
                                </span>
                                <span class="notification-time"><?= date('M d, Y h:i A', strtotime($n['created_at'])) ?></span>
                            </div>
                        </div>
                        <?php if(!$n['is_read']): ?>
                            <a href="?mark_read=<?= $n['id'] ?>" class="btn btn-sm btn-outline-secondary mark-btn">Mark read</a>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>