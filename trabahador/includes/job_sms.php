<?php
/**
 * Job invites by SMS, with answers by SMS reply.
 *
 *  1. A client posts a job → every verified worker in that category gets an in-app
 *     notification and an SMS:  "... Reply YES 123 to apply or NO 123 to decline."
 *  2. The worker replies from their registered number. The textbee app on the SMS phone
 *     forwards the reply to textbee, and it reaches us by:
 *       - polling (smsInboxSync) – works on localhost/XAMPP, runs at most every
 *         SMS_INBOX_POLL_SECONDS while someone has the site open, or from cron/sms_inbox.php
 *       - webhook (api/textbee_webhook.php) – instant, needs a public URL
 *  3. YES = the same as tapping "Apply" in the app (the client sees a new applicant).
 *     NO  = the job is hidden from that worker. Both get a confirmation SMS.
 *
 * Requires: "Receive SMS" switched on in the textbee app (Settings → SMS) and the SMS permission.
 */

if (!defined('SMS_INBOX_POLL_SECONDS')) define('SMS_INBOX_POLL_SECONDS', 20);

const SMS_YES_WORDS = ['YES', 'Y', 'OO', 'OPO', 'ACCEPT', 'APPLY', 'OK', 'OKAY', 'SIGE', 'G'];
const SMS_NO_WORDS  = ['NO', 'N', 'HINDI', 'DI', 'DECLINE', 'AYAW', 'PASS', 'REJECT'];

// ------------------------------------------------------------
// Helpers
// ------------------------------------------------------------

/** 639XXXXXXXXX for any PH mobile format, or '' when it isn't one. */
function smsNormalizePhone($phone) {
    $d = preg_replace('/\D/', '', (string)$phone);
    if (str_starts_with($d, '09') && strlen($d) === 11) $d = '63' . substr($d, 1);
    if (str_starts_with($d, '9') && strlen($d) === 10)  $d = '63' . $d;
    return preg_match('/^639\d{9}$/', $d) ? $d : '';
}

/** Plain ASCII so the SMS stays a single 160-character GSM text (₱, ñ or emoji make it Unicode). */
function smsPlain($text, $max) {
    $t = str_replace(['₱', 'ñ', 'Ñ', '–', '—', '’', '‘', '“', '”'], ['PHP ', 'n', 'N', '-', '-', "'", "'", '"', '"'], (string)$text);
    $t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t) ?: preg_replace('/[^\x20-\x7E]/', '', $t);
    $t = trim(preg_replace('/\s+/', ' ', $t));
    return strlen($t) > $max ? rtrim(substr($t, 0, $max - 2)) . '..' : $t;
}

/** The worker who owns this phone number, or null. */
function smsFindWorker($pdo, $sender) {
    $n = smsNormalizePhone($sender);
    if ($n === '') return null;
    $stmt = $pdo->prepare("SELECT id, full_name, phone, is_verified, is_banned FROM users WHERE role = 'worker' AND phone LIKE ?");
    $stmt->execute(['%' . substr($n, 3)]);   // last 9 digits, then compare exactly
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $u) {
        if (smsNormalizePhone($u['phone']) === $n) return $u;
    }
    return null;
}

// ------------------------------------------------------------
// 1. Sending invites when a job is posted
// ------------------------------------------------------------

/**
 * The invite text, kept to one 160-character SMS: the address, then the title, are
 * shortened to make room. Example:
 * "TrabaHanap job #128: Fix leaking sink (Plumbing) PHP 1,500, Jaro, Iloilo City, Dec 10 9:00AM. Reply YES 128 to apply, NO 128 to decline."
 */
function jobInviteSms(array $job) {
    $id   = (int)$job['id'];
    $when = $job['preferred_date'] ? date('M j', strtotime($job['preferred_date'])) : '';
    if (!empty($job['preferred_time'])) $when .= ' ' . date('g:iA', strtotime($job['preferred_time']));
    $when = trim($when);

    $build = function ($title, $addr) use ($id, $job, $when) {
        return "TrabaHanap job #$id: $title (" . smsPlain($job['category_name'] ?? '', 15) . ') PHP ' . number_format((float)$job['budget'], 0)
             . ($addr !== '' ? ", $addr" : '') . ($when !== '' ? ", $when" : '')
             . ". Reply YES $id to apply, NO $id to decline.";
    };
    $title = smsPlain($job['title'], 40);
    $addr  = smsPlain($job['address'], 40);
    $over  = strlen($build($title, $addr)) - 160;
    if ($over > 0) $addr = strlen($addr) - $over >= 12 ? smsPlain($addr, strlen($addr) - $over) : '';
    $over  = strlen($build($title, $addr)) - 160;
    if ($over > 0) $title = smsPlain($title, max(12, strlen($title) - $over));
    return $build($title, $addr);
}

/**
 * Invite every verified worker in the job's category: in-app notification + SMS.
 * Returns the number of workers invited.
 */
function inviteWorkersToJob($pdo, $job_id) {
    $stmt = $pdo->prepare("SELECT j.*, c.name AS category_name FROM job_requests j JOIN service_categories c ON c.id = j.category_id WHERE j.id = ?");
    $stmt->execute([$job_id]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$job) return 0;

    $stmt = $pdo->prepare("SELECT u.id, u.phone FROM users u
                           JOIN worker_profiles wp ON u.id = wp.user_id
                           WHERE u.role = 'worker' AND u.is_verified = 1 AND u.is_banned = 0 AND wp.service_category_id = ?");
    $stmt->execute([$job['category_id']]);
    $workers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $sms = jobInviteSms($job);

    $ins = $pdo->prepare("INSERT IGNORE INTO job_invites (job_id, worker_id, sms_sent) VALUES (?, ?, ?)");
    foreach ($workers as $w) {
        notifyUser($pdo, $w['id'], 'job_match',
            'New Job Available: ' . $job['title'],
            'A new job matching your skills has been posted. Budget: ₱' . number_format((float)$job['budget'], 2) . ' | Location: ' . $job['address']
                . ' | You can also reply YES ' . $job['id'] . ' or NO ' . $job['id'] . ' to our SMS.',
            'modules/worker/view_job.php?id=' . (int)$job['id'], false);   // false: the job offer SMS below is sent instead
        $sent = isPhMobile($w['phone'] ?? '') ? sendSMS($w['phone'], $sms) : false;
        $ins->execute([$job['id'], $w['id'], $sent ? 1 : 0]);
    }
    return count($workers);
}

// ------------------------------------------------------------
// 2. Accept / decline (shared by the app and SMS replies)
// ------------------------------------------------------------

/**
 * Apply a worker to a job. $via is 'app' or 'sms'.
 * Returns ['ok' => bool, 'code' => applied|already|closed|not_found, 'job' => row|null].
 */
function applyWorkerToJob($pdo, $worker_id, $job_id, $via = 'app') {
    $stmt = $pdo->prepare("SELECT id, client_id, title, status FROM job_requests WHERE id = ?");
    $stmt->execute([$job_id]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$job) return ['ok' => false, 'code' => 'not_found', 'job' => null];

    $stmt = $pdo->prepare("SELECT status FROM job_matches WHERE job_id = ? AND worker_id = ?");
    $stmt->execute([$job_id, $worker_id]);
    if ($stmt->fetchColumn() !== false) return ['ok' => false, 'code' => 'already', 'job' => $job];
    if ($job['status'] !== 'open') return ['ok' => false, 'code' => 'closed', 'job' => $job];

    $pdo->prepare("INSERT INTO job_matches (job_id, worker_id, status) VALUES (?, ?, 'pending')")->execute([$job_id, $worker_id]);
    $pdo->prepare("INSERT INTO job_invites (job_id, worker_id, status, responded_via, responded_at) VALUES (?, ?, 'accepted', ?, NOW())
                   ON DUPLICATE KEY UPDATE status = 'accepted', responded_via = VALUES(responded_via), responded_at = NOW()")
        ->execute([$job_id, $worker_id, $via]);

    $name = $pdo->prepare("SELECT full_name FROM users WHERE id = ?");
    $name->execute([$worker_id]);
    notifyUser($pdo, $job['client_id'], 'booking_update', 'New Worker Applied',
        ($name->fetchColumn() ?: 'A worker') . ' applied to your job: ' . $job['title'] . ($via === 'sms' ? ' (replied by SMS)' : ''),
        'modules/client/job_details.php?id=' . (int)$job_id . '#applicants');
    return ['ok' => true, 'code' => 'applied', 'job' => $job];
}

/**
 * Decline (not interested). The job is hidden from the worker's available jobs.
 * Returns ['ok' => bool, 'code' => declined|already_applied|not_found, 'job' => row|null].
 */
function declineJobInvite($pdo, $worker_id, $job_id, $via = 'app') {
    $stmt = $pdo->prepare("SELECT id, client_id, title, status FROM job_requests WHERE id = ?");
    $stmt->execute([$job_id]);
    $job = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$job) return ['ok' => false, 'code' => 'not_found', 'job' => null];

    $stmt = $pdo->prepare("SELECT 1 FROM job_matches WHERE job_id = ? AND worker_id = ?");
    $stmt->execute([$job_id, $worker_id]);
    if ($stmt->fetchColumn()) return ['ok' => false, 'code' => 'already_applied', 'job' => $job];

    $pdo->prepare("INSERT INTO job_invites (job_id, worker_id, status, responded_via, responded_at) VALUES (?, ?, 'declined', ?, NOW())
                   ON DUPLICATE KEY UPDATE status = 'declined', responded_via = VALUES(responded_via), responded_at = NOW()")
        ->execute([$job_id, $worker_id, $via]);
    return ['ok' => true, 'code' => 'declined', 'job' => $job];
}

// ------------------------------------------------------------
// 3. Handling an SMS reply
// ------------------------------------------------------------

/** ['yes'|'no'|null, job id|null] from a reply such as "yes 123", "Oo #123", "NO". */
function parseJobReply($text) {
    $t = strtoupper(trim((string)$text));
    preg_match('/\d+/', $t, $m);
    $job_id = isset($m[0]) ? (int)$m[0] : null;
    $first = preg_split('/[^A-Z]+/', $t, -1, PREG_SPLIT_NO_EMPTY)[0] ?? '';
    $action = in_array($first, SMS_YES_WORDS, true) ? 'yes' : (in_array($first, SMS_NO_WORDS, true) ? 'no' : null);
    return [$action, $job_id];
}

/**
 * Process one received SMS (each textbee message id only once).
 * Returns a short description of what happened (also saved in sms_inbox.result).
 */
function handleIncomingSms($pdo, $sms_id, $sender, $message, $received_at = null) {
    $ins = $pdo->prepare("INSERT IGNORE INTO sms_inbox (sms_id, sender, message, received_at) VALUES (?, ?, ?, ?)");
    $ins->execute([(string)$sms_id, mb_substr((string)$sender, 0, 20), mb_substr((string)$message, 0, 500),
                   $received_at ? date('Y-m-d H:i:s', strtotime($received_at)) : null]);
    if ($ins->rowCount() === 0) return 'duplicate';
    $row_id = $pdo->lastInsertId();

    $finish = function ($result, $user_id = null) use ($pdo, $row_id) {
        $pdo->prepare("UPDATE sms_inbox SET result = ?, user_id = ? WHERE id = ?")->execute([mb_substr($result, 0, 255), $user_id, $row_id]);
        return $result;
    };

    $worker = smsFindWorker($pdo, $sender);
    if (!$worker) return $finish('ignored: sender is not a registered worker');   // no reply to strangers
    $wid = (int)$worker['id'];
    if ((int)$worker['is_banned'] === 1) return $finish('ignored: account suspended', $wid);

    [$action, $job_id] = parseJobReply($message);

    // Open invites this worker hasn't answered yet
    $open = $pdo->prepare("SELECT ji.job_id FROM job_invites ji JOIN job_requests j ON j.id = ji.job_id
                           WHERE ji.worker_id = ? AND ji.status = 'sent' AND j.status = 'open' ORDER BY ji.created_at DESC");
    $open->execute([$wid]);
    $open_ids = $open->fetchAll(PDO::FETCH_COLUMN);

    if ($action === null) {
        if (!$open_ids) return $finish('ignored: not a job reply', $wid);
        sendSMS($worker['phone'], 'TrabaHanap: To answer a job, reply YES or NO with the job number, e.g. YES ' . $open_ids[0] . ' or NO ' . $open_ids[0] . '.');
        return $finish('help sent: reply not understood', $wid);
    }

    if ($job_id === null) {
        if (count($open_ids) === 1) {
            $job_id = (int)$open_ids[0];
        } else {
            sendSMS($worker['phone'], $open_ids
                ? 'TrabaHanap: You have ' . count($open_ids) . ' job offers. Please add the job number, e.g. ' . strtoupper($action) . ' ' . $open_ids[0] . '. Open jobs: #' . implode(', #', array_slice($open_ids, 0, 5)) . '.'
                : 'TrabaHanap: You have no open job offers right now. Please add the job number, e.g. YES 123.');
            return $finish('help sent: job number missing', $wid);
        }
    }

    if ($action === 'yes') {
        $r = applyWorkerToJob($pdo, $wid, $job_id, 'sms');
        $title = $r['job'] ? smsPlain($r['job']['title'], 40) : '';
        $reply = match ($r['code']) {
            'applied'   => "TrabaHanap: You applied to job #$job_id ($title). The client will review your application. We'll text you once you're accepted.",
            'already'   => "TrabaHanap: You already applied to job #$job_id ($title). Open the app to check its status.",
            'closed'    => "TrabaHanap: Sorry, job #$job_id ($title) is no longer accepting applications.",
            default     => "TrabaHanap: Job #$job_id was not found. Please check the number and try again.",
        };
    } else {
        $r = declineJobInvite($pdo, $wid, $job_id, 'sms');
        $title = $r['job'] ? smsPlain($r['job']['title'], 40) : '';
        $reply = match ($r['code']) {
            'declined'        => "TrabaHanap: You declined job #$job_id ($title). We won't show it to you again. Thank you!",
            'already_applied' => "TrabaHanap: You already applied to job #$job_id ($title), so it can't be declined by SMS. Open the app to see it.",
            default           => "TrabaHanap: Job #$job_id was not found. Please check the number and try again.",
        };
    }
    sendSMS($worker['phone'], $reply);
    return $finish("$action #$job_id: {$r['code']}", $wid);
}

// ------------------------------------------------------------
// 4. Getting replies from textbee
// ------------------------------------------------------------

/**
 * Check a textbee webhook's X-Textbee-Signature header: "t=<unix time>,v1=<hex>",
 * where v1 = HMAC-SHA256("<t>.<raw body>", secret). Rejects signatures older than 5 minutes.
 */
function textbeeSignatureValid($raw_body, $header, $secret) {
    if ($secret === '' || $header === '') return false;
    $parts = [];
    foreach (explode(',', $header) as $p) {
        [$k, $v] = array_pad(explode('=', trim($p), 2), 2, '');
        $parts[$k] = $v;
    }
    $t = (int)($parts['t'] ?? 0);
    if (!$t || abs(time() - $t) > 300) return false;
    return hash_equals(hash_hmac('sha256', $t . '.' . $raw_body, $secret), strtolower($parts['v1'] ?? ''));
}

/**
 * Fetch new received SMS from textbee and handle them.
 * Throttled: runs at most once every SMS_INBOX_POLL_SECONDS unless $force.
 * Returns the number of messages processed, or null when skipped.
 */
function smsInboxSync($pdo, $force = false) {
    if (!smsConfigured()) return null;
    $state_file = __DIR__ . '/../sms_inbox_state.json';

    $fh = @fopen($state_file, 'c+');
    if (!$fh || !flock($fh, LOCK_EX | LOCK_NB)) return null;   // another request is already syncing
    $state = json_decode(stream_get_contents($fh), true) ?: [];
    $now = time();
    if (!$force && ($now - ($state['last_run'] ?? 0)) < SMS_INBOX_POLL_SECONDS) { flock($fh, LOCK_UN); fclose($fh); return null; }

    // First run: only look back 1 hour, so old texts on the SMS phone aren't answered
    $from = $state['from'] ?? gmdate('Y-m-d\TH:i:s.000\Z', $now - 3600);
    $processed = 0;
    $cursor = null;
    $newest = $from;
    $error = null;

    for ($page = 0; $page < 5; $page++) {
        $q = ['direction' => 'received', 'order' => 'asc', 'limit' => 50];
        if ($cursor) $q['cursor'] = $cursor; else $q['from'] = $from;
        $ch = curl_init('https://api.textbee.dev/api/v1/gateway/messages?' . http_build_query($q));
        curl_setopt_array($ch, [
            CURLOPT_HTTPHEADER     => ['x-api-key: ' . TEXTBEE_API_KEY],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 8,
        ]);
        $res = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($res === false) $error = 'cURL: ' . curl_error($ch);
        curl_close($ch);
        if ($res === false || $status >= 300) { $error = $error ?? "HTTP $status " . mb_substr((string)$res, 0, 200); break; }

        $body = json_decode($res, true);
        foreach ($body['data'] ?? [] as $msg) {
            if (($msg['direction'] ?? 'received') !== 'received') continue;
            try {
                $r = handleIncomingSms($pdo, $msg['_id'] ?? '', $msg['sender'] ?? '', $msg['message'] ?? '', $msg['receivedAt'] ?? null);
                if ($r !== 'duplicate') $processed++;
            } catch (Throwable $e) {
                error_log('SMS reply failed: ' . $e->getMessage());
            }
            if (!empty($msg['createdAt']) && $msg['createdAt'] > $newest) $newest = $msg['createdAt'];
        }
        $cursor = !empty($body['meta']['hasMore']) ? ($body['meta']['nextCursor'] ?? null) : null;
        if (!$cursor) break;
    }

    $state = ['last_run' => $now, 'from' => $newest, 'last_error' => $error, 'last_processed' => $processed];
    ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($state, JSON_PRETTY_PRINT));
    flock($fh, LOCK_UN); fclose($fh);
    if ($error) @file_put_contents(__DIR__ . '/../sms_log.txt', date('Y-m-d H:i:s') . " | INBOX: $error\n", FILE_APPEND);
    return $processed;
}
