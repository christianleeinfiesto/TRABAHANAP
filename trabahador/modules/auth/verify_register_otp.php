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

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $entered_otp = trim($_POST['otp']);

    // Check OTP in DB
    $stmt = $pdo->prepare("SELECT id FROM phone_verifications WHERE phone = ? AND otp_code = ? AND expires_at > NOW() AND is_verified = 0");
    $stmt->execute([$phone, $entered_otp]);
    $verification = $stmt->fetch();

    if ($verification) {
        // Mark as verified
        $pdo->prepare("UPDATE phone_verifications SET is_verified = 1 WHERE id = ?")->execute([$verification['id']]);
        
        // Set session flag to allow final registration
        $_SESSION['reg_phone_verified'] = true;
        
        header("Location: complete_register.php");
        exit;
    } else {
        $error = "Invalid or expired OTP. Please try again.";
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Verify Phone – TrabaHanap</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=7">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=2"></script>
</head>
<body class="bg-light">
    <div class="container mt-5" style="max-width: 400px;">
        <div class="card p-4 shadow-sm text-center">
            <i class="fas fa-shield-alt text-success mb-3" style="font-size: 40px;"></i>
            <h4>Verify Your Number</h4>
            <p class="text-muted small">We sent a 6-digit code to <strong><?= htmlspecialchars($phone) ?></strong></p>
            
            <?php if($error): ?>
                <div class="alert alert-danger"><?= $error ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3">
                    <input type="text" name="otp" class="form-control form-control-lg text-center" 
                           placeholder="000000" maxlength="6" required autofocus 
                           style="letter-spacing: 10px; font-size: 24px;">
                </div>
                <button type="submit" class="btn btn-success w-100 mb-2">Verify Code</button>
                <a href="register.php" class="btn btn-outline-secondary w-100 btn-sm">Change Number</a>
            </form>
        </div>
    </div>
</body>
</html>