<?php
session_start();
require_once '../../includes/config.php';

// If no phone in session, go back to step 1
if (!isset($_SESSION['reg_phone'])) {
    header("Location: register.php");
    exit;
}

$error = '';
$phone = $_SESSION['reg_phone'];

$info = '';
const REG_OTP_MAX_TRIES = 5;
const REG_OTP_RESEND_WAIT = 60;

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['resend'])) {
    // Send a fresh code (at most once a minute)
    $wait = REG_OTP_RESEND_WAIT - (time() - (int)($_SESSION['reg_otp_sent_at'] ?? 0));
    if ($wait > 0) {
        $error = "Please wait $wait seconds before asking for a new code.";
    } else {
        $otp = (string)random_int(100000, 999999);
        $pdo->prepare("DELETE FROM phone_verifications WHERE phone = ?")->execute([$phone]);
        $pdo->prepare("INSERT INTO phone_verifications (phone, otp_code, expires_at) VALUES (?, ?, ?)")
            ->execute([$phone, $otp, date('Y-m-d H:i:s', strtotime('+5 minutes'))]);
        $_SESSION['reg_otp_sent_at'] = time();
        $_SESSION['reg_otp_attempts'] = 0;
        if (sendSMS($phone, "Your TrabaHanap registration code is: $otp. Valid for 5 minutes. Do not share this code.") || smsDemoShowCode()) {
            $info = "A new code was sent to " . maskPhone($phone) . ".";
        } else {
            $error = "We couldn't send the code. Please try again in a minute.";
        }
    }
} elseif ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $entered_otp = preg_replace('/\D/', '', $_POST['otp'] ?? '');

    if ((int)($_SESSION['reg_otp_attempts'] ?? 0) >= REG_OTP_MAX_TRIES) {
        // Too many wrong guesses: the code is cancelled, a new one must be requested
        $pdo->prepare("DELETE FROM phone_verifications WHERE phone = ? AND is_verified = 0")->execute([$phone]);
        $error = "Too many wrong codes. Tap \"Send a new code\".";
    } else {
        $stmt = $pdo->prepare("SELECT id FROM phone_verifications WHERE phone = ? AND otp_code = ? AND expires_at > NOW() AND is_verified = 0");
        $stmt->execute([$phone, $entered_otp]);
        $verification = $stmt->fetch();

        if ($verification) {
            $pdo->prepare("UPDATE phone_verifications SET is_verified = 1 WHERE id = ?")->execute([$verification['id']]);
            $_SESSION['reg_phone_verified'] = true;   // allows the final registration step
            unset($_SESSION['reg_otp_attempts']);
            header("Location: complete_register.php");
            exit;
        }
        $_SESSION['reg_otp_attempts'] = (int)($_SESSION['reg_otp_attempts'] ?? 0) + 1;
        $left = REG_OTP_MAX_TRIES - $_SESSION['reg_otp_attempts'];
        $error = "Invalid or expired code. " . ($left > 0 ? "$left tries left." : "Tap \"Send a new code\".");
    }
}
$resend_wait = max(0, REG_OTP_RESEND_WAIT - (time() - (int)($_SESSION['reg_otp_sent_at'] ?? 0)));

// Demo backup (SMS_DEMO_SHOW_CODE): show the current code in case the SMS doesn't arrive
$demo_code = null;
if (smsDemoShowCode()) {
    $d = $pdo->prepare("SELECT otp_code FROM phone_verifications WHERE phone = ? AND expires_at > NOW() AND is_verified = 0 ORDER BY id DESC LIMIT 1");
    $d->execute([$phone]);
    $demo_code = $d->fetchColumn() ?: null;
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Verify Phone – TrabaHanap</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=5"></script>
</head>
<body class="bg-light">
    <div class="container mt-5" style="max-width: 400px;">
        <div class="card p-4 shadow-sm text-center">
            <i class="fas fa-shield-alt text-success mb-3" style="font-size: 40px;"></i>
            <h4>Verify Your Number</h4>
            <p class="text-muted small">We sent a 6-digit code to <strong><?= htmlspecialchars($phone) ?></strong></p>
            
            <?php if($error): ?>
                <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            <?php if($info): ?>
                <div class="alert alert-success"><?= htmlspecialchars($info) ?></div>
            <?php endif; ?>
            <?php if ($demo_code): ?>
                <div class="alert alert-warning small py-2"><i class="fas fa-flask me-1"></i> Demo mode – SMS backup code: <strong><?= htmlspecialchars($demo_code) ?></strong></div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3">
                    <input type="text" name="otp" class="form-control form-control-lg text-center"
                           placeholder="000000" maxlength="6" required autofocus inputmode="numeric" autocomplete="one-time-code"
                           style="letter-spacing: 10px; font-size: 24px;">
                </div>
                <button type="submit" class="btn btn-success w-100 mb-2">Verify Code</button>
                <a href="register.php" class="btn btn-outline-secondary w-100 btn-sm">Change Number</a>
            </form>
            <form method="POST" class="mt-2">
                <button type="submit" name="resend" value="1" class="btn btn-link btn-sm" id="resendBtn"
                        data-wait="<?= (int)$resend_wait ?>" <?= $resend_wait > 0 ? 'disabled' : '' ?>>Send a new code</button>
            </form>
            <script>
                (function () {
                    var b = document.getElementById('resendBtn'), w = parseInt(b.dataset.wait, 10) || 0, label = b.textContent;
                    (function tick() {
                        if (w <= 0) { b.disabled = false; b.textContent = label; return; }
                        b.textContent = label + ' (' + w + 's)'; w--; setTimeout(tick, 1000);
                    })();
                })();
            </script>
        </div>
    </div>
</body>
</html>