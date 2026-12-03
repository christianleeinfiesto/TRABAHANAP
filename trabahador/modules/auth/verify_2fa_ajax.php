<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$pending = $_SESSION['pending_2fa'] ?? null;

if (!$pending || $pending['expires'] < time()) {
    unset($_SESSION['pending_2fa']);
    echo json_encode(['success' => false, 'expired' => true, 'message' => 'Your login session expired. Please log in again.']);
    exit;
}

$action = $_POST['action'] ?? 'verify';

// ----------------------------------------------
// RESEND CODE (at most once every 60 seconds)
// ----------------------------------------------
if ($action === 'resend') {
    $wait = 60 - (time() - $pending['sent_at']);
    if ($wait > 0) {
        echo json_encode(['success' => false, 'message' => "Please wait {$wait} seconds before requesting a new code."]);
        exit;
    }
    if (!supabaseSendEmailOtp($pending['email'])) {
        echo json_encode(['success' => false, 'message' => 'Could not send a new code. Please try again later.']);
        exit;
    }
    $_SESSION['pending_2fa']['sent_at'] = time();
    $_SESSION['pending_2fa']['expires'] = time() + 600;
    echo json_encode(['success' => true, 'message' => 'A new code was sent to ' . maskEmail($pending['email']) . '.']);
    exit;
}

// ----------------------------------------------
// VERIFY CODE
// ----------------------------------------------
$code = preg_replace('/\D/', '', $_POST['code'] ?? '');

if (strlen($code) < 6 || strlen($code) > 10) {
    echo json_encode(['success' => false, 'message' => 'Please enter the code from your email.']);
    exit;
}

if ($pending['attempts'] >= 5) {
    unset($_SESSION['pending_2fa']);
    echo json_encode(['success' => false, 'expired' => true, 'message' => 'Too many wrong attempts. Please log in again.']);
    exit;
}

$_SESSION['pending_2fa']['attempts']++;

if (!supabaseVerifyEmailOtp($pending['email'], $code)) {
    $left = 5 - $_SESSION['pending_2fa']['attempts'];
    echo json_encode(['success' => false, 'message' => "Invalid or expired code. {$left} attempt(s) left."]);
    exit;
}

$user = getUser($pdo, $pending['user_id']);
if (!$user) {
    unset($_SESSION['pending_2fa']);
    echo json_encode(['success' => false, 'expired' => true, 'message' => 'Account not found. Please log in again.']);
    exit;
}

completeLogin($user);
echo json_encode(['success' => true, 'message' => 'Verified! Logging you in...', 'redirect' => $pending['redirect']]);
exit;
