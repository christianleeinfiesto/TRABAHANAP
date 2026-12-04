<?php
/**
 * JSON endpoint for in-app chat.
 *   POST action=send   receiver_id, message   → saves to MySQL and notifies the receiver
 *   GET  action=fetch  with, after            → messages with that user newer than message id "after"
 */
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';

header('Content-Type: application/json');

if (!isLoggedIn()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Not logged in.']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];
$action = $_REQUEST['action'] ?? '';

// Suspended or deleted accounts can't keep chatting from an old session
$s = $pdo->prepare("SELECT is_banned FROM users WHERE id = ?");
$s->execute([$user_id]);
$banned = $s->fetchColumn();
if ($banned === false || (int)$banned === 1) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Your account is suspended.']);
    exit;
}

function formatMessage($m, $user_id) {
    return [
        'id'        => (int)$m['id'],
        'sender_id' => (int)$m['sender_id'],
        'mine'      => (int)$m['sender_id'] === $user_id,
        'name'      => $m['full_name'],
        'message'   => $m['message'],
        'sent_at'   => date('M d, h:i A', strtotime($m['sent_at'])),
    ];
}

// ----------------------------------------------
// SEND
// ----------------------------------------------
if ($action === 'send' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $receiver = (int)($_POST['receiver_id'] ?? 0);
    $text = trim($_POST['message'] ?? '');

    if ($text === '' || mb_strlen($text) > 2000) {
        echo json_encode(['success' => false, 'message' => 'Message must be 1–2000 characters.']);
        exit;
    }
    if ($receiver === $user_id || !getUser($pdo, $receiver)) {
        echo json_encode(['success' => false, 'message' => 'Invalid recipient.']);
        exit;
    }

    $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, message) VALUES (?, ?, ?)")
        ->execute([$user_id, $receiver, $text]);
    $id = (int)$pdo->lastInsertId();

    notifyUser($pdo, $receiver, 'message', 'New Message', "You have a new message from " . $_SESSION['full_name'],
        'modules/shared/messaging.php?with=' . (int)$_SESSION['user_id']);

    $stmt = $pdo->prepare("SELECT m.*, u.full_name FROM messages m JOIN users u ON u.id = m.sender_id WHERE m.id = ?");
    $stmt->execute([$id]);
    echo json_encode(['success' => true, 'data' => formatMessage($stmt->fetch(PDO::FETCH_ASSOC), $user_id)]);
    exit;
}

// ----------------------------------------------
// FETCH
// ----------------------------------------------
if ($action === 'fetch') {
    $with = (int)($_GET['with'] ?? 0);
    $after = (int)($_GET['after'] ?? 0);

    $stmt = $pdo->prepare("
        SELECT m.*, u.full_name FROM messages m
        JOIN users u ON u.id = m.sender_id
        WHERE ((m.sender_id = ? AND m.receiver_id = ?) OR (m.sender_id = ? AND m.receiver_id = ?))
          AND m.id > ?
        ORDER BY m.id ASC
    ");
    $stmt->execute([$user_id, $with, $with, $user_id, $after]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $pdo->prepare("UPDATE messages SET is_read = 1 WHERE sender_id = ? AND receiver_id = ? AND is_read = 0")
        ->execute([$with, $user_id]);

    echo json_encode(['success' => true, 'data' => array_map(fn($m) => formatMessage($m, $user_id), $rows)]);
    exit;
}

echo json_encode(['success' => false, 'message' => 'Unknown action.']);
