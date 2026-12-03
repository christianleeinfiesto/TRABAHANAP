<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('worker');

$user = getUser($pdo, $_SESSION['user_id']);
$profile = $pdo->prepare("SELECT * FROM worker_profiles WHERE user_id = ?");
$profile->execute([$_SESSION['user_id']]);
$profile = $profile->fetch(PDO::FETCH_ASSOC);

// Convert the stored JSON string into an array of documents
$verification_docs_raw = $user['verification_docs'] ?? '';
$docs = [];
if (!empty($verification_docs_raw)) {
    $decoded = json_decode($verification_docs_raw, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        $docs = $decoded;
    } else {
        $docs = [$verification_docs_raw]; // Fallback for old single string format
    }
}

// ================================================
// HANDLE DELETE VERIFICATION DOCUMENT
// ================================================
if (isset($_GET['delete_doc']) && isset($_GET['file'])) {
    $file_to_delete = urldecode($_GET['file']);
    $key = array_search($file_to_delete, $docs);
    
    if ($key !== false) {
        if (file_exists('../../' . $file_to_delete)) unlink('../../' . $file_to_delete);
        unset($docs[$key]);
        $docs = array_values($docs); // Re-index array
        
        $new_json = empty($docs) ? NULL : json_encode($docs);
        $pdo->prepare("UPDATE users SET verification_docs = ?, is_verified = 0 WHERE id = ?")->execute([$new_json, $_SESSION['user_id']]);
        $_SESSION['success'] = "Document deleted successfully.";
    }
    header("Location: profile.php");
    exit;
}

// ================================================
// HANDLE PROFILE UPDATE
// ================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $full_name = trim($_POST['full_name']);
    $gender = $_POST['gender'];
    $phone = trim($_POST['phone']);
    $home_address = trim($_POST['home_address']);
    $work_address = trim($_POST['work_address']);
    $language = in_array($_POST['language'] ?? '', ['English', 'Tagalog'], true) ? $_POST['language'] : 'English';
    $skills = trim($_POST['skills']);
    $years_experience = (int)$_POST['years_experience'];
    $availability = trim($_POST['availability']);

    $stmt = $pdo->prepare("UPDATE users SET full_name = ?, phone = ?, address = ? WHERE id = ?");
    $stmt->execute([$full_name, $phone, $home_address, $_SESSION['user_id']]);

    $stmt = $pdo->prepare("UPDATE worker_profiles SET skills = ?, years_experience = ?, service_area = ?, availability = ?, gender = ?, language = ? WHERE user_id = ?");
    $stmt->execute([$skills, $years_experience, $work_address, $availability, $gender, $language, $_SESSION['user_id']]);

    $_SESSION['success'] = "Profile updated successfully!";
    header("Location: profile.php");
    exit;
}

// ================================================
// HANDLE SECURITY UPDATE (Email & Password)
// ================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_security'])) {
    $new_email = trim($_POST['new_email']);
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    $errors = [];
    
    // Check if current password is correct
    if (!password_verify($current_password, $user['password'])) {
        $errors[] = "Incorrect current password.";
    }
    
    // If changing email, check if it's already taken
    if ($new_email !== $user['email']) {
        if (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = "Invalid email format.";
        } else {
            $check = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $check->execute([$new_email, $_SESSION['user_id']]);
            if ($check->fetch()) {
                $errors[] = "Email is already in use by another account.";
            }
        }
    }
    
    // If changing password, validate it
    if (!empty($new_password)) {
        if (strlen($new_password) < 6) {
            $errors[] = "New password must be at least 6 characters.";
        } elseif ($new_password !== $confirm_password) {
            $errors[] = "New passwords do not match.";
        }
    }
    
    if (empty($errors)) {
        // Update Email
        if ($new_email !== $user['email']) {
            $stmt = $pdo->prepare("UPDATE users SET email = ? WHERE id = ?");
            $stmt->execute([$new_email, $_SESSION['user_id']]);
        }
        
        // Update Password
        if (!empty($new_password)) {
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE id = ?");
            $stmt->execute([$hashed, $_SESSION['user_id']]);
        }
        
        $_SESSION['success'] = "Updated successfully!";
        header("Location: profile.php");
        exit;
    } else {
        $_SESSION['security_error'] = implode('<br>', $errors);
        header("Location: profile.php");
        exit;
    }
}

// ================================================
// HANDLE PROFILE PICTURE UPLOAD
// ================================================
if (isset($_GET['upload_photo']) && $_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['profile_picture'])) {
    $target_dir = '../../assets/uploads/profile/';
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }
    $file_extension = strtolower(pathinfo($_FILES['profile_picture']['name'], PATHINFO_EXTENSION));
    $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
    if (in_array($file_extension, $allowed_extensions)) {
        $new_filename = 'profile_' . $_SESSION['user_id'] . '.' . $file_extension;
        $target_file = $target_dir . $new_filename;
        if (move_uploaded_file($_FILES['profile_picture']['tmp_name'], $target_file)) {
            $stmt = $pdo->prepare("UPDATE users SET profile_picture = ? WHERE id = ?");
            $stmt->execute(['assets/uploads/profile/' . $new_filename, $_SESSION['user_id']]);
            $_SESSION['success'] = "Profile picture updated!";
        } else {
            $_SESSION['error'] = "Failed to upload image.";
        }
    } else {
        $_SESSION['error'] = "Only JPG, JPEG, PNG, and GIF files are allowed.";
    }
    header("Location: profile.php");
    exit;
}

// ================================================
// HANDLE MULTIPLE VERIFICATION DOCUMENTS UPLOAD (Max 5)
// ================================================
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_FILES['verification_docs'])) {
    $target_dir = '../../assets/uploads/verification/';
    if (!file_exists($target_dir)) { mkdir($target_dir, 0777, true); }

    $files = $_FILES['verification_docs'];
    $file_count = count(array_filter($files['name']));
    
    if ($file_count > 5) {
        $_SESSION['error'] = "You can upload a maximum of 5 documents.";
    } elseif ($file_count < 1) {
        $_SESSION['error'] = "Please select at least 1 document.";
    } else {
        $new_docs = [];
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'pdf', 'doc', 'docx'];
        $upload_success = true;

        for ($i = 0; $i < count($files['name']); $i++) {
            if ($files['error'][$i] === UPLOAD_ERR_OK && !empty($files['name'][$i])) {
                $ext = strtolower(pathinfo($files['name'][$i], PATHINFO_EXTENSION));
                
                if (in_array($ext, $allowed_extensions)) {
                    $new_filename = 'worker_verification_' . $_SESSION['user_id'] . '_' . time() . '_' . $i . '.' . $ext;
                    $target_file = $target_dir . $new_filename;
                    
                    if (move_uploaded_file($files['tmp_name'][$i], $target_file)) {
                        $new_docs[] = 'assets/uploads/verification/' . $new_filename;
                    } else {
                        $upload_success = false; break;
                    }
                } else {
                    $_SESSION['error'] = "Invalid file type. Only JPG, PNG, PDF, DOC, and DOCX are allowed.";
                    $upload_success = false; break;
                }
            }
        }

        if ($upload_success && count($new_docs) > 0) {
            foreach ($docs as $old_doc) {
                if (file_exists('../../' . $old_doc)) unlink('../../' . $old_doc);
            }
            $json_docs = json_encode($new_docs);
            $stmt = $pdo->prepare("UPDATE users SET verification_docs = ?, is_verified = 0 WHERE id = ?");
            $stmt->execute([$json_docs, $_SESSION['user_id']]);
            $_SESSION['success'] = "All " . count($new_docs) . " document(s) uploaded successfully! Pending admin review.";
        }
    }
    header("Location: profile.php");
    exit;
}

$profile_picture = $user['profile_picture'] ?? 'assets/uploads/profile/default.png';

// Trust score (average rating from clients)
$trust_score = (float)($user['trust_score'] ?? 0);
$stmt = $pdo->prepare("SELECT COUNT(*) FROM ratings WHERE reviewee_id = ?");
$stmt->execute([$_SESSION['user_id']]);
$review_count = (int)$stmt->fetchColumn();
?>
<!DOCTYPE html>
<html>
<head>
    <title>My Profile – TrabaHanap</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/mammoth/1.6.0/mammoth.browser.min.js"></script>

    <style>
        body { background: var(--th-bg); font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .profile-container { max-width: 1000px; margin: 30px auto; }
        .profile-card { background: var(--th-surface); border-radius: 6px; box-shadow: 0 8px 30px rgba(0,0,0,0.08); overflow: hidden; }
        .profile-header { background: linear-gradient(135deg, #0f766e, #2dd4bf); padding: 30px 30px 80px 30px; position: relative; }
        .profile-header h3 { color: white; font-weight: 600; margin: 0; }
        .profile-header .subtitle { color: rgba(255,255,255,0.85); font-size: 14px; }
        .profile-body { padding: 0 30px 30px 30px; margin-top: -50px; }
        .profile-avatar { width: 120px; height: 120px; border-radius: 50%; border: 4px solid white; box-shadow: 0 4px 15px rgba(0,0,0,0.15); object-fit: cover; background: var(--th-surface); }
        .profile-avatar-wrapper { position: relative; display: inline-block; }
        .profile-avatar-wrapper .camera-btn { position: absolute; bottom: 8px; right: 8px; background: #0f766e; border: 2px solid white; border-radius: 50%; width: 36px; height: 36px; display: flex; align-items: center; justify-content: center; color: white; cursor: pointer; transition: all 0.3s ease; box-shadow: 0 2px 10px rgba(15, 118, 110,0.3); }
        .profile-avatar-wrapper .camera-btn:hover { background: #115e59; transform: scale(1.05); }
        .profile-name { font-size: 24px; font-weight: 700; color: var(--th-text); margin-top: 70px; }
        .profile-role { font-size: 14px; color: var(--th-muted); }
        .trust-badge {
            display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap;
            margin-top: 10px; padding: 6px 14px; border-radius: 6px;
            background: rgba(245, 179, 1, 0.14); color: var(--th-text);
            font-size: 14px;
        }
        .trust-badge strong { font-size: 16px; }
        .trust-stars i { color: var(--th-border); font-size: 14px; margin-right: 1px; }
        .trust-stars i.on { color: #f5b301; }
        .trust-label { font-size: 12.5px; color: var(--th-muted); }
        .info-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 15px; margin-top: 50px; }
        @media (max-width: 768px) { .info-grid { grid-template-columns: 1fr; } .profile-body { padding: 0 15px 15px 15px; } .profile-header { padding: 20px 20px 60px 20px; } }
        .info-item { background: var(--th-surface-2); border-radius: 6px; padding: 15px 18px; transition: all 0.3s ease; }
        .info-item:hover { background: var(--th-surface-3); }
        .info-item .label { font-size: 11px; text-transform: uppercase; color: var(--th-muted); font-weight: 700; letter-spacing: 0.8px; }
        .info-item .value { font-size: 15px; color: var(--th-text); font-weight: 500; margin-top: 3px; word-break: break-word; }
        .info-item .value .skill-badge { background: var(--th-surface-3); color: var(--th-text-2); padding: 3px 12px; border-radius: 6px; font-size: 13px; display: inline-block; margin: 2px 3px; font-weight: 500; }
        .edit-btn { background: #0f766e; border: none; padding: 10px 30px; border-radius: 6px;margin-top: 30px; font-weight: 600; transition: all 0.3s ease; color: white; }
        .edit-btn:hover { background: #115e59; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(15, 118, 110,0.3); color: white; }
        .cancel-btn { background: #6c757d; border: none; padding: 10px 30px; border-radius: 6px; font-weight: 600; transition: all 0.3s ease; color: white; }
        .cancel-btn:hover { background: #5a6268; color: white; }
        .edit-form { display: none; margin-top: 25px; padding-top: 25px; border-top: 2px dashed var(--th-border); }
        .edit-form.active { display: block; animation: fadeIn 0.4s ease; }
        @keyframes fadeIn { 0% { opacity: 0; transform: translateY(10px); } 100% { opacity: 1; transform: translateY(0); } }
        .edit-form .form-control, .edit-form .form-select { border-radius: 6px; border: 2px solid var(--th-border); padding: 12px 15px; }
        .edit-form .form-control:focus, .edit-form .form-select:focus { border-color: #0f766e; box-shadow: 0 0 0 0.2rem rgba(15, 118, 110,0.15); }
        .edit-form .form-label { font-weight: 600; font-size: 13px; color: var(--th-text-2); }
        .modal-content { border-radius: 6px; border: none; }
        .upload-zone { border: 2px dashed var(--th-border); border-radius: 6px; padding: 40px 20px; text-align: center; cursor: pointer; transition: all 0.3s ease; background: var(--th-surface-2); }
        .upload-zone:hover { border-color: #0f766e; background: #e6f4f1; }
        .upload-zone i { font-size: 48px; color: #0f766e; margin-bottom: 10px; }
        .upload-zone .btn-upload { background: #0f766e; color: white; border: none; padding: 8px 25px; border-radius: 6px; font-weight: 600; margin-top: 10px; }
        .upload-zone .btn-upload:hover { background: #115e59; }
        .profile-picture-preview { width: 150px; height: 150px; border-radius: 50%; object-fit: cover; border: 4px solid #0f766e; margin: 10px auto; display: block; }
        
        .verified-badge { background: #0f766e; color: white; padding: 6px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
        .not-verified-badge { background: #ffc107; color: #856404; padding: 6px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
        .pending-badge { background: #17a2b8; color: white; padding: 6px 16px; border-radius: 6px; font-size: 13px; font-weight: 600; display: inline-flex; align-items: center; gap: 6px; }
        .pending-badge i { font-size: 16px; }
        
        .verification-section { background: var(--th-surface-2); border-radius: 6px; padding: 20px 25px; margin: 20px 0 10px 0; border-left: 4px solid #0f766e; transition: all 0.3s ease; }
        .verification-section.unverified { border-left-color: #ffc107; }
        .verification-section.pending { border-left-color: #17a2b8; }
        .verification-section .verify-icon { font-size: 28px; margin-right: 15px; }
        .verification-section .verify-title { font-weight: 700; font-size: 16px; }
        .verification-section .verify-desc { color: var(--th-muted); font-size: 14px; margin: 0; }
        .verify-btn { background: #0f766e; color: white; border: none; padding: 8px 25px; border-radius: 6px; font-weight: 600; text-decoration: none; display: inline-block; transition: all 0.3s ease; }
        .verify-btn:hover { background: #115e59; color: white; transform: translateY(-2px); box-shadow: 0 4px 15px rgba(15, 118, 110,0.3); }
        .verify-btn-outline { background: transparent; border: 2px solid #0f766e; color: #0f766e; padding: 6px 25px; border-radius: 6px; font-weight: 600; text-decoration: none; display: inline-block; transition: all 0.3s ease; }
        .verify-btn-outline:hover { background: #0f766e; color: white; }
        .verify-btn-danger { background: #dc3545; color: white; border: none; padding: 6px 20px; border-radius: 6px; font-weight: 600; text-decoration: none; display: inline-block; transition: all 0.3s ease; font-size: 13px; }
        .verify-btn-danger:hover { background: #c82333; color: white; }
        .role-badge { background: #0f766e; color: white; padding: 4px 14px; border-radius: 6px; font-size: 13px; font-weight: 600; }
        .header-verification { display: flex; align-items: center; gap: 10px; }
        
        /* Multiple Docs Grid */
        .docs-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap: 15px; margin-top: 15px; }
        .doc-item { background: var(--th-surface); border-radius: 6px; padding: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.05); text-align: center; position: relative; }
        .doc-item img { width: 100%; height: 80px; object-fit: cover; border-radius: 6px; margin-bottom: 8px; }
        .doc-item .pdf-icon { font-size: 36px; color: #dc3545; height: 80px; display: flex; align-items: center; justify-content: center; background: var(--th-surface-2); border-radius: 6px; margin-bottom: 8px; }
        .doc-item .doc-name { font-size: 11px; font-weight: 600; color: var(--th-text); display: block; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .doc-item .actions { display: flex; justify-content: space-between; margin-top: 8px; }
        .doc-item .actions .btn { padding: 2px 8px; font-size: 12px; border-radius: 4px; }

        /* Collapsible Security Section */
        .security-toggle-btn {
            background: var(--th-surface-2);
            border: 1px solid var(--th-border);
            color: var(--th-text);
            padding: 15px 20px;
            border-radius: 6px;
            font-weight: 700;
            width: 100%;
            text-align: left;
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: 0.3s;
            margin-top: 30px;
        }
        .security-toggle-btn:hover {
            background: #e2e6ea;
        }
        .security-toggle-btn[aria-expanded="true"] {
            border-bottom-left-radius: 0;
            border-bottom-right-radius: 0;
            background: #e2e6ea;
        }
        .security-content {
            background: var(--th-surface-2);
            border: 1px solid var(--th-border);
            border-top: none;
            border-bottom-left-radius: 12px;
            border-bottom-right-radius: 12px;
            padding: 20px;
        }
        .security-content .form-label { font-weight: 600; font-size: 13px; color: var(--th-text-2); }
        .security-content .form-control { border-radius: 6px; border: 2px solid var(--th-border); padding: 12px 15px; }
        .security-content .form-control:focus { border-color: #0f766e; box-shadow: 0 0 0 0.2rem rgba(15, 118, 110,0.15); }
        .btn-security { background: #1a1a2e; color: white; border: none; padding: 10px 30px; border-radius: 6px; font-weight: 600; transition: all 0.3s ease; }
        .btn-security:hover { background: #0d0d1a; color: white; }
        .logout-row { display: flex; justify-content: space-between; align-items: center; margin-top: 12px; padding: 16px 20px; border-radius: 6px; border: 1px solid rgba(220,53,69,0.35); background: rgba(220,53,69,0.06); color: #dc3545; font-weight: 700; text-decoration: none; transition: background 0.2s ease; }
        .logout-row:hover { background: #dc3545; color: white; }

        /* Document Viewer Styles */
        .doc-viewer-container { background: #525659; min-height: 300px; max-height: 50vh; overflow-y: auto; display: flex; justify-content: center; align-items: flex-start; padding: 15px; }
        .doc-viewer-container img { max-width: 100%; max-height: 45vh; object-fit: contain; box-shadow: 0 4px 10px rgba(0,0,0,0.3); border-radius: 4px; }
        .doc-viewer-container iframe { width: 100%; height: 45vh; border: none; background: var(--th-surface); border-radius: 4px; }
        .docx-content { background: var(--th-surface); width: 100%; padding: 30px; border-radius: 4px; box-shadow: 0 4px 10px rgba(0,0,0,0.3); font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; font-size: 14px; }
        /* ===== Visual refresh (shared by client & worker profile) ===== */
        .profile-container { padding: 0 16px; }
        .profile-card { border: 1px solid var(--th-border); box-shadow: 0 10px 30px rgba(0,0,0,0.06); animation: pfIn 0.35s ease both; }
        .profile-header { background: linear-gradient(135deg, #115e59 0%, #0f766e 55%, #2dd4bf 100%); overflow: hidden; }
        .profile-header::after {
            content: "\f007"; font-family: "Font Awesome 6 Free"; font-weight: 900;
            position: absolute; right: 40px; top: -24px; font-size: 170px;
            color: rgba(255,255,255,0.08); transform: rotate(-10deg); pointer-events: none;
        }
        .profile-header > * { position: relative; z-index: 1; }
        .profile-avatar { border-color: var(--th-surface); box-shadow: 0 0 0 4px rgba(15, 118, 110,0.25), 0 6px 18px rgba(0,0,0,0.15); }
        .profile-avatar-wrapper .camera-btn { border-color: var(--th-surface); }
        .role-badge { background: rgba(15, 118, 110,0.14); color: #115e59; }
        html[data-bs-theme="dark"] .role-badge { color: #5eead4; }

        .edit-form .edit-btn { margin-top: 0; }
        .section-heading {
            display: flex; align-items: center; gap: 10px;
            margin: 28px 0 0; font-size: 12px; font-weight: 700;
            text-transform: uppercase; letter-spacing: 0.6px; color: var(--th-muted);
        }
        .section-heading i { color: #0f766e; }
        .section-heading::after { content: ""; flex: 1; height: 1px; background: var(--th-border); }
        .section-heading + .info-grid { margin-top: 12px; }

        .info-grid { gap: 12px; }
        .info-item {
            background: var(--th-surface);
            border: 1px solid var(--th-border);
            transition: transform 0.18s ease, border-color 0.18s ease, box-shadow 0.18s ease;
            animation: pfIn 0.35s ease both;
        }
        .info-item:hover { background: var(--th-surface); border-color: rgba(15, 118, 110,0.45); transform: translateY(-2px); box-shadow: 0 6px 16px rgba(0,0,0,0.05); }
        .info-item:nth-child(2) { animation-delay: 40ms; } .info-item:nth-child(3) { animation-delay: 80ms; }
        .info-item:nth-child(4) { animation-delay: 120ms; } .info-item:nth-child(5) { animation-delay: 160ms; }
        .info-item:nth-child(n+6) { animation-delay: 200ms; }
        .info-item .label { display: flex; align-items: center; }
        .info-item .label i {
            width: 24px; height: 24px; border-radius: 8px; flex-shrink: 0;
            display: inline-flex; align-items: center; justify-content: center;
            background: rgba(15, 118, 110,0.12); color: #0f766e; font-size: 11px; margin-right: 8px;
        }
        .info-item .value { margin-top: 6px; padding-left: 32px; }
        .info-item .value .skill-badge { background: rgba(15, 118, 110,0.12); color: #115e59; }
        html[data-bs-theme="dark"] .info-item .value .skill-badge { color: #5eead4; }

        .verification-section { background: var(--th-surface); border: 1px solid var(--th-border); border-left: 4px solid #0f766e; }
        .verification-section.unverified { border-left-color: #ffc107; }
        .verification-section.pending { border-left-color: #17a2b8; }

        .security-toggle-btn:hover { background: var(--th-brand-soft); }
        .security-toggle-btn[aria-expanded="true"] { background: var(--th-surface-3); }
        .upload-zone:hover { background: var(--th-brand-soft); }

        @keyframes pfIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
        @media (prefers-reduced-motion: reduce) {
            .profile-card, .info-item { animation: none; }
            .info-item:hover { transform: none; }
        }
    </style>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=3"></script>
</head>
<body>

<div class="profile-container">
    <div class="mb-3">
        <a href="dashboard.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-2"></i> Back to Dashboard</a>
    </div>
    <?php if(isset($_SESSION['success'])): ?>
        <div class="alert alert-success alert-dismissible fade show"><?= $_SESSION['success']; unset($_SESSION['success']); ?></div>
    <?php endif; ?>
    <?php if(isset($_SESSION['error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show"><?= $_SESSION['error']; unset($_SESSION['error']); ?></div>
    <?php endif; ?>
    <?php if(isset($_SESSION['security_error'])): ?>
        <div class="alert alert-danger alert-dismissible fade show"><?= $_SESSION['security_error']; unset($_SESSION['security_error']); ?></div>
    <?php endif; ?>
    <?= accountStandingNotice($pdo, $user['id']) ?>

    <div class="profile-card">
        <div class="profile-header">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <h3><i class="fas fa-user-circle me-2"></i> My Profile</h3>
                    <span class="subtitle">Personal and professional information</span>
                </div>
                <div class="header-verification">
                    <?php if($user['is_verified']): ?>
                        <span class="verified-badge"><i class="fas fa-check-circle"></i> Verified</span>
                    <?php elseif(count($docs) > 0 && !$user['is_verified']): ?>
                        <span class="pending-badge"><i class="fas fa-clock"></i> Pending Review</span>
                    <?php else: ?>
                        <span class="not-verified-badge"><i class="fas fa-exclamation-circle"></i> Not Verified</span>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="profile-body">
            <div class="d-flex flex-wrap align-items-center gap-4">
                <div class="profile-avatar-wrapper">
                    <img src="../../<?= htmlspecialchars($profile_picture) ?>" alt="Profile" class="profile-avatar" id="profilePreview">
                    <div class="camera-btn" data-bs-toggle="modal" data-bs-target="#uploadModal" title="Change profile picture">
                        <i class="fas fa-camera"></i>
                    </div>
                </div>
                <div>
                    <div class="profile-name"><?= htmlspecialchars($user['full_name'] ?? 'Not set') ?></div>
                    <div class="profile-role">
                        <span class="role-badge me-1"><i class="fas fa-briefcase me-1"></i> Worker</span>
                    </div>
                    <div class="trust-badge" title="Average rating from your clients">
                        <span class="trust-stars" aria-hidden="true">
                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                <i class="fas fa-star<?= $i <= round($trust_score) ? ' on' : '' ?>"></i>
                            <?php endfor; ?>
                        </span>
                        <strong><?= number_format($trust_score, 2) ?></strong>
                        <span class="trust-label">Trust Score · <?= $review_count ?> review<?= $review_count != 1 ? 's' : '' ?></span>
                    </div>
                </div>
                <div class="ms-auto">
                    <button class="btn edit-btn" id="toggleEditBtn"><i class="fas fa-edit me-2"></i> Edit Profile</button>
                </div>
            </div>

            <!-- VERIFICATION SECTION -->
            <?php 
            $verification_status = 'unverified';
            $verification_icon = 'fa-exclamation-circle';
            $verification_color = '#ffc107';
            $verification_title = '⚠️ Your account is not verified';
            $verification_desc = 'Upload a valid ID or certificate to get verified and receive more job opportunities.';
            $verification_action = '<a href="#" class="verify-btn" data-bs-toggle="modal" data-bs-target="#verifyModal"><i class="fas fa-upload me-2"></i> Upload Documents</a>';
            
            if($user['is_verified']) {
                $verification_status = 'verified';
                $verification_icon = 'fa-shield-alt';
                $verification_color = '#0f766e';
                $verification_title = '✅ Your account is verified';
                $verification_desc = 'You have been verified. This helps build trust with clients and increases your chances of getting hired.';
                $verification_action = '<span class="text-success"><i class="fas fa-check-circle me-1"></i> Verified</span>';
            } elseif(count($docs) > 0 && !$user['is_verified']) {
                $verification_status = 'pending';
                $verification_icon = 'fa-clock';
                $verification_color = '#17a2b8';
                $verification_title = '⏳ Verification Pending';
                $verification_desc = 'Your documents have been submitted and are currently under review by the admin. You will be notified once verified.';
                $verification_action = '<span class="text-info"><i class="fas fa-clock me-1"></i> Under Review</span>';
            }
            ?>
            
            <div class="verification-section <?= $verification_status ?>">
                <div class="d-flex flex-wrap align-items-center justify-content-between">
                    <div class="d-flex align-items-center">
                        <span class="verify-icon">
                            <i class="fas <?= $verification_icon ?>" style="color: <?= $verification_color ?>;"></i>
                        </span>
                        <div>
                            <div class="verify-title"><?= $verification_title ?></div>
                            <p class="verify-desc"><?= $verification_desc ?></p>
                            
                            <?php if (count($docs) > 0): ?>
                                <div class="docs-grid">
                                    <?php foreach ($docs as $doc): ?>
                                        <?php 
                                            $file_ext = strtolower(pathinfo($doc, PATHINFO_EXTENSION)); 
                                            $file_name = basename($doc);
                                        ?>
                                        <div class="doc-item">
                                            <?php if (in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif'])): ?>
                                                <img src="../../<?= htmlspecialchars($doc) ?>" alt="Doc">
                                            <?php else: ?>
                                                <div class="pdf-icon"><i class="fas fa-file-pdf"></i></div>
                                            <?php endif; ?>
                                            <span class="doc-name" title="<?= $file_name ?>"><?= $file_name ?></span>
                                            <div class="actions">
                                                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#viewDocModal<?= md5($doc) ?>">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                <a href="?delete_doc=1&file=<?= urlencode($doc) ?>" class="btn btn-outline-danger btn-sm" onclick="return confirm('Delete this document?')">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            </div>
                                        </div>

                                        <!-- Document Viewer Modal for each file -->
                                        <div class="modal fade" id="viewDocModal<?= md5($doc) ?>" tabindex="-1">
                                            <div class="modal-dialog modal-dialog-centered modal-md">
                                                <div class="modal-content">
                                                    <div class="modal-header bg-dark text-white">
                                                        <h5 class="modal-title"><i class="fas fa-file-alt me-2"></i> Document Preview</h5>
                                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body p-0 doc-viewer-container">
                                                        <?php if (in_array($file_ext, ['jpg', 'jpeg', 'png', 'gif'])): ?>
                                                            <img src="../../<?= htmlspecialchars($doc) ?>" alt="Verification Document">
                                                        <?php elseif ($file_ext === 'pdf'): ?>
                                                            <iframe src="../../<?= htmlspecialchars($doc) ?>"></iframe>
                                                        <?php elseif (in_array($file_ext, ['doc', 'docx'])): ?>
                                                            <div id="loading_doc_<?= md5($doc) ?>" class="text-white text-center w-100 mt-5">
                                                                <i class="fas fa-spinner fa-spin fa-3x mb-3 text-primary"></i>
                                                                <h4>Loading Document...</h4>
                                                            </div>
                                                            <div id="docx_container_<?= md5($doc) ?>" class="docx-content" style="display: none;"></div>
                                                            
                                                            <script>
                                                                document.addEventListener("DOMContentLoaded", function() {
                                                                    document.getElementById('viewDocModal<?= md5($doc) ?>').addEventListener('show.bs.modal', function () {
                                                                        if(document.getElementById('docx_container_<?= md5($doc) ?>').innerHTML === '') {
                                                                            fetch('../../<?= htmlspecialchars($doc) ?>')
                                                                                .then(response => response.arrayBuffer())
                                                                                .then(arrayBuffer => {
                                                                                    mammoth.convertToHtml({arrayBuffer: arrayBuffer})
                                                                                        .then(result => {
                                                                                            document.getElementById('loading_doc_<?= md5($doc) ?>').style.display = 'none';
                                                                                            const container = document.getElementById('docx_container_<?= md5($doc) ?>');
                                                                                            container.innerHTML = result.value;
                                                                                            container.style.display = 'block';
                                                                                        })
                                                                                        .catch(err => {
                                                                                            document.getElementById('loading_doc_<?= md5($doc) ?>').innerHTML = '<p class="text-danger">Error loading document.</p>';
                                                                                        });
                                                                                });
                                                                        }
                                                                    });
                                                                });
                                                            </script>
                                                        <?php else: ?>
                                                            <div class="text-white text-center w-100 mt-5">
                                                                <i class="fas fa-file-archive fa-4x mb-3"></i>
                                                                <h4>Preview Unavailable</h4>
                                                                <p>This file type cannot be viewed directly.</p>
                                                                <a href="../../<?= htmlspecialchars($doc) ?>" target="_blank" class="btn btn-light mt-2">
                                                                    <i class="fas fa-download me-1"></i> Download File
                                                                </a>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                    <div class="modal-footer bg-light">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div>
                        <?= $verification_action ?>
                    </div>
                </div>
            </div>

            <!-- View Mode (Email Removed) -->
            <div class="section-heading"><i class="fas fa-id-card"></i> Personal details</div>
            <div class="info-grid" id="infoDisplay">
                <div class="info-item">
                    <div class="label"><i class="fas fa-venus-mars"></i>Gender</div>
                    <div class="value" id="displayGender"><?= htmlspecialchars($profile['gender'] ?? 'Rather not say') ?></div>
                </div>
                <div class="info-item">
                    <div class="label"><i class="fas fa-phone"></i>Phone</div>
                    <div class="value" id="displayPhone"><?= htmlspecialchars($user['phone'] ?? 'Not set') ?></div>
                </div>
                <div class="info-item">
                    <div class="label"><i class="fas fa-language"></i>Language</div>
                    <div class="value" id="displayLanguage"><?= normalizeLanguage($profile['language'] ?? '') ?></div>
                </div>
                <div class="info-item">
                    <div class="label"><i class="fas fa-house"></i>Home Address</div>
                    <div class="value" id="displayHomeAddress"><?= htmlspecialchars($user['address'] ?? 'Not set') ?></div>
                </div>
                <div class="info-item">
                    <div class="label"><i class="fas fa-briefcase"></i>Work Address</div>
                    <div class="value" id="displayWorkAddress"><?= htmlspecialchars($profile['service_area'] ?? 'Not set') ?></div>
                </div>
                <div class="info-item">
                    <div class="label"><i class="fas fa-screwdriver-wrench"></i>Skills</div>
                    <div class="value" id="displaySkills">
                        <?php if(!empty($profile['skills'])): ?>
                            <?php 
                                $skills = array_map('trim', explode(',', $profile['skills']));
                                foreach($skills as $s): 
                                    if(!empty($s)):
                            ?>
                                <span class="skill-badge"><?= htmlspecialchars($s) ?></span>
                            <?php 
                                    endif;
                                endforeach; 
                            ?>
                        <?php else: ?>
                            Not set
                        <?php endif; ?>
                    </div>
                </div>
                <div class="info-item">
                    <div class="label"><i class="fas fa-medal"></i>Experience</div>
                    <div class="value" id="displayExperience"><?= $profile['years_experience'] ?? 0 ?> years</div>
                </div>
                <div class="info-item">
                    <div class="label"><i class="fas fa-calendar-check"></i>Availability</div>
                    <div class="value" id="displayAvailability"><?= htmlspecialchars($profile['availability'] ?? 'Not set') ?></div>
                </div>
            </div>

            <!-- Edit Profile Form -->
            <div class="edit-form" id="editForm">
                <h5 class="mb-3"><i class="fas fa-pen text-success me-2"></i> Edit Profile</h5>
                <form method="POST">
                    <input type="hidden" name="update_profile" value="1">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="full_name" class="form-control" value="<?= htmlspecialchars($user['full_name'] ?? '') ?>" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Gender</label>
                            <select name="gender" class="form-select">
                                <option value="Male" <?= ($profile['gender'] ?? '') == 'Male' ? 'selected' : '' ?>>Male</option>
                                <option value="Female" <?= ($profile['gender'] ?? '') == 'Female' ? 'selected' : '' ?>>Female</option>
                                <option value="Rather not say" <?= ($profile['gender'] ?? 'Rather not say') == 'Rather not say' ? 'selected' : '' ?>>Rather not say</option>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control" value="<?= htmlspecialchars($user['phone'] ?? '') ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Language</label>
                            <select name="language" class="form-select">
                                <?php foreach (['English', 'Tagalog'] as $lang): ?>
                                    <option value="<?= $lang ?>" <?= normalizeLanguage($profile['language'] ?? '') === $lang ? 'selected' : '' ?>><?= $lang ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Home Address</label>
                            <input type="text" name="home_address" class="form-control" placeholder="Your home address" value="<?= htmlspecialchars($user['address'] ?? '') ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Work Address / Service Area</label>
                            <input type="text" name="work_address" class="form-control" placeholder="Where you offer services" value="<?= htmlspecialchars($profile['service_area'] ?? '') ?>">
                        </div>
                        <div class="col-md-12 mb-3">
                            <label class="form-label">Skills (comma separated)</label>
                            <textarea name="skills" class="form-control" rows="2" placeholder="e.g. Plumbing, Electrical, Carpentry"><?= htmlspecialchars($profile['skills'] ?? '') ?></textarea>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Years Experience</label>
                            <input type="number" name="years_experience" class="form-control" value="<?= $profile['years_experience'] ?? 0 ?>">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Availability</label>
                            <input type="text" name="availability" class="form-control" placeholder="e.g. Mon-Fri 8am-5pm" value="<?= htmlspecialchars($profile['availability'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="d-flex gap-2 align-items-center flex-wrap mt-2">
                        <button type="submit" class="btn edit-btn"><i class="fas fa-save me-2"></i> Save Changes</button>
                        <button type="button" class="btn cancel-btn" id="cancelEditBtn"><i class="fas fa-times me-2"></i> Cancel</button>
                    </div>
                </form>
            </div>

            <!-- COLLAPSIBLE SECURITY SECTION -->
            <button class="security-toggle-btn" type="button" data-bs-toggle="collapse" data-bs-target="#securityCollapse" aria-expanded="false" aria-controls="securityCollapse">
                <span>Change Email & Password</span>
            </button>
            <div class="collapse" id="securityCollapse">
                <div class="security-content">
                    <form method="POST">
                        <input type="hidden" name="update_security" value="1">
                        <div class="row">
                            <div class="col-md-12 mb-3">
                                <label class="form-label">Email Address</label>
                                <input type="email" name="new_email" class="form-control" value="<?= htmlspecialchars($user['email']) ?>" required>
                            </div>
                            <div class="col-md-12 mb-3">
                                <label class="form-label">Current Password <span class="text-danger">*</span></label>
                                <input type="password" name="current_password" class="form-control" placeholder="Enter your current password to save changes" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">New Password (Leave blank to keep current)</label>
                                <input type="password" name="new_password" class="form-control" placeholder="••••••••">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Confirm New Password</label>
                                <input type="password" name="confirm_password" class="form-control" placeholder="••••••••">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-security">Update</button>
                    </form>
                </div>
            </div>

            <!-- APPEARANCE -->
            <div class="appearance-row">
                <div class="ap-label"><i class="fas fa-circle-half-stroke text-success me-2"></i> Appearance <small>Choose light or dark mode</small></div>
                <div class="theme-switch" role="group" aria-label="Theme">
                    <button type="button" data-theme-choice="light"><i class="fas fa-sun me-1"></i> Light</button>
                    <button type="button" data-theme-choice="dark"><i class="fas fa-moon me-1"></i> Dark</button>
                </div>
            </div>

            <!-- LOG OUT -->
            <a href="../auth/logout.php" class="logout-row" onclick="return confirm('Log out of TrabaHanap?')">
                <span><i class="fas fa-sign-out-alt me-2"></i> Log Out</span>
            </a>

        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- PROFILE PICTURE UPLOAD MODAL -->
<!-- ============================================ -->
<div class="modal fade" id="uploadModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-camera text-success me-2"></i> Update Profile Picture</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="?upload_photo=1" enctype="multipart/form-data">
                <div class="modal-body text-center">
                    <img src="../../<?= htmlspecialchars($profile_picture) ?>" alt="Current Profile" class="profile-picture-preview" id="modalPreview">
                    <p class="text-muted small mt-2">Current profile picture</p>
                    <div class="upload-zone" id="uploadZone">
                        <i class="fas fa-cloud-upload-alt"></i>
                        <p><strong>Click or drag to upload</strong></p>
                        <p class="small text-muted">Supported: JPG, PNG, GIF (Max 2MB)</p>
                        <input type="file" name="profile_picture" id="profilePictureInput" accept="image/*" style="display:none;" required>
                        <button type="button" class="btn-upload" id="triggerUpload"><i class="fas fa-upload me-2"></i> Choose File</button>
                    </div>
                    <div id="fileNameDisplay" class="text-success small mt-2" style="display:none;"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn edit-btn" id="uploadSubmitBtn" disabled><i class="fas fa-upload me-2"></i> Upload</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- MULTIPLE VERIFICATION DOCUMENTS UPLOAD MODAL -->
<!-- ============================================ -->
<div class="modal fade" id="verifyModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-shield-alt text-success me-2"></i> Upload Verification Documents</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="alert alert-warning small mb-3">
                        <i class="fas fa-info-circle me-1"></i> Please select <strong>up to 5 files</strong>. Accepted formats: JPG, PNG, PDF, DOC, DOCX.
                    </div>
                    
                    <div class="upload-zone" id="verifyUploadZone" style="padding: 30px 20px;">
                        <i class="fas fa-file-upload" style="font-size: 40px; color: #0f766e; margin-bottom: 10px;"></i>
                        <p><strong>Click to select multiple files</strong></p>
                        <input type="file" name="verification_docs[]" id="verificationDocsInput" accept=".jpg,.jpeg,.png,.pdf,.doc,.docx" multiple style="display:none;" required>
                        <button type="button" class="btn-upload" id="triggerVerifyUpload"><i class="fas fa-upload me-2"></i> Choose Files</button>
                    </div>
                    <div id="verifyFileNameDisplay" class="text-success small mt-2"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn edit-btn" id="verifySubmitBtn" disabled><i class="fas fa-upload me-2"></i> Submit Documents</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Toggle edit mode
    const toggleBtn = document.getElementById('toggleEditBtn');
    const cancelBtn = document.getElementById('cancelEditBtn');
    const editForm = document.getElementById('editForm');
    const infoDisplay = document.getElementById('infoDisplay');

    toggleBtn.addEventListener('click', function() {
        editForm.classList.toggle('active');
        infoDisplay.style.display = editForm.classList.contains('active') ? 'none' : 'grid';
        this.innerHTML = editForm.classList.contains('active') ? 
            '<i class="fas fa-times me-2"></i> Close Edit' : 
            '<i class="fas fa-edit me-2"></i> Edit Profile';
    });

    cancelBtn.addEventListener('click', function() {
        editForm.classList.remove('active');
        infoDisplay.style.display = 'grid';
        toggleBtn.innerHTML = '<i class="fas fa-edit me-2"></i> Edit Profile';
    });

    // Profile picture upload
    const triggerUpload = document.getElementById('triggerUpload');
    const fileInput = document.getElementById('profilePictureInput');
    const uploadSubmit = document.getElementById('uploadSubmitBtn');
    const fileNameDisplay = document.getElementById('fileNameDisplay');
    const modalPreview = document.getElementById('modalPreview');

    triggerUpload.addEventListener('click', function() { fileInput.click(); });
    document.getElementById('uploadZone').addEventListener('click', function(e) {
        if (e.target === this || e.target.closest('.upload-zone')) { fileInput.click(); }
    });

    fileInput.addEventListener('change', function() {
        if (this.files && this.files[0]) {
            const reader = new FileReader();
            reader.onload = function(e) { modalPreview.src = e.target.result; };
            reader.readAsDataURL(this.files[0]);
            fileNameDisplay.textContent = '📎 ' + this.files[0].name;
            fileNameDisplay.style.display = 'block';
            uploadSubmit.disabled = false;
        }
    });

    // Verification documents upload (Multiple)
    const triggerVerifyUpload = document.getElementById('triggerVerifyUpload');
    const verifyDocsInput = document.getElementById('verificationDocsInput');
    const verifySubmitBtn = document.getElementById('verifySubmitBtn');
    const verifyFileNameDisplay = document.getElementById('verifyFileNameDisplay');

    triggerVerifyUpload.addEventListener('click', function() { verifyDocsInput.click(); });
    document.getElementById('verifyUploadZone').addEventListener('click', function(e) {
        if (e.target === this || e.target.closest('.upload-zone')) { verifyDocsInput.click(); }
    });

    verifyDocsInput.addEventListener('change', function() {
        const count = this.files.length;
        verifyFileNameDisplay.innerHTML = '';
        
        if (count > 0) {
            if (count > 5) {
                verifyFileNameDisplay.innerHTML = `<span class="text-danger">You can upload a maximum of 5 files. You selected ${count}.</span>`;
                verifySubmitBtn.disabled = true;
            } else {
                verifyFileNameDisplay.innerHTML = `<strong>${count} file(s) selected:</strong><br>`;
                for (let i = 0; i < count; i++) {
                    verifyFileNameDisplay.innerHTML += `📎 ${this.files[i].name}<br>`;
                }
                verifySubmitBtn.disabled = false;
            }
        } else {
            verifySubmitBtn.disabled = true;
        }
    });

    // Confirm before saving profile
    document.querySelector('form[name="update_profile"]').addEventListener('submit', function(e) {
        if (!confirm('Save profile changes?')) { e.preventDefault(); }
    });

    // Auto-open verification modal
    document.addEventListener('DOMContentLoaded', function() {
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.has('open_verify') && urlParams.get('open_verify') === '1') {
            const verifyModal = new bootstrap.Modal(document.getElementById('verifyModal'));
            verifyModal.show();
            const newUrl = window.location.pathname;
            window.history.replaceState({}, document.title, newUrl);
        }
    });
</script>

</body>
</html>