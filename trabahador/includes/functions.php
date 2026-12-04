<?php

/**
 * True when a textbee API key is set in includes/config.php.
 */
function smsConfigured() {
    return defined('TEXTBEE_API_KEY') && TEXTBEE_API_KEY !== '';
}

// ============================================================
// LOGIN 2FA – one-time code sent by SMS (textbee)
// ============================================================

/** True when SMS login codes are switched on (SMS_2FA_ENABLED in config.php) and textbee is set up. */
function smsTwoFactorEnabled() {
    return defined('SMS_2FA_ENABLED') && SMS_2FA_ENABLED && smsConfigured();
}

/** True when codes should also be shown on screen (SMS_DEMO_SHOW_CODE in config.php). */
function smsDemoShowCode() {
    return defined('SMS_DEMO_SHOW_CODE') && SMS_DEMO_SHOW_CODE;
}

/** True when the number looks like a PH mobile number that can receive SMS (09XXXXXXXXX or +639XXXXXXXXX). */
function isPhMobile($phone) {
    return (bool)preg_match('/^(09|\+639|639)\d{9}$/', preg_replace('/[\s-]/', '', (string)$phone));
}

/** 0912*****89 style mask for showing where a code was sent. */
function maskPhone($phone) {
    $d = preg_replace('/\D/', '', (string)$phone);
    if (str_starts_with($d, '63')) $d = '0' . substr($d, 2);
    return strlen($d) >= 7 ? substr($d, 0, 4) . str_repeat('*', strlen($d) - 6) . substr($d, -2) : $d;
}

/**
 * Create a 6-digit login code, keep only its hash in the session's pending_2fa, and text it.
 * Returns true when textbee accepted the SMS.
 */
function sendLoginCode($phone) {
    $code = (string)random_int(100000, 999999);
    $_SESSION['pending_2fa']['code_hash'] = password_hash($code, PASSWORD_DEFAULT);
    $_SESSION['pending_2fa']['code_expires'] = time() + 300;   // 5 minutes
    $_SESSION['pending_2fa']['sent_at'] = time();
    $_SESSION['pending_2fa']['demo_code'] = smsDemoShowCode() ? $code : null;
    $sent = sendSMS($phone, "Your TrabaHanap login code is: $code. Valid for 5 minutes. Do not share this code with anyone.");
    return $sent || smsDemoShowCode();   // demo backup: the code is shown on screen even if the SMS failed
}

/** Check a typed login code against the pending one. */
function checkLoginCode($code) {
    $p = $_SESSION['pending_2fa'] ?? null;
    if (!$p || empty($p['code_hash']) || ($p['code_expires'] ?? 0) < time()) return false;
    return password_verify((string)$code, $p['code_hash']);
}

/**
 * Send an SMS through textbee (https://textbee.dev), which sends it from an Android phone
 * running the textbee app, using that phone's SIM and load.
 * Returns true when textbee accepted the message. The phone still has to be online to send it.
 *
 * Each line of sms_log.txt records the time, masked number, result and textbee batch ID,
 * which is enough to compute the SMS delivery rate. The message text is never logged,
 * because it can contain one-time codes.
 */
function sendSMS($phone, $message) {
    // Normalize PH numbers to +639XXXXXXXXX
    $digits = preg_replace('/\D/', '', (string)$phone);
    if (str_starts_with($digits, '09') && strlen($digits) === 11) {
        $digits = '63' . substr($digits, 1);
    }
    $masked = strlen($digits) > 4 ? str_repeat('*', strlen($digits) - 4) . substr($digits, -4) : $digits;
    $log = function ($line) use ($masked) {
        @file_put_contents(__DIR__ . '/../sms_log.txt', date('Y-m-d H:i:s') . " | TO: $masked | $line\n", FILE_APPEND);
    };

    if (!smsConfigured()) {
        $log('SKIPPED: no textbee API key in includes/config.php');
        return false;
    }
    if (!preg_match('/^639\d{9}$/', $digits)) {
        $log('SKIPPED: not a valid PH mobile number');
        return false;
    }

    $body = [
        'recipients' => ['+' . $digits],
        'message'    => $message,
    ];
    if (defined('TEXTBEE_DEVICE_ID') && TEXTBEE_DEVICE_ID !== '') {
        $body['deviceId'] = TEXTBEE_DEVICE_ID;   // optional: otherwise textbee uses your default phone
    }

    $started = microtime(true);
    $ch = curl_init('https://api.textbee.dev/api/v1/gateway/send-sms');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['x-api-key: ' . TEXTBEE_API_KEY, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,   // don't let a slow gateway hang the page
    ]);
    $response = curl_exec($ch);
    $ms = (int)round((microtime(true) - $started) * 1000);

    if ($response === false) {
        $log("FAILED: cURL error: " . curl_error($ch) . " | {$ms}ms");
        curl_close($ch);
        return false;
    }
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    // Success: {"data": {"success": true, "message": "SMS added to queue for processing", "smsBatchId": "...", ...}}
    $data = json_decode($response, true)['data'] ?? null;
    if ($status >= 200 && $status < 300 && is_array($data) && !empty($data['success'])) {
        $warn = !empty($data['warning']['code']) ? " | warning {$data['warning']['code']}" : '';
        $log("SENT: batch " . ($data['smsBatchId'] ?? '?') . "$warn | {$ms}ms");
        return true;
    }

    // 401 bad API key, 400 phone offline/disabled, 429 daily or monthly limit used up
    $log("FAILED: HTTP $status | " . mb_substr(preg_replace('/\s+/', ' ', (string)$response), 0, 300) . " | {$ms}ms");
    return false;
}

/**
 * Insert an in-app notification for a user.
 * $link: page to open when the notification is clicked, relative to the project root
 * (e.g. "modules/client/job_details.php?id=5"). "{role}" is replaced with the viewer's role.
 */
function notifyUser($pdo, $user_id, $type, $title, $content, $link = null, $sms = null) {
    $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, title, content, link, is_read, created_at) VALUES (?, ?, ?, ?, ?, 0, NOW())");
    $ok = $stmt->execute([$user_id, $type, $title, $content, $link]);

    // Job notifications are also texted to the user's verified phone number
    // (the number is confirmed by SMS code at sign-up and whenever it is changed).
    // $sms = false: the caller already sends its own, more detailed SMS.
    if ($ok && $sms !== false && in_array($type, ['job_match', 'booking_update'], true)) {
        try {
            notifyUserSms($pdo, $user_id, $title, $content);
        } catch (Throwable $e) {
            error_log('job SMS failed: ' . $e->getMessage());   // the in-app notification is already saved
        }
    }
    return $ok;
}

/** Text a job notification ("TrabaHanap: <title>. <content>") as one 160-character SMS. */
function notifyUserSms($pdo, $user_id, $title, $content) {
    $s = $pdo->prepare("SELECT phone, is_banned FROM users WHERE id = ?");
    $s->execute([$user_id]);
    $u = $s->fetch(PDO::FETCH_ASSOC);
    if (!$u || (int)$u['is_banned'] === 1 || !isPhMobile($u['phone'] ?? '')) return false;

    $head = 'TrabaHanap: ' . rtrim(smsPlain($title, 40), '.!') . '. ';
    $tail = ' Open the app for details.';
    $body = rtrim(smsPlain($content, max(20, 160 - strlen($head) - strlen($tail) - 1)), ' .');
    if (!preg_match('/[!?]$/', $body)) $body .= '.';   // end the sentence before "Open the app…"
    return sendSMS($u['phone'], $head . $body . $tail);
}

/**
 * Where a notification should take the user when clicked (path relative to the project root),
 * or null if there is no specific page. Older notifications have no saved link, so their
 * destination is worked out from the title.
 */
function notificationTarget(array $n, $role) {
    $link = trim((string)($n['link'] ?? ''));
    if ($link === '') {
        $t = strtolower((string)$n['title']);
        $map = [
            'new worker applied'      => 'modules/client/my_jobs.php',
            'application accepted'    => 'modules/worker/job_requests.php?status=booked',
            'application declined'    => 'modules/worker/job_requests.php?status=declined',
            'you are booked'          => 'modules/worker/job_requests.php?status=booked',
            'job completed'           => 'modules/worker/job_requests.php?status=done',
            'new job available'       => 'modules/worker/dashboard.php',
            'new message'             => 'modules/shared/messaging.php',
            'verification'            => 'modules/{role}/profile.php',
            'new rating'              => 'modules/{role}/profile.php',
            'account restored'        => 'modules/{role}/dashboard.php',
            'your report was reviewed'=> 'modules/shared/report.php',
            'warning from trabahanap' => 'modules/{role}/profile.php',
            'new report'              => 'modules/admin/complaints.php',
        ];
        foreach ($map as $needle => $target) {
            if (str_contains($t, $needle)) { $link = $target; break; }
        }
    }
    if ($link === '') return null;

    $link = str_replace('{role}', preg_replace('/[^a-z]/', '', (string)$role), $link);
    // Only allow pages inside this app (no other sites, no "..")
    if (!preg_match('#^modules/[a-z_]+/[a-z_]+\.php([?\#][^\s"<>]*)?$#i', $link) || str_contains($link, '..')) {
        return null;
    }
    return $link;
}

/**
 * How often a user has been reported: total reports, and warnings (= reports an admin resolved).
 */
function getUserReportStats($pdo, $user_id) {
    $s = $pdo->prepare("
        SELECT COUNT(*) AS total,
               COALESCE(SUM(status = 'resolved'), 0) AS warnings,
               COALESCE(SUM(status = 'open'), 0) AS open
        FROM complaints WHERE respondent_id = ?
    ");
    $s->execute([$user_id]);
    return array_map('intval', $s->fetch(PDO::FETCH_ASSOC));
}

/**
 * HTML for the "Account standing" box on a client/worker profile: the warnings they received
 * from confirmed reports (reason, date and admin note – never who reported them).
 * Returns an empty string when there are no warnings.
 */
function accountStandingNotice($pdo, $user_id) {
    $s = $pdo->prepare("SELECT subject, admin_remarks, resolved_at FROM complaints WHERE respondent_id = ? AND status = 'resolved' ORDER BY resolved_at DESC");
    $s->execute([$user_id]);
    $warnings = $s->fetchAll(PDO::FETCH_ASSOC);
    if (!$warnings) return '';
    $n = count($warnings);
    $level = $n >= 2 ? 'danger' : 'warning';
    $html = '<div class="alert alert-' . $level . ' standing-notice" id="account-standing">'
          . '<div class="fw-bold mb-1"><i class="fas fa-triangle-exclamation me-1"></i> Account standing: ' . $n . ' confirmed report' . ($n > 1 ? 's' : '') . '</div>'
          . '<div class="small mb-2">' . ($n >= 2
                ? 'Several reports about you were confirmed by an admin. Another one can lead to your account being suspended or deleted.'
                : 'A report about you was confirmed by an admin and counts as a warning. Please follow the community rules to keep your account in good standing.')
          . '</div><ul class="small mb-0 ps-3">';
    foreach (array_slice($warnings, 0, 5) as $w) {
        $html .= '<li><strong>' . htmlspecialchars(explode(' – ', $w['subject'])[0]) . '</strong>'
               . ($w['resolved_at'] ? ' · ' . date('M j, Y', strtotime($w['resolved_at'])) : '')
               . ($w['admin_remarks'] ? '<br><span class="opacity-75">Admin note: ' . htmlspecialchars($w['admin_remarks']) . '</span>' : '')
               . '</li>';
    }
    return $html . '</ul></div>';
}

/**
 * Permanently delete a user account and everything that points to it.
 * Every link to `users` is ON DELETE RESTRICT, so dependent rows are removed first,
 * in one transaction. The deletion is recorded in admin_logs.
 * Returns true on success, or an error message.
 */
function deleteUserAccount($pdo, $user_id, $admin_id, $reason = '') {
    $user_id = (int)$user_id;
    $user = $pdo->prepare("SELECT id, full_name, email, role FROM users WHERE id = ?");
    $user->execute([$user_id]);
    $user = $user->fetch(PDO::FETCH_ASSOC);
    if (!$user) return 'User not found.';
    if ($user_id === (int)$admin_id) return 'You cannot delete your own account.';

    // Remember what to clean up after the rows are gone
    $f = $pdo->prepare("SELECT verification_docs, profile_picture FROM users WHERE id = ?");
    $f->execute([$user_id]);
    $files_row = $f->fetch(PDO::FETCH_ASSOC) ?: [];
    $r = $pdo->prepare("SELECT DISTINCT reviewee_id FROM ratings WHERE reviewer_id = ? AND reviewee_id <> ?");
    $r->execute([$user_id, $user_id]);
    $rated_users = $r->fetchAll(PDO::FETCH_COLUMN);

    try {
        $pdo->beginTransaction();

        // Jobs this user posted, and every booking that involves them or their jobs
        $jobs = $pdo->prepare("SELECT id FROM job_requests WHERE client_id = ?");
        $jobs->execute([$user_id]);
        $job_ids = $jobs->fetchAll(PDO::FETCH_COLUMN);

        $sql = "SELECT id FROM bookings WHERE worker_id = ? OR client_id = ?";
        $params = [$user_id, $user_id];
        if ($job_ids) {
            $sql .= " OR job_id IN (" . implode(',', array_fill(0, count($job_ids), '?')) . ")";
            $params = array_merge($params, $job_ids);
        }
        $b = $pdo->prepare($sql);
        $b->execute($params);
        $booking_ids = $b->fetchAll(PDO::FETCH_COLUMN);
        $in_b = $booking_ids ? implode(',', array_map('intval', $booking_ids)) : '0';

        $pdo->prepare("DELETE FROM ratings WHERE reviewer_id = ? OR reviewee_id = ? OR booking_id IN ($in_b)")->execute([$user_id, $user_id]);
        $pdo->prepare("DELETE FROM complaints WHERE complainant_id = ? OR respondent_id = ?")->execute([$user_id, $user_id]);
        $pdo->exec("UPDATE complaints SET booking_id = NULL WHERE booking_id IN ($in_b)");
        $pdo->exec("DELETE FROM bookings WHERE id IN ($in_b)");
        $pdo->prepare("DELETE FROM job_matches WHERE worker_id = ?")->execute([$user_id]);
        $pdo->prepare("DELETE FROM job_requests WHERE client_id = ?")->execute([$user_id]);   // their applicants go with it (CASCADE)
        $pdo->prepare("DELETE FROM messages WHERE sender_id = ? OR receiver_id = ?")->execute([$user_id, $user_id]);
        $pdo->prepare("DELETE FROM notifications WHERE user_id = ?")->execute([$user_id]);
        $pdo->prepare("DELETE FROM admin_logs WHERE admin_id = ?")->execute([$user_id]);
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$user_id]);              // worker_profiles: CASCADE

        $pdo->prepare("INSERT INTO admin_logs (admin_id, action, details) VALUES (?, 'delete_user', ?)")
            ->execute([$admin_id, "Deleted {$user['role']} #{$user_id} {$user['full_name']} <{$user['email']}>" . ($reason !== '' ? ". Reason: $reason" : '')]);

        $pdo->prepare("DELETE FROM sms_inbox WHERE user_id = ?")->execute([$user_id]);
        $pdo->commit();
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        return 'The account could not be deleted: ' . $e->getMessage();
    }

    // Ratings this user gave are gone: recompute the trust scores they affected
    foreach ($rated_users as $rid) updateTrustScore($pdo, $rid);

    // Delete their uploaded ID documents and profile photo (Data Privacy Act: data is removed with the account)
    $root = realpath(__DIR__ . '/../assets/uploads');
    $paths = getVerificationDocs($files_row['verification_docs'] ?? '');
    if (!empty($files_row['profile_picture'])) $paths[] = $files_row['profile_picture'];
    foreach ($paths as $rel) {
        $abs = realpath(__DIR__ . '/../' . ltrim(str_replace('\\', '/', $rel), './'));
        if ($abs && $root && str_starts_with($abs, $root . DIRECTORY_SEPARATOR) && is_file($abs) && !str_contains(basename($abs), 'default')) {
            @unlink($abs);
        }
    }
    return true;
}

/** Record an admin action in admin_logs (the logged-in admin is the actor). */
function logAdminAction($pdo, $action, $target_id, $details) {
    try {
        $pdo->prepare("INSERT INTO admin_logs (admin_id, action, details) VALUES (?, ?, ?)")
            ->execute([(int)($_SESSION['user_id'] ?? 0), $action, "User #" . (int)$target_id . ": " . $details]);
    } catch (Throwable $e) {
        error_log('admin log failed: ' . $e->getMessage());
    }
}

/**
 * Ban (or unban) a user account. Banned users can't log in and are signed out on their next page load.
 */
function setUserBan($pdo, $user_id, $admin_id, $banned, $reason = '') {
    if ((int)$user_id === (int)$admin_id) return 'You cannot ban your own account.';
    $s = $pdo->prepare("UPDATE users SET is_banned = ?, banned_reason = ?, banned_at = ? WHERE id = ? AND role <> 'admin'");
    $s->execute([$banned ? 1 : 0, $banned ? mb_substr($reason, 0, 255) : null, $banned ? date('Y-m-d H:i:s') : null, $user_id]);
    if (!$s->rowCount()) return 'This account could not be updated (admins cannot be banned).';
    $pdo->prepare("INSERT INTO admin_logs (admin_id, action, details) VALUES (?, ?, ?)")
        ->execute([$admin_id, $banned ? 'ban_user' : 'unban_user', "User #" . (int)$user_id . ($reason !== '' ? ". Reason: $reason" : '')]);
    if (!$banned) {
        notifyUser($pdo, $user_id, 'system', 'Account restored', 'Your TrabaHanap account has been restored. Please follow the community rules.', 'modules/{role}/dashboard.php');
    }
    return true;
}

/**
 * Turn the users.verification_docs value into a list of file paths relative to the
 * project root (e.g. "assets/uploads/verification/x.png").
 * Handles the JSON list format, the older single-path format, and "../../" prefixes.
 * Only paths inside assets/uploads/ are returned.
 */
function getVerificationDocs($raw) {
    $raw = trim((string)$raw);
    if ($raw === '') return [];
    $decoded = json_decode($raw, true);
    $list = is_array($decoded) ? $decoded : [$raw];

    $docs = [];
    foreach ($list as $path) {
        $path = str_replace('\\', '/', trim((string)$path));
        $path = preg_replace('#^(\./|\.\./)+#', '', $path);          // strip leading ./ and ../
        if (str_starts_with($path, 'assets/uploads/') && !str_contains($path, '..')) {
            $docs[] = $path;
        }
    }
    return array_values(array_unique($docs));
}

/**
 * URL (from a page in modules/<role>/) for a stored document path such as
 * "assets/uploads/verification/a b.png" → "../../assets/uploads/verification/a%20b.png".
 */
function docUrl($rel) {
    // ID documents are private: served by modules/shared/document.php after an access check
    return '../shared/document.php/' . implode('/', array_map('rawurlencode', explode('/', $rel)));
}

/**
 * Attributes for a button that opens the shared document viewer (assets/js/docviewer.js).
 * Already HTML-escaped: echo it straight into the tag.
 */
function docViewerAttrs(array $docs, $index = 0, $title = 'Verification documents') {
    $urls = array_map('docUrl', array_values($docs));
    return 'data-doc-viewer data-docs="' . htmlspecialchars(json_encode($urls, JSON_UNESCAPED_SLASHES), ENT_QUOTES) . '"'
        . ' data-index="' . (int)$index . '" data-title="' . htmlspecialchars($title, ENT_QUOTES) . '"';
}

/** <link> + <script> tags for the shared document viewer. */
function docViewerAssets() {
    $base = defined('BASE_URL') ? BASE_URL : '/trabahador/';
    return '<link rel="stylesheet" href="' . $base . 'assets/css/docviewer.css?v=2">'
        . '<script src="' . $base . 'assets/js/docviewer.js?v=2" defer></script>';
}

/**
 * Map any saved language value to one of the two supported options.
 * Older free-text values (e.g. "English (United States)", "Filipino") are mapped too.
 */
function normalizeLanguage($value) {
    $v = strtolower((string)$value);
    return (str_contains($v, 'tagalog') || str_contains($v, 'filipino')) ? 'Tagalog' : 'English';
}

/**
 * Get the name of a service category by ID.
 */
function getCategoryName($pdo, $id) {
    if (!$id) return 'Not set';
    $stmt = $pdo->prepare("SELECT name FROM service_categories WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetchColumn() ?: 'Unknown';
}

/**
 * Calculate a user's average trust score based on ratings.
 */
function getTrustScore($pdo, $user_id) {
    $stmt = $pdo->prepare("SELECT AVG(rating) FROM ratings WHERE reviewee_id = ?");
    $stmt->execute([$user_id]);
    $avg = $stmt->fetchColumn();
    return $avg ? round($avg, 2) : 0;
}

/**
 * Update the user's trust score in the database.
 */
function updateTrustScore($pdo, $user_id) {
    $score = getTrustScore($pdo, $user_id);
    $stmt = $pdo->prepare("UPDATE users SET trust_score = ? WHERE id = ?");
    $stmt->execute([$score, $user_id]);
}

/**
 * Count unread notifications for a user.
 */
function getUnreadNotifications($pdo, $user_id) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
    $stmt->execute([$user_id]);
    return $stmt->fetchColumn();
}

/**
 * Mark a specific notification as read.
 */
function markNotificationRead($pdo, $notification_id, $user_id) {
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?");
    return $stmt->execute([$notification_id, $user_id]);
}

/**
 * Mark all notifications for a user as read.
 */
function markAllNotificationsRead($pdo, $user_id) {
    $stmt = $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
    return $stmt->execute([$user_id]);
}
?>