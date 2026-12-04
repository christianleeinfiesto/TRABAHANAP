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
$categories = $pdo->query("SELECT id, name FROM service_categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$category_ids = array_map('intval', array_column($categories, 'id'));
$service_category_id = (int)($_POST['service_category_id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $full_name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $role = $_POST['role'] ?? '';
    $address = trim($_POST['address'] ?? '');

    // Validation
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if (!in_array($role, ['client', 'worker'], true)) {
        // Admin accounts are never created through public registration
        $error = "Please choose whether you are a client or a worker.";
    } elseif ($role === 'worker' && !in_array($service_category_id, $category_ids, true)) {
        $error = "Please choose the service you offer, so we can text you matching jobs.";
    } elseif ($full_name === '' || mb_strlen($full_name) > 100) {
        $error = "Please enter your full name (up to 100 characters).";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        $error = "Please enter a valid email address (up to 100 characters).";
    } elseif (strlen($password) < 6) {
        $error = "Your password must be at least 6 characters.";
    } elseif ($stmt->fetch()) {
        $error = "This email is already registered.";
    } elseif (phoneTakenByOther($pdo, $phone, 0)) {
        $error = "This phone number was registered by another account in the meantime. Please log in instead.";
    } else {
        $hashed = password_hash($password, PASSWORD_DEFAULT);

        try {
            // Save the account and (for workers) the worker profile together: both or neither
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO users (email, password, role, full_name, phone, address, is_verified, privacy_consent_at) VALUES (?, ?, ?, ?, ?, ?, 0, ?)");
            $stmt->execute([$email, $hashed, $role, $full_name, $phone, $address !== '' ? $address : null, $_SESSION['reg_consent_at']]);
            $user_id = (int)$pdo->lastInsertId();

            if ($role === 'worker') {
                // The service category decides which job offers the worker gets by SMS
                $pdo->prepare("INSERT INTO worker_profiles (user_id, service_category_id) VALUES (?, ?)")->execute([$user_id, $service_category_id]);
            }

            // Clean up verification table
            $pdo->prepare("DELETE FROM phone_verifications WHERE phone = ?")->execute([$phone]);
            $pdo->commit();

            // Log user in (new session id, like a normal login)
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user_id;
            $_SESSION['role'] = $role;
            $_SESSION['full_name'] = $full_name;

            // Clear temp sessions
            unset($_SESSION['reg_phone'], $_SESSION['reg_phone_verified'], $_SESSION['reg_consent_at']);

            header("Location: ../" . $role . "/dashboard.php");
            exit;

        } catch (PDOException $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            // Keep the real reason in the PHP error log (C:\xampp\php\logs\php_error_log) for debugging
            error_log('Registration failed for ' . $email . ': ' . $e->getMessage());
            $error = $e->getCode() === '23000'
                ? "This email or phone number is already registered. Please log in instead."
                : "Your account could not be saved. Please try again.";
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
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=5"></script>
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
                        <input type="text" name="full_name" class="form-control" maxlength="100" required value="<?= htmlspecialchars($_POST['full_name'] ?? '') ?>">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">I am a</label>
                        <select name="role" id="roleSelect" class="form-select" required>
                            <option value="client">Client (Hire)</option>
                            <option value="worker" <?= ($_POST['role'] ?? '') === 'worker' ? 'selected' : '' ?>>Worker (Offer services)</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3" id="categoryField" style="display: <?= ($_POST['role'] ?? '') === 'worker' ? 'block' : 'none' ?>;">
                    <label class="form-label">Service you offer</label>
                    <select name="service_category_id" id="categorySelect" class="form-select">
                        <option value="">Choose a category…</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int)$c['id'] ?>" <?= $service_category_id === (int)$c['id'] ? 'selected' : '' ?>><?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">Jobs in this category are texted to your verified number (<?= htmlspecialchars($phone) ?>) once an admin verifies your ID.</div>
                </div>
                <script>
                    (function () {
                        var role = document.getElementById('roleSelect'), field = document.getElementById('categoryField'), sel = document.getElementById('categorySelect');
                        function sync() { var w = role.value === 'worker'; field.style.display = w ? 'block' : 'none'; sel.required = w; }
                        role.addEventListener('change', sync); sync();
                    })();
                </script>
                <div class="mb-3">
                    <label class="form-label">Email Address</label>
                    <input type="email" name="email" class="form-control" required value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label">Password</label>
                    <input type="password" name="password" class="form-control" minlength="6" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Home Address</label>
                    <textarea name="address" class="form-control" rows="2"><?= htmlspecialchars($_POST['address'] ?? '') ?></textarea>
                </div>
                <button type="submit" class="btn btn-success w-100">Create Account</button>
            </form>
        </div>
    </div>
</body>
</html>