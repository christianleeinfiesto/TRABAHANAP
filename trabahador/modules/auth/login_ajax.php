<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit;
}

$identifier = trim($_POST['login'] ?? $_POST['email'] ?? '');
$password = $_POST['password'] ?? '';
$redirect = trim($_POST['redirect'] ?? '');

if ($identifier === '' || $password === '') {
    echo json_encode(['success' => false, 'message' => 'Email/phone number and password are required.']);
    exit;
}

$user = null;

if (strpos($identifier, '@') !== false) {
    // ---- Login with email ----
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$identifier]);
    $found = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($found && password_verify($password, $found['password'])) {
        $user = $found;
    }
} else {
    // ---- Login with phone number ----
    // Accepts 09171234567, 9171234567, 639171234567, +63 917 123 4567, 0917-123-4567
    $digits = preg_replace('/\D/', '', $identifier);
    if (strlen($digits) === 12 && str_starts_with($digits, '63')) {
        $digits = '0' . substr($digits, 2);
    } elseif (strlen($digits) === 10 && str_starts_with($digits, '9')) {
        $digits = '0' . $digits;
    }

    if ($digits !== '') {
        $variants = [$digits];
        if (str_starts_with($digits, '0')) {
            $variants[] = '63' . substr($digits, 1);
        }
        $placeholders = implode(',', array_fill(0, count($variants), '?'));
        // Compare against the stored number with spaces, dashes and "+" removed
        $stmt = $pdo->prepare("
            SELECT * FROM users
            WHERE REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '+', '') IN ($placeholders)
        ");
        $stmt->execute($variants);

        // A phone number may belong to more than one account – accept only if exactly one password matches
        $matches = array_values(array_filter(
            $stmt->fetchAll(PDO::FETCH_ASSOC),
            fn($u) => password_verify($password, $u['password'])
        ));
        if (count($matches) === 1) {
            $user = $matches[0];
        } elseif (count($matches) > 1) {
            echo json_encode(['success' => false, 'message' => 'This phone number is linked to more than one account. Please log in with your email instead.']);
            exit;
        }
    }
}

if (!$user) {
    echo json_encode(['success' => false, 'message' => 'Invalid email/phone number or password.']);
    exit;
}

// Banned by an admin (e.g. after repeated reports)
if (!empty($user['is_banned'])) {
    echo json_encode(['success' => false, 'message' => 'This account has been suspended by the TrabaHanap admin after reports from other users were confirmed. Contact support if you think this is a mistake.']);
    exit;
}

// ==============================================
// REDIRECT LOGIC - CORRECTED PATHS
// ==============================================

$role = $user['role'];
// Correct path: modules/client/dashboard.php or modules/worker/dashboard.php
$roleDashboard = 'modules/' . $role . '/dashboard.php';
$finalRedirect = $roleDashboard;

if (!empty($redirect)) {
    // Only go back to a page inside this site that belongs to the user's role (or a shared page),
    // e.g. "modules/worker/view_job.php?id=5". Full URLs and other roles' pages are ignored.
    $path = ltrim(preg_replace('#^.*?(?=modules/)#', '', $redirect), '/');
    if (preg_match('#^modules/(' . preg_quote($role, '#') . '|shared)/[a-z_]+\.php(\?[A-Za-z0-9_=&%.\-]*)?(\#[A-Za-z0-9_\-]*)?$#', $path)) {
        $finalRedirect = $path;
    }
}

// ==============================================
// 2FA (SMS code via textbee) – password was correct, now ask for the code.
// Accounts without a valid PH mobile number can't receive SMS, so they skip this step.
// ==============================================
if (smsTwoFactorEnabled() && isPhMobile($user['phone'] ?? '')) {
    $_SESSION['pending_2fa'] = [
        'user_id'  => $user['id'],
        'phone'    => $user['phone'],
        'redirect' => $finalRedirect,
        'expires'  => time() + 600,   // whole login attempt: 10 minutes
        'attempts' => 0,
    ];
    if (!sendLoginCode($user['phone'])) {
        unset($_SESSION['pending_2fa']);
        echo json_encode(['success' => false, 'message' => 'Could not send the verification code by SMS. Please try again in a minute.']);
        exit;
    }

    echo json_encode([
        'success'      => true,
        'requires_2fa' => true,
        'message'      => 'We texted a 6-digit code to ' . maskPhone($user['phone']) . '.',
        'demo_code'    => $_SESSION['pending_2fa']['demo_code'] ?? null,
    ]);
    exit;
}

// Login success (2FA off)
completeLogin($user);
echo json_encode(['success' => true, 'message' => 'Login successful.', 'redirect' => $finalRedirect]);
exit;