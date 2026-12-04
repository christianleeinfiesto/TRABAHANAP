<?php
/**
 * textbee webhook – instant delivery of workers' SMS replies (needs a public URL).
 *
 * Set up in the textbee dashboard → Webhooks:
 *   URL:    https://<your-site>/trabahador/api/textbee_webhook.php
 *   Events: MESSAGE_RECEIVED
 *   Secret: the same value as TEXTBEE_WEBHOOK_SECRET in includes/config.php (20+ characters)
 *
 * The request is checked with the X-Textbee-Signature header:
 *   t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<raw body>" with the secret>
 * On localhost this isn't reachable; replies are then picked up by polling instead.
 */
require_once __DIR__ . '/../includes/config.php';
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || TEXTBEE_WEBHOOK_SECRET === '') {
    http_response_code(404);
    echo json_encode(['ok' => false]);
    exit;
}

$raw = file_get_contents('php://input');
if (!textbeeSignatureValid($raw, $_SERVER['HTTP_X_TEXTBEE_SIGNATURE'] ?? '', TEXTBEE_WEBHOOK_SECRET)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'bad signature']);
    exit;
}

$data = json_decode($raw, true);
if (($data['webhookEvent'] ?? '') !== 'MESSAGE_RECEIVED') {
    echo json_encode(['ok' => true, 'ignored' => true]);   // other events: nothing to do
    exit;
}

try {
    // smsId makes retries safe: the same message is only handled once
    $result = handleIncomingSms($pdo, $data['smsId'] ?? ($data['idempotencyKey'] ?? ''), $data['sender'] ?? '', $data['message'] ?? '', $data['receivedAt'] ?? null);
    echo json_encode(['ok' => true, 'result' => $result]);
} catch (Throwable $e) {
    error_log('textbee webhook: ' . $e->getMessage());
    http_response_code(500);   // textbee will retry
    echo json_encode(['ok' => false]);
}
