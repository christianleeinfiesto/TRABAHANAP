<?php
/**
 * TrabaHanap Assistant endpoint. POST message=... → {"response": "..."}
 * Answers for the signed-in admin, client or worker (see includes/chatbot.php).
 */
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/chatbot.php';

header('Content-Type: application/json; charset=utf-8');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['response' => '🔒 Your session has ended. Please log in again.']);
    exit;
}
requireLogin();   // also signs out banned or deleted accounts

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    http_response_code(405);
    echo json_encode(['response' => 'Send your question with POST.']);
    exit;
}

$message = mb_substr(trim((string)($_POST['message'] ?? '')), 0, 500);

try {
    $user = getUser($pdo, $_SESSION['user_id']);
    $reply = $user ? chatbotReply($pdo, $user, $message) : '🔒 Your account could not be found. Please log in again.';
} catch (Throwable $e) {
    error_log('Chatbot error: ' . $e->getMessage());
    $reply = '⚠️ Sorry, something went wrong while looking that up. Please try again.';
}

echo json_encode(['response' => $reply], JSON_UNESCAPED_UNICODE);
