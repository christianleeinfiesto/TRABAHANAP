<?php
/**
 * Background check for SMS replies from workers ("YES 123" / "NO 123").
 * Called quietly by assets/js/theme.js on every page while someone is logged in.
 * smsInboxSync() is throttled, so textbee is asked at most every SMS_INBOX_POLL_SECONDS.
 */
require_once '../../includes/config.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false]);
    exit;
}
session_write_close();   // don't block the user's other requests while textbee answers

try {
    $n = smsInboxSync($pdo);
    echo json_encode(['ok' => true, 'processed' => $n]);
} catch (Throwable $e) {
    error_log('sms_sync: ' . $e->getMessage());
    echo json_encode(['ok' => false]);
}
