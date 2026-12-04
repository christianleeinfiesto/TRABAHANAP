<?php
session_start();
require_once '../../includes/config.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $phone = trim($_POST['phone']);

    if (empty($_POST['privacy_consent'])) {
        $error = "Please agree to the Privacy Notice to create an account.";
    // Simple validation for PH numbers (starts with 09 or +639)
    } elseif (!preg_match('/^(09|\+639)\d{9}$/', $phone)) {
        $error = "Please enter a valid Philippine mobile number (e.g., 09123456789).";
    } else {
        // Check if phone already exists in the users table
        // (format-insensitive: 0917… and +63917… are the same number)
        if (phoneTakenByOther($pdo, $phone, 0)) {
            $error = "This phone number is already registered. Please login.";
        } elseif (($_SESSION['reg_phone'] ?? '') === $phone && time() - (int)($_SESSION['reg_otp_sent_at'] ?? 0) < 60) {
            // Same number submitted again within a minute: reuse the code already sent
            header("Location: verify_register_otp.php");
            exit;
        } else {
            // Generate OTP
            $otp = (string)random_int(100000, 999999);   // cryptographically secure
            $expires_at = date('Y-m-d H:i:s', strtotime('+5 minutes'));

            // Save to DB (Delete old ones for this phone first)
            $pdo->prepare("DELETE FROM phone_verifications WHERE phone = ?")->execute([$phone]);
            $stmt = $pdo->prepare("INSERT INTO phone_verifications (phone, otp_code, expires_at) VALUES (?, ?, ?)");
            $stmt->execute([$phone, $otp, $expires_at]);

            // Send SMS
            $message = "Your TrabaHanap registration code is: $otp. Valid for 5 minutes. Do not share this code.";
            $sent = sendSMS($phone, $message);

            if (!$sent && smsConfigured() && !smsDemoShowCode()) {
                $error = "We couldn't send the code to that number. Please check it and try again.";
            } else {
                // Store in session and move to step 2
                $_SESSION['reg_phone'] = $phone;
                $_SESSION['reg_consent_at'] = date('Y-m-d H:i:s');
                $_SESSION['reg_otp_sent_at'] = time();
                $_SESSION['reg_otp_attempts'] = 0;
                unset($_SESSION['reg_phone_verified']);   // a new number must be verified again
                header("Location: verify_register_otp.php");
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Register – Step 1</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=5"></script>
</head>
<body class="bg-light">
    <div class="container mt-5" style="max-width: 400px;">
        <div class="card p-4 shadow-sm text-center">
            <i class="fas fa-mobile-alt text-success mb-3" style="font-size: 40px;"></i>
            <h4>Create an Account</h4>
            <p class="text-muted small">Enter your mobile number to get started.</p>
            
            <?php if($error): ?>
                <div class="alert alert-danger"><?= $error ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="mb-3 text-start">
                    <label class="form-label fw-bold">Phone Number</label>
                    <input type="text" name="phone" class="form-control form-control-lg" placeholder="09123456789" value="<?= htmlspecialchars($_POST['phone'] ?? '') ?>" required autofocus>
                </div>
                <div class="form-check text-start mb-3 small">
                    <input class="form-check-input" type="checkbox" name="privacy_consent" id="privacy_consent" value="1" required <?= !empty($_POST['privacy_consent']) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="privacy_consent">
                        I have read the <a href="privacy.php" target="_blank">Privacy Notice</a> and agree that TrabaHanap may collect and use my personal information as described there.
                    </label>
                </div>
                <button type="submit" class="btn btn-success w-100">Send Verification Code</button>
                <p class="mt-3 mb-0"><a href="../../index.php?login=1" class="text-decoration-none">Already have an account? Login</a></p>
            </form>
        </div>
    </div>
</body>
</html>