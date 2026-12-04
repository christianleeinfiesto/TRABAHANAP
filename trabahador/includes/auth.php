<?php
// No session_start() here – config.php already handles it

function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function requireLogin() {
    if (!isLoggedIn()) {
        // AJAX/JSON endpoints: answer 401 instead of redirecting to a page
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        if (($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest' || str_contains($accept, 'application/json')) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Your session has expired. Please log in again.']);
            exit;
        }
        // Login is a pop-up on the home page; come back to this page afterwards
        $here = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' ? ($_SERVER['REQUEST_URI'] ?? '') : '';
        header('Location: ' . BASE_URL . 'index.php?login=1' . ($here !== '' ? '&redirect=' . rawurlencode($here) : ''));
        exit;
    }

    // Sign out accounts that were banned or deleted while they were logged in
    global $pdo;
    if (isset($pdo)) {
        $s = $pdo->prepare("SELECT is_banned FROM users WHERE id = ?");
        $s->execute([$_SESSION['user_id']]);
        $banned = $s->fetchColumn();
        if ($banned === false || (int)$banned === 1) {
            $_SESSION = [];
            session_destroy();
            header('Location: ' . BASE_URL . 'index.php?' . ($banned === false ? 'removed=1' : 'banned=1'));
            exit;
        }
    }
}

function requireRole($role) {
    requireLogin();
    if ($_SESSION['role'] !== $role && $_SESSION['role'] !== 'admin') {
        header('Location: ' . BASE_URL . 'modules/' . $_SESSION['role'] . '/dashboard.php');
        exit;
    }
}

function getUser($pdo, $id) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/**
 * Start a logged-in session for this user.
 */
function completeLogin($user) {
    session_regenerate_id(true);
    unset($_SESSION['pending_2fa']);
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['role'] = $user['role'];
    $_SESSION['full_name'] = $user['full_name'];
}

/**
 * Clickable profile chip (photo + name + role) shown at the upper left of the navbar.
 * $href is the link to the user's profile page, relative to the current page.
 */
function navProfileChip($user, $href) {
    $name = $user['full_name'] ?? 'User';
    $role = ucfirst($user['role'] ?? '');
    $pic  = $user['profile_picture'] ?? '';
    $base = defined('BASE_URL') ? BASE_URL : '/trabahador/';

    if ($pic !== '' && file_exists(__DIR__ . '/../' . $pic)) {
        $avatar = '<img src="' . htmlspecialchars($base . $pic) . '" alt="" class="nav-profile-avatar">';
    } else {
        $initial = mb_strtoupper(mb_substr($name, 0, 1));
        $avatar = '<span class="nav-profile-avatar nav-profile-initial">' . htmlspecialchars($initial) . '</span>';
    }
    $badge = !empty($user['is_verified']) ? ' <i class="fas fa-check-circle" title="Verified"></i>' : '';

    return '<a href="' . htmlspecialchars($href) . '" class="nav-profile" title="View my profile">'
         . $avatar
         . '<span class="nav-profile-text">'
         . '<span class="nav-profile-name">' . htmlspecialchars($name) . $badge . '</span>'
         . '<span class="nav-profile-role">' . htmlspecialchars($role) . ' · View profile</span>'
         . '</span></a>';
}

function getUnreadCount($pdo, $user_id) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    return $stmt->fetchColumn();
}
?>