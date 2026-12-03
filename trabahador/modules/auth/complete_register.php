<?php
session_start();
require_once '../../includes/config.php';

// Ensure user passed Step 1 & 2
if (!isset($_SESSION['reg_phone']) || !isset($_SESSION['reg_phone_verified']) || empty($_SESSION['reg_consent_at'])) {
    header("Location: register.php");
    exit;
}

$phone = $_SESSION['reg_phone'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $full_name = trim($_POST['full_name']);
    $email = trim($_POST['email']);
    $password = $_POST['password'];
    $role = $_POST['role'];
    $address = trim($_POST['address']);

    // Validation
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if (!in_array($role, ['client', 'worker'], true)) {
        // Admin accounts are never created through public registration
        $error = "Please choose whether you are a client or a worker.";
    } elseif ($stmt->fetch()) {
        $error = "This email is already registered.";
    } else {
        $hashed = password_hash($password, PASSWORD_DEFAULT);

        try {
            $stmt = $pdo->prepare("INSERT INTO users (email, password, role, full_name, phone, address, is_verified, privacy_consent_at) VALUES (?, ?, ?, ?, ?, ?, 0, ?)");
            $stmt->execute([$email, $hashed, $role, $full_name, $phone, $address, $_SESSION['reg_consent_at']]);
            $user_id = $pdo->lastInsertId();

            if ($role === 'worker') {
                $pdo->prepare("INSERT INTO worker_profiles (user_id) VALUES (?)")->execute([$user_id]);
            }

            // Clean up verification table
            $pdo->prepare("DELETE FROM phone_verifications WHERE phone = ?")->execute([$phone]);

            // Log user in
            $_SESSION['user_id'] = $user_id;
            $_SESSION['role'] = $role;
            $_SESSION['full_name'] = $full_name;

            // Clear temp sessions
            unset($_SESSION['reg_phone'], $_SESSION['reg_phone_verified'], $_SESSION['reg_consent_at']);

            header("Location: ../" . $role . "/dashboard.php");
            exit;

        } catch (PDOException $e) {
            $error = "Database error. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Complete Registration – TrabaHanap</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=3"></script>
</head>
<body class="bg-light">
    <div class="container mt-5" style="max-width: 500px;">
        <div class="card p-4 shadow-sm">
            <h4 class="text-center mb-3">Complete Your Profile</h4>
            <p class="text-center text-muted small mb-4">Phone <strong><?= htmlspecialchars($phone) ?></strong> is verified ✅</p>
            
            <?php if($error): ?>
                <div class="alert alert-danger"><?= $error ?></div>
            <?php endif; ?>

            <form method="POST">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Full Name</label>
                        <input type="text" name="full_name" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">I am a</label>
                        <select name="role" class="form-select" required>
                            <option value="client">Client (Hire)</option>
                            <option value="worker">Worker (Offer services)</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Email Address</label>
                    <input type="email" name="email" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-control" minlength="6" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Home Address</label>
                    <textarea name="address" class="form-control" rows="2"></textarea>
                </div>
                <button type="submit" class="btn btn-success w-100">Create Account</button>
            </form>
        </div>
    </div>
</body>
</html>