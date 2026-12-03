<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();

$user_id = (int)$_SESSION['user_id'];
$with = (int)($_GET['with'] ?? 0);

$chat_partner = null;
if ($with && $with !== $user_id) {
    $chat_partner = getUser($pdo, $with);
}
if (!$chat_partner) $with = 0;

// Contacts: everyone you have exchanged messages with, newest conversation first, with unread counts
$stmt = $pdo->prepare("
    SELECT u.id, u.full_name, u.profile_picture,
           MAX(m.id) AS last_id,
           SUM(CASE WHEN m.receiver_id = ? AND m.is_read = 0 THEN 1 ELSE 0 END) AS unread
    FROM messages m
    JOIN users u ON u.id = IF(m.sender_id = ?, m.receiver_id, m.sender_id)
    WHERE m.sender_id = ? OR m.receiver_id = ?
    GROUP BY u.id, u.full_name, u.profile_picture
    ORDER BY last_id DESC
");
$stmt->execute([$user_id, $user_id, $user_id, $user_id]);
$contacts = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Opening a new conversation from a link (?with=ID) – show that person even with no messages yet
if ($chat_partner && !in_array($with, array_map('intval', array_column($contacts, 'id')), true)) {
    array_unshift($contacts, ['id' => $with, 'full_name' => $chat_partner['full_name'], 'profile_picture' => $chat_partner['profile_picture'] ?? null, 'unread' => 0]);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Messages – TrabaHanap</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { background: var(--th-bg); font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; }
        .chat-wrapper { background: var(--th-surface); border-radius: 6px; box-shadow: 0 8px 30px rgba(0,0,0,0.08); overflow: hidden; height: 70vh; min-height: 450px; display: flex; }
        .contacts { width: 300px; border-right: 1px solid var(--th-border); display: flex; flex-direction: column; flex-shrink: 0; }
        .contacts-header { padding: 16px 20px; font-weight: 700; border-bottom: 1px solid var(--th-border); }
        .contacts-list { overflow-y: auto; flex: 1; }
        .contact { display: flex; align-items: center; gap: 12px; padding: 12px 20px; text-decoration: none; color: var(--th-text); border-left: 4px solid transparent; }
        .contact:hover { background: var(--th-surface-2); color: var(--th-text); }
        .contact.active { background: var(--th-brand-soft); border-left-color: #7ab929; }
        .contact .avatar { width: 40px; height: 40px; border-radius: 50%; object-fit: cover; background: #7ab929; color: white; display: flex; align-items: center; justify-content: center; font-weight: 700; flex-shrink: 0; }
        .contact .name { flex: 1; font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .contact .unread { background: #dc3545; color: white; border-radius: 6px; font-size: 11px; padding: 2px 8px; }
        .chat { flex: 1; display: flex; flex-direction: column; min-width: 0; }
        .chat-header { padding: 16px 20px; border-bottom: 1px solid var(--th-border); font-weight: 700; display: flex; align-items: center; justify-content: space-between; }
        .live-dot { font-size: 12px; font-weight: 500; color: var(--th-muted); }
        .live-dot i { font-size: 8px; vertical-align: middle; }
        .chat-body { flex: 1; overflow-y: auto; padding: 20px; background: var(--th-surface-2); display: flex; flex-direction: column; gap: 8px; }
        .bubble-row { display: flex; flex-direction: column; max-width: 75%; }
        .bubble-row.mine { align-self: flex-end; align-items: flex-end; }
        .bubble-row.theirs { align-self: flex-start; align-items: flex-start; }
        .bubble { padding: 10px 14px; border-radius: 6px; font-size: 14px; white-space: pre-wrap; word-break: break-word; }
        .mine .bubble { background: #7ab929; color: white; border-bottom-right-radius: 4px; }
        .theirs .bubble { background: var(--th-surface); color: var(--th-text); border-bottom-left-radius: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.06); }
        .bubble-time { font-size: 11px; color: var(--th-muted); margin-top: 2px; }
        .chat-input { display: flex; gap: 8px; padding: 12px 16px; border-top: 1px solid var(--th-border); }
        .chat-input textarea { flex: 1; resize: none; border-radius: 6px; border: 2px solid var(--th-border); padding: 8px 16px; }
        .chat-input textarea:focus { border-color: #7ab929; box-shadow: 0 0 0 0.2rem rgba(122,185,41,0.15); outline: none; }
        .chat-input button { border-radius: 50%; width: 44px; height: 44px; flex-shrink: 0; }
        .empty-state { flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: center; color: var(--th-muted); text-align: center; padding: 20px; }
        .empty-state i { font-size: 48px; color: #ccc; margin-bottom: 10px; }
        @media (max-width: 768px) {
            .chat-wrapper { flex-direction: column; height: auto; }
            .contacts { width: 100%; border-right: none; border-bottom: 1px solid var(--th-border); max-height: 200px; }
            .chat { height: 60vh; }
        }
    </style>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=7">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=2"></script>
</head>
<body>

    <div class="container mt-3">
        <a href="javascript:history.back()" class="btn btn-secondary btn-sm"><i class="fas fa-arrow-left me-2"></i> Back</a>
    </div>

    <div class="container mt-3 mb-4">
        <div class="chat-wrapper">
            <!-- Contacts -->
            <div class="contacts">
                <div class="contacts-header"><i class="fas fa-comments text-success me-2"></i> Conversations</div>
                <div class="contacts-list" id="contactsList">
                    <?php if (!$contacts): ?>
                        <p class="text-muted small p-3 mb-0">No conversations yet.</p>
                    <?php endif; ?>
                    <?php foreach ($contacts as $c): ?>
                        <a href="?with=<?= (int)$c['id'] ?>" class="contact <?= $with === (int)$c['id'] ? 'active' : '' ?>" data-contact-id="<?= (int)$c['id'] ?>">
                            <?php if (!empty($c['profile_picture'])): ?>
                                <img src="../../<?= htmlspecialchars($c['profile_picture']) ?>" class="avatar" alt="">
                            <?php else: ?>
                                <span class="avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr($c['full_name'] ?? '?', 0, 1))) ?></span>
                            <?php endif; ?>
                            <span class="name"><?= htmlspecialchars($c['full_name']) ?></span>
                            <span class="unread" <?= ($c['unread'] > 0 && $with !== (int)$c['id']) ? '' : 'style="display:none;"' ?>><?= (int)$c['unread'] ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- Chat -->
            <div class="chat">
                <?php if ($with): ?>
                    <div class="chat-header">
                        <span><?= htmlspecialchars($chat_partner['full_name']) ?></span>
                        <span class="live-dot" id="liveStatus"><i class="fas fa-circle text-secondary"></i> Connecting…</span>
                    </div>
                    <div class="chat-body" id="chatBody"></div>
                    <form class="chat-input" id="chatForm">
                        <textarea id="chatInput" rows="1" maxlength="2000" placeholder="Type a message…" required></textarea>
                        <button type="submit" class="btn btn-success" id="sendBtn" title="Send"><i class="fas fa-paper-plane"></i></button>
                    </form>
                <?php else: ?>
                    <div class="empty-state">
                        <i class="fas fa-comment-dots"></i>
                        <h5>Select a conversation</h5>
                        <p class="small">Choose a contact on the left to start chatting.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <?php if (realtimeEnabled()): ?>
    <script src="https://cdn.jsdelivr.net/npm/@supabase/supabase-js@2.45.4/dist/umd/supabase.min.js"></script>
    <?php endif; ?>
    <script>
    const CHAT = {
        withId: <?= $with ?>,
        realtime: <?= realtimeEnabled() ? 'true' : 'false' ?>,
        supabaseUrl: <?= json_encode(SUPABASE_URL) ?>,
        supabaseKey: <?= json_encode(SUPABASE_ANON_KEY) ?>,
        channel: <?= json_encode(userRealtimeChannel($user_id)) ?>
    };
    let lastId = 0;
    let loading = false;

    const chatBody = document.getElementById('chatBody');
    const liveStatus = document.getElementById('liveStatus');

    function setStatus(live) {
        if (!liveStatus) return;
        liveStatus.innerHTML = live
            ? '<i class="fas fa-circle text-success"></i> Live'
            : '<i class="fas fa-circle text-warning"></i> Auto-refresh';
    }

    function renderMessage(m) {
        if (m.id <= lastId) return;
        lastId = m.id;
        const row = document.createElement('div');
        row.className = 'bubble-row ' + (m.mine ? 'mine' : 'theirs');
        const bubble = document.createElement('div');
        bubble.className = 'bubble';
        bubble.textContent = m.message;            // textContent = no HTML injection
        const time = document.createElement('div');
        time.className = 'bubble-time';
        time.textContent = m.sent_at;
        row.append(bubble, time);
        chatBody.appendChild(row);
    }

    function loadMessages() {
        if (!CHAT.withId || loading) return;
        loading = true;
        fetch(`messages_api.php?action=fetch&with=${CHAT.withId}&after=${lastId}`)
            .then(r => r.json())
            .then(res => {
                if (!res.success || !res.data.length) return;
                const atBottom = chatBody.scrollHeight - chatBody.scrollTop - chatBody.clientHeight < 80;
                res.data.forEach(renderMessage);
                if (atBottom || lastId === res.data[res.data.length - 1].id) chatBody.scrollTop = chatBody.scrollHeight;
            })
            .finally(() => { loading = false; });
    }

    function bumpUnread(contactId) {
        const link = document.querySelector(`.contact[data-contact-id="${contactId}"]`);
        if (!link) { window.location.reload(); return; }   // new person messaged you – refresh the list
        const badge = link.querySelector('.unread');
        badge.textContent = (parseInt(badge.textContent, 10) || 0) + 1;
        badge.style.display = '';
        document.getElementById('contactsList').prepend(link);
    }

    // ---------- Sending ----------
    const chatForm = document.getElementById('chatForm');
    if (chatForm) {
        const input = document.getElementById('chatInput');
        const sendBtn = document.getElementById('sendBtn');

        input.addEventListener('keydown', e => {
            if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); chatForm.requestSubmit(); }
        });

        chatForm.addEventListener('submit', e => {
            e.preventDefault();
            const text = input.value.trim();
            if (!text) return;
            sendBtn.disabled = true;
            const fd = new FormData();
            fd.append('action', 'send');
            fd.append('receiver_id', CHAT.withId);
            fd.append('message', text);
            fetch('messages_api.php', { method: 'POST', body: fd })
                .then(r => r.json())
                .then(res => {
                    if (res.success) {
                        input.value = '';
                        loadMessages();   // picks up our message plus anything that arrived meanwhile
                    } else {
                        alert(res.message || 'Message not sent.');
                    }
                })
                .catch(() => alert('Message not sent. Check your connection.'))
                .finally(() => { sendBtn.disabled = false; input.focus(); });
        });
    }

    // ---------- Receiving ----------
    loadMessages();

    if (CHAT.realtime && window.supabase) {
        const client = window.supabase.createClient(CHAT.supabaseUrl, CHAT.supabaseKey);
        client.channel(CHAT.channel)
            .on('broadcast', { event: 'new_message' }, ({ payload }) => {
                if (payload.from === CHAT.withId) loadMessages();
                else bumpUnread(payload.from);
            })
            .subscribe(status => {
                setStatus(status === 'SUBSCRIBED');
                if (status === 'SUBSCRIBED') loadMessages();   // catch anything missed while connecting
            });
        setInterval(loadMessages, 30000);   // safety net
    } else {
        setStatus(false);
        setInterval(loadMessages, 5000);    // no Supabase configured – simple polling
    }
    </script>
</body>
</html>
