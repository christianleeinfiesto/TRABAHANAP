<?php
/**
 * TrabaHanap Assistant – a rule-based helper that answers questions from the database.
 *
 * chatbotReply() returns plain text that may contain **bold** and [label](modules/page.php)
 * links; assets/js/chatbot.js escapes it and turns those two into HTML.
 * Used by modules/shared/chatbot_api.php for admins, clients and workers.
 */

/**
 * Print the floating assistant widget (or, with $inlineSelector, a full chat panel inside that element).
 * Call it just before </body>; Font Awesome and theme.css must already be loaded.
 */
function chatbotWidget(array $user, $inlineSelector = null) {
    $base = defined('BASE_URL') ? BASE_URL : '/trabahador/';
    $first = explode(' ', trim($user['full_name']))[0] ?: 'there';
    $sets = [
        'admin'  => ['Admin Assistant',  ['System overview', 'How many workers?', 'Open complaints', 'Pending verifications', 'Top workers by trust score', 'Help']],
        'client' => ['Client Assistant', ['Create a job request', 'My open jobs', 'My applicants', 'Workers to rate', 'How does matching work?', 'Help']],
        'worker' => ['Worker Assistant', ['Available jobs', 'Jobs for me', 'My applications', 'Clients to rate', 'Help']],
    ];
    [$title, $suggestions] = $sets[$user['role']] ?? $sets['client'];
    $cfg = [
        'api'         => $base . 'modules/shared/chatbot_api.php',
        'base'        => $base,
        'title'       => $title,
        'greeting'    => "👋 Hi **$first**! I'm your TrabaHanap assistant. Ask me about your "
                         . ($user['role'] === 'admin' ? 'users, jobs and complaints' : ($user['role'] === 'worker' ? 'jobs and applications' : 'jobs and applicants'))
                         . ", or tap a suggestion below.",
        'suggestions' => $suggestions,
        'storageKey'  => 'trabachat-' . (int)$user['id'],
    ];
    if ($inlineSelector) $cfg['inline'] = $inlineSelector;
    $json = json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
    echo '<link rel="stylesheet" href="' . $base . 'assets/css/chatbot.css?v=2">' . "\n"
       . '<script src="' . $base . 'assets/js/chatbot.js?v=2"></script>' . "\n"
       . '<script>TrabaChat.mount(' . $json . ');</script>' . "\n";
}

// ---------- Message parsing helpers ----------

/** True if the message contains any of the words/phrases (matched at word start, so "job" also matches "jobs"). */
function cbHas($msg, ...$words) {
    foreach ($words as $w) {
        $re = str_replace('\ ', '\s+', preg_quote($w, '/'));
        if (preg_match('/\b' . $re . '/u', $msg)) return true;
    }
    return false;
}

/** True if the message contains any of these exact words. */
function cbWord($msg, ...$words) {
    foreach ($words as $w) {
        if (preg_match('/\b' . preg_quote($w, '/') . '\b/u', $msg)) return true;
    }
    return false;
}

function cbIsCount($msg) {
    return cbHas($msg, 'how many', 'count', 'number of', 'total', 'ilan');
}

/** A number in the message ("list 8 jobs"), kept between 1 and 20. */
function cbLimit($msg, $default = 5) {
    return preg_match('/\b(\d{1,3})\b/', $msg, $m) ? max(1, min(20, (int)$m[1])) : $default;
}

/** Job status mentioned in the message, or null. */
function cbJobStatus($msg) {
    if (cbHas($msg, 'in progress', 'in_progress', 'ongoing', 'active', 'accepted')) return 'in_progress';
    if (cbHas($msg, 'completed', 'complete', 'finished', 'done')) return 'completed';
    if (cbHas($msg, 'cancelled', 'canceled', 'cancel')) return 'cancelled';
    if (cbHas($msg, 'open', 'available', 'unassigned')) return 'open';
    return null;
}

/** Service category mentioned in the message (by name or trade, e.g. "plumber"), as [id, name], or null. */
function cbCategory($pdo, $msg) {
    static $cats = null;
    if ($cats === null) $cats = $pdo->query("SELECT id, name FROM service_categories")->fetchAll(PDO::FETCH_KEY_PAIR);
    $trades = [
        'plumbing' => ['plumb'], 'electrical' => ['electric'], 'carpentry' => ['carpent', 'wood'],
        'painting' => ['paint'], 'cleaning' => ['clean', 'housekeep'], 'construction' => ['construct', 'builder', 'mason'],
    ];
    foreach ($cats as $id => $name) {
        $key = strtolower($name);
        $needles = array_merge([$key], $trades[$key] ?? []);
        if (cbHas($msg, ...$needles)) return [(int)$id, $name];
    }
    return null;
}

function cbStatusLabel($status) {
    return ['open' => 'Open', 'in_progress' => 'In progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'][$status] ?? ucfirst((string)$status);
}

function cbPeso($n) { return '₱' . number_format((float)$n, 2); }

/** Strip characters that would break the [label](link) format. */
function cbClean($text) { return trim(str_replace(['[', ']', '*'], ['(', ')', ''], (string)$text)); }

function cbPlural($n, $word) { return $n == 1 ? $word : $word . 's'; }

// ---------- Entry point ----------

/**
 * Answer one chat message for the signed-in user.
 * $user is the users row of the person asking.
 */
function chatbotReply($pdo, array $user, $message) {
    $raw = trim(preg_replace('/\s+/', ' ', (string)$message));
    $msg = strtolower($raw);
    $msg = trim(preg_replace('/[?!.,]+/', ' ', $msg));
    $role = $user['role'];
    $first = cbClean(explode(' ', trim($user['full_name']))[0] ?: 'there');

    if ($msg === '') return chatbotHelp($role);

    // Clients: conversational job-request assistant (Objective 6a)
    if ($role === 'client') {
        $draftReply = cbDraftHandle($pdo, $user, $msg, $raw);
        if ($draftReply !== null) return $draftReply;
    }

    // Greetings and small talk (whole words only, so "this" or "which" don't count as "hi")
    if (str_word_count($msg) <= 4 && cbWord($msg, 'hi', 'hello', 'hey', 'kumusta', 'kamusta', 'musta', 'yo', 'good morning', 'good afternoon', 'good evening')) {
        return "👋 Hello, **$first**! What would you like to know? Type **help** to see what I can do.";
    }
    if (cbHas($msg, 'thank', 'salamat') || cbWord($msg, 'ty')) return "😊 You're welcome, $first! Anything else?";
    if (cbHas($msg, 'bye', 'goodbye', 'see you', 'paalam')) return "👋 Goodbye, $first! Have a great day.";
    if (cbHas($msg, 'help', 'what can you do', 'what do you do', 'commands', 'options', 'tulong') || $msg === 'menu') {
        return chatbotHelp($role);
    }
    if (cbHas($msg, 'who are you', 'what are you', 'your name')) {
        return "🤖 I'm the **TrabaHanap Assistant**. I look up your " . ($role === 'admin' ? 'system' : 'account') . " data and explain how things work. Type **help** to see examples.";
    }

    // Questions every role can ask
    if (cbHas($msg, 'dark mode', 'light mode', 'theme', 'appearance', 'night mode')) {
        return $role === 'admin'
            ? "🌓 Use the round **moon/sun button** at the bottom-left of any admin page to switch between light and dark mode."
            : "🌓 Open your [Profile](modules/$role/profile.php) and use the **Appearance** switch (Light / Dark) near the bottom.";
    }
    if (cbHas($msg, 'message', 'inbox', 'chat with')) {
        $s = $pdo->prepare("SELECT COUNT(*) FROM messages WHERE receiver_id = ? AND is_read = 0");
        $s->execute([$user['id']]);
        $n = (int)$s->fetchColumn();
        return "💬 You have **$n** unread " . cbPlural($n, 'message') . ". [Open Messages](modules/shared/messaging.php)";
    }
    if (cbHas($msg, 'notification', 'notif')) {
        $n = (int)getUnreadNotifications($pdo, $user['id']);
        return "🔔 You have **$n** unread " . cbPlural($n, 'notification') . ". [Open Notifications](modules/shared/notifications.php)";
    }
    if ($role !== 'admin') {
        if (cbHas($msg, 'password', 'change email', 'change my email')) {
            return "🔒 Go to your [Profile](modules/$role/profile.php) and open **Change Email & Password**.";
        }
        if (cbHas($msg, 'logout', 'log out', 'sign out')) {
            return "🚪 Open your [Profile](modules/$role/profile.php) and press **Log Out** at the bottom.";
        }
        if (cbHas($msg, 'report', 'complain', 'scam', 'abuse', 'harass')) {
            return "🚩 To report someone, press the red **flag button** on the job card you shared with them, or open the [Report page](modules/shared/report.php). The description is optional; an admin will review it.";
        }
        if (cbHas($msg, 'verif', 'verified', 'id upload', 'upload id', 'documents')) {
            return $user['is_verified']
                ? "✅ Your account is **verified**."
                : "⚠️ Your account is **not verified yet**. Upload a valid ID in your [Profile](modules/$role/profile.php?open_verify=1) and an admin will review it.";
        }
        if (cbHas($msg, 'trust', 'my rating', 'my score', 'reputation', 'stars')) {
            $s = $pdo->prepare("SELECT COUNT(*) FROM ratings WHERE reviewee_id = ?");
            $s->execute([$user['id']]);
            $cnt = (int)$s->fetchColumn();
            $score = number_format((float)$user['trust_score'], 2);
            return $cnt
                ? "⭐ Your trust score is **$score / 5** from **$cnt** " . cbPlural($cnt, 'review') . ". See it on your [Profile](modules/$role/profile.php)."
                : "⭐ You don't have any reviews yet, so your trust score is **$score**. Finish jobs to get rated.";
        }
    }

    // Knowledge base (Objective 6b): a strong match wins over the built-in data answers
    $kb = cbKnowledge($pdo, $role, $msg, 2);
    if ($kb !== null) return $kb;

    cbTrack('intent', 'data');
    if ($role === 'admin')       $reply = chatbotAdmin($pdo, $msg);
    elseif ($role === 'client')  $reply = chatbotClient($pdo, $user, $msg);
    elseif ($role === 'worker')  $reply = chatbotWorker($pdo, $user, $msg);
    else                         $reply = chatbotHelp($role);

    // Nothing built-in understood it: try a weaker knowledge-base match before giving up
    if (str_starts_with($reply, '🤔 Sorry')) {
        $kb = cbKnowledge($pdo, $role, $msg, 1);
        if ($kb !== null) return $kb;
        cbTrack('intent', 'fallback');
    }
    return $reply;
}

// ---------- Tracking (read by chatbot_api.php for the performance log) ----------

/** Remember something about the current reply (intent, kb_id, meta). With no value, returns all of it. */
function cbTrack($key = null, $value = null) {
    static $data = ['intent' => 'smalltalk', 'kb_id' => null, 'meta' => null];
    if ($key === null) return $data;
    $data[$key] = $value;
    return $data;
}

// ---------- Knowledge base (admin-managed answers) ----------

/**
 * Best knowledge-base answer for this message, or null.
 * Each keyword phrase scores 1 per word when ALL its words are in the message; the best total wins
 * when it reaches $minScore. Entries are limited to the asker's role (or "all").
 */
function cbKnowledge($pdo, $role, $msg, $minScore = 1) {
    static $rows = null;
    if ($rows === null) {
        try {
            $rows = $pdo->query("SELECT id, question, keywords, answer, audience FROM chatbot_kb WHERE is_active = 1")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            $rows = [];   // table not created yet
        }
    }
    $best = null; $bestScore = 0;
    foreach ($rows as $r) {
        if ($r['audience'] !== 'all' && $r['audience'] !== $role) continue;
        $score = 0;
        foreach (explode(',', strtolower($r['keywords'])) as $phrase) {
            $words = preg_split('/\s+/', trim(preg_replace('/[?!.,]+/', ' ', $phrase)), -1, PREG_SPLIT_NO_EMPTY);
            if (!$words) continue;
            $all = true;
            foreach ($words as $w) {
                if (!preg_match('/\b' . preg_quote($w, '/') . '/u', $msg)) { $all = false; break; }
            }
            if ($all) $score = max($score, count($words));
        }
        // The question text itself counts as a phrase too
        $q = strtolower(trim(preg_replace('/[?!.,]+/', ' ', $r['question'])));
        if ($q !== '' && str_contains($msg, $q)) $score = max($score, 5);
        if ($score > $bestScore) { $bestScore = $score; $best = $r; }
    }
    if (!$best || $bestScore < $minScore) return null;

    try { $pdo->prepare("UPDATE chatbot_kb SET times_used = times_used + 1 WHERE id = ?")->execute([$best['id']]); } catch (Throwable $e) {}
    cbTrack('intent', 'kb');
    cbTrack('kb_id', (int)$best['id']);
    return "💡 **" . cbClean($best['question']) . "**\n" . $best['answer'];
}

// ---------- Conversational job-request draft (clients) ----------

const CB_DRAFT_FIELDS = ['category', 'workers', 'date', 'time', 'days', 'description'];

/** Small number words, English and Filipino. */
function cbNum($w) {
    static $map = ['a' => 1, 'an' => 1, 'one' => 1, 'isa' => 1, 'isang' => 1, 'two' => 2, 'dalawa' => 2, 'dalawang' => 2,
        'three' => 3, 'tatlo' => 3, 'tatlong' => 3, 'four' => 4, 'apat' => 4, 'na apat' => 4, 'five' => 5, 'lima' => 5, 'limang' => 5,
        'six' => 6, 'anim' => 6, 'seven' => 7, 'pito' => 7, 'eight' => 8, 'walo' => 8, 'nine' => 9, 'siyam' => 9, 'ten' => 10, 'sampu' => 10];
    if (is_numeric($w)) return (int)$w;
    return $map[$w] ?? null;
}
function cbNumRe() {
    return '(\d{1,2}|a|an|one|isa|isang|two|dalawa|dalawang|three|tatlo|tatlong|four|apat|five|lima|limang|six|anim|seven|pito|eight|walo|nine|siyam|ten|sampu)';
}

/** Service category from a job description (names, trades and common problems), as [id, name], or null. */
function cbClassifyCategory($pdo, $msg) {
    static $cats = null;
    if ($cats === null) $cats = $pdo->query("SELECT id, name FROM service_categories")->fetchAll(PDO::FETCH_KEY_PAIR);
    $hints = [
        'plumbing'     => ['plumb', 'pipe', 'faucet', 'leak', 'drain', 'toilet', 'sink', 'gripo', 'tubo', 'water heater', 'clog', 'inidoro'],
        'electrical'   => ['electric', 'wiring', 'rewir', 'outlet', 'breaker', 'socket', 'switch', 'kuryente', 'short circuit', 'lighting', 'light fixture'],
        'carpentry'    => ['carpent', 'karpintero', 'wood', 'cabinet', 'furniture', 'door', 'shelf', 'shelves', 'table', 'cabinet'],
        'painting'     => ['paint', 'pintura', 'pintor', 'repaint'],
        'cleaning'     => ['clean', 'housekeep', 'linis', 'maid', 'janitor', 'tidy', 'disinfect', 'general cleaning'],
        'construction' => ['construct', 'builder', 'mason', 'cement', 'concrete', 'renovat', 'tile', 'tiles', 'roof', 'hollow block', 'extension', 'fence', 'laborer'],
    ];
    // 1) category name itself, 2) trade/problem words
    foreach ($cats as $id => $name) {
        if (cbHas($msg, strtolower($name))) return [(int)$id, $name];
    }
    foreach ($cats as $id => $name) {
        $key = strtolower($name);
        if (isset($hints[$key]) && cbHas($msg, ...$hints[$key])) return [(int)$id, $name];
    }
    return null;
}

/** Pull job details out of one message. $awaiting = the field the bot just asked for (lets bare answers like "2" count). */
function cbDraftExtract($pdo, $msg, $raw, $awaiting = null) {
    $out = [];
    $num = cbNumRe();
    $today = new DateTime('today');

    // Category
    if ($c = cbClassifyCategory($pdo, $msg)) $out['category'] = $c;

    // Date ("in 3 days" is a date, so read it before the duration)
    $date = null;
    if (preg_match('/\bin\s+' . $num . '\s+(days?|araw)\b/u', $msg, $m) && cbNum($m[1])) {
        $date = (clone $today)->modify('+' . cbNum($m[1]) . ' days');
        $msg = str_replace($m[0], ' ', $msg);
    } elseif (cbHas($msg, 'day after tomorrow', 'sa makalawa', 'makalawa')) {
        $date = (clone $today)->modify('+2 days');
    } elseif (cbWord($msg, 'tomorrow', 'tom', 'bukas', 'tmrw')) {
        $date = (clone $today)->modify('+1 day');
    } elseif (cbWord($msg, 'today', 'ngayon', 'ngayong araw')) {
        $date = clone $today;
    } elseif (cbHas($msg, 'next week', 'susunod na linggo')) {
        $date = (clone $today)->modify('+7 days');
    } elseif (preg_match('/\b(\d{4})-(\d{1,2})-(\d{1,2})\b/', $msg, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        $date = new DateTime(sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3]));
    } elseif (preg_match('/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)[a-z]*\.?\s+(\d{1,2})(?:st|nd|rd|th)?(?:,?\s*(\d{4}))?\b/', $msg, $m)
           || preg_match('/\b(\d{1,2})(?:st|nd|rd|th)?\s+(?:of\s+)?(jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)[a-z]*\.?(?:,?\s*(\d{4}))?\b/', $msg, $m2)) {
        if (!empty($m2)) $m = [$m2[0], $m2[2], $m2[1], $m2[3] ?? ''];
        $mon = date_parse($m[1] . ' 1 2000')['month'];
        $year = !empty($m[3]) ? (int)$m[3] : (int)$today->format('Y');
        if ($mon && checkdate($mon, (int)$m[2], $year)) {
            $date = new DateTime(sprintf('%04d-%02d-%02d', $year, $mon, $m[2]));
            if (empty($m[3]) && $date < $today) $date->modify('+1 year');
        }
    } elseif (preg_match('/\b(\d{1,2})\/(\d{1,2})(?:\/(\d{2,4}))?\b/', $msg, $m)) {
        $year = !empty($m[3]) ? (int)(strlen($m[3]) === 2 ? '20' . $m[3] : $m[3]) : (int)$today->format('Y');
        if (checkdate((int)$m[1], (int)$m[2], $year)) {
            $date = new DateTime(sprintf('%04d-%02d-%02d', $year, $m[1], $m[2]));
            if (empty($m[3]) && $date < $today) $date->modify('+1 year');
        }
    } elseif (preg_match('/\b(?:(this|next|on|sa)\s+)?(monday|tuesday|wednesday|thursday|friday|saturday|sunday|lunes|martes|miyerkules|huwebes|biyernes|sabado|linggo)\b/', $msg, $m)) {
        $fil = ['lunes' => 'monday', 'martes' => 'tuesday', 'miyerkules' => 'wednesday', 'huwebes' => 'thursday', 'biyernes' => 'friday', 'sabado' => 'saturday', 'linggo' => 'sunday'];
        $day = $fil[$m[2]] ?? $m[2];
        if (!($m[2] === 'linggo' && cbHas($msg, 'susunod na linggo'))) {
            $date = (clone $today)->modify('next ' . $day);   // the coming <day>
        }
    }
    if ($date && $date >= $today) $out['date'] = $date->format('Y-m-d');

    // Time
    if (preg_match('/\b(\d{1,2})(?::(\d{2}))?\s*(am|pm|a\.m|p\.m|nn)\b/', $msg, $m)) {
        $h = (int)$m[1]; $min = isset($m[2]) && $m[2] !== '' ? (int)$m[2] : 0;
        $pm = str_starts_with($m[3], 'p'); if ($m[3] === 'nn') $h = 12;
        if ($h >= 1 && $h <= 12 && $min < 60) { if ($pm && $h < 12) $h += 12; if (!$pm && $h === 12 && $m[3] !== 'nn') $h = 0; $out['time'] = sprintf('%02d:%02d', $h, $min); }
    } elseif (preg_match('/\b(\d{1,2}):(\d{2})\b/', $msg, $m) && (int)$m[1] < 24 && (int)$m[2] < 60) {
        $out['time'] = sprintf('%02d:%02d', $m[1], $m[2]);
    } elseif (preg_match('/\b(?:at|by|around|mga|alas)\s+(\d{1,2})\b(?!\s*(?:days?|araw|workers?|people|tao))/', $msg, $m) && (int)$m[1] >= 1 && (int)$m[1] <= 12) {
        $h = (int)$m[1]; $out['time'] = sprintf('%02d:00', $h <= 5 ? $h + 12 : $h);
    } elseif (cbHas($msg, 'noon', 'tanghali')) {
        $out['time'] = '12:00';
    } elseif (cbHas($msg, 'morning', 'umaga')) {
        $out['time'] = '08:00';
    } elseif (cbHas($msg, 'afternoon', 'hapon')) {
        $out['time'] = '13:00';
    } elseif (cbHas($msg, 'evening', 'gabi')) {
        $out['time'] = '18:00';
    } elseif ($awaiting === 'time' && preg_match('/^(\d{1,2})$/', $msg, $m) && (int)$m[1] >= 1 && (int)$m[1] <= 12) {
        $h = (int)$m[1]; $out['time'] = sprintf('%02d:00', $h <= 5 ? $h + 12 : $h);
    }

    // Estimated days
    if (preg_match('/\b(?:days?|duration|araw)\s+(?:to|into|=|sa)\s+' . $num . '\b/u', $msg, $m) && cbNum($m[1])) {
        $out['days'] = max(1, min(365, cbNum($m[1])));             // "change days to 2"
    } elseif (preg_match('/\b' . $num . '\s+(weeks?|linggo)\b/u', $msg, $m) && cbNum($m[1])) {
        $out['days'] = min(365, cbNum($m[1]) * 7);
    } elseif (preg_match('/\b(\d{1,3}|' . trim($num, '()') . ')\s*(?:-|to)?\s*(?:\d{1,3}\s*)?(days?|araw)\b/u', $msg, $m) && cbNum($m[1])) {
        $out['days'] = max(1, min(365, cbNum($m[1])));
    } elseif (cbHas($msg, 'half day', 'half a day', 'kalahating araw', 'one day', 'whole day', 'isang araw')) {
        $out['days'] = 1;
    } elseif ($awaiting === 'days' && preg_match('/^' . $num . '$/', $msg, $m) && cbNum($m[1])) {
        $out['days'] = max(1, min(365, cbNum($m[1])));
    }

    // Number of workers
    $nouns = '(workers?|people|persons?|helpers?|plumbers?|electricians?|carpenters?|painters?|cleaners?|housekeepers?|masons?|builders?|laborers?|labourers?|tao|trabahador)';
    if (preg_match('/\b' . $nouns . '\s+(?:to|into|=|sa)\s+' . $num . '\b/u', $msg, $m) && cbNum($m[2])) {
        $out['workers'] = max(1, min(50, cbNum($m[2])));          // "change workers to 3"
    } elseif (preg_match('/\b' . $num . '\s+(?:[a-z]+\s+)?' . $nouns . '\b/u', $msg, $m) && cbNum($m[1])) {
        $out['workers'] = max(1, min(50, cbNum($m[1])));
    } elseif ($awaiting === 'workers' && preg_match('/^' . $num . '$/', $msg, $m) && cbNum($m[1])) {
        $out['workers'] = max(1, min(50, cbNum($m[1])));
    } elseif (isset($out['category']) && preg_match('/\b(a|an|isang)\s+(plumber|electrician|carpenter|painter|cleaner|housekeeper|mason|worker|helper)\b/', $msg)) {
        $out['workers'] = 1;
    }

    // Work description: what is left after removing request words and the details above
    $rest = ' ' . $msg . ' ';
    $strip = [
        '/\b(i|we|im|i\'m|my|our|please|pls|po|need|needs|needed|want|wanna|looking for|look for|hire|hiring|book|kailangan|ko|ng|namin|ako|kami|pagawa|ipagawa|magpagawa|paayos|ipaayos|can you|could you|help me|create|make|draft|post|a job|job request|job|request|for|at|on|by|in|around|the|a|an|and|to|of|is|are|be|will|would|like|na|sa|mga|alas|change|edit|update|it|instead)\b/u',
        '/\b(today|tomorrow|tom|tmrw|bukas|ngayon|next week|day after tomorrow|makalawa|this|next|monday|tuesday|wednesday|thursday|friday|saturday|sunday|lunes|martes|miyerkules|huwebes|biyernes|sabado|linggo)\b/u',
        '/\b(jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)[a-z]*\b/u',
        '/\b\d+([:\/-]\d+)*\s*(am|pm|nn|days?|araw|weeks?|st|nd|rd|th)?\b/u',
        '/\b(morning|afternoon|evening|noon|umaga|hapon|gabi|tanghali|days?|araw|weeks?)\b/u',
        '/\b' . $num . '\b/u',
        '/\b' . $nouns . '\b/u',
    ];
    foreach ($strip as $re) $rest = preg_replace($re, ' ', $rest);
    $rest = trim(preg_replace('/\s+/', ' ', $rest));
    if ($awaiting === 'description' && mb_strlen($msg) >= 3) {
        $out['description'] = $raw;
    } elseif (str_word_count($rest) >= 2) {
        $out['description'] = $raw;
        $out['title_hint'] = $rest;
    }
    return $out;
}

/** The question the bot asks for a missing field. */
function cbDraftAsk($field, array $d) {
    $cat = $d['category'][1] ?? 'worker';
    switch ($field) {
        case 'category':    return "🛠️ What kind of service do you need? (Plumbing, Electrical, Carpentry, Painting, Cleaning or Construction)";
        case 'workers':     return "👷 How many **" . strtolower($cat) . "** workers do you need?";
        case 'date':        return "📅 What date should the work start? (e.g. **tomorrow**, **Saturday**, **Dec 10**)";
        case 'time':        return "⏰ What time should they arrive? (e.g. **8am**, **1:30 pm**, **morning**)";
        case 'days':        return "🗓️ About how many days will the work take? (e.g. **1 day**, **3 days**)";
        case 'description': return "📝 Please describe the work in a sentence (e.g. **fix a leaking pipe under the kitchen sink**).";
    }
    return '';
}

/** Draft in readable form. */
function cbDraftSummary(array $d) {
    $date = !empty($d['date']) ? date('D, M j, Y', strtotime($d['date'])) : '—';
    $time = !empty($d['time']) ? date('g:i A', strtotime($d['time'])) : '—';
    $days = !empty($d['days']) ? $d['days'] . ' ' . cbPlural($d['days'], 'day') : '—';
    return "• **Service:** " . cbClean($d['category'][1] ?? '—') . "\n"
         . "• **Workers:** " . ($d['workers'] ?? '—') . "\n"
         . "• **Date & time:** $date, $time\n"
         . "• **Estimated:** $days\n"
         . "• **Title:** " . cbClean($d['title'] ?? '—') . "\n"
         . "• **Work:** " . cbClean(mb_strimwidth($d['description'] ?? '—', 0, 160, '…'));
}

/** Is this message asking to create a job (not asking HOW to)? */
function cbDraftWanted($pdo, $msg) {
    if (cbHas($msg, 'how', 'paano', 'where', 'saan')) return false;
    if (cbHas($msg, 'create a job', 'create job', 'draft a job', 'draft job', 'make a job', 'new job request', 'post a job for me', 'job request', 'help me post', 'gawa ng job')) return true;
    $asks = cbHas($msg, 'need', 'hire', 'looking for', 'kailangan', 'want someone', 'want a', 'book a', 'request a', 'magpagawa', 'ipagawa', 'pagawa');
    return $asks && (cbClassifyCategory($pdo, $msg) !== null || cbHas($msg, 'worker', 'helper', 'someone', 'tao', 'trabahador'));
}

/**
 * Handle the job-draft conversation. Returns a reply, or null when the message isn't about a draft.
 * The draft lives in $_SESSION['cb_draft']; when complete it moves to $_SESSION['cb_job_draft'] for post_job.php.
 */
function cbDraftHandle($pdo, array $user, $msg, $raw) {
    $active = $_SESSION['cb_draft'] ?? null;

    if ($active && cbHas($msg, 'cancel', 'stop', 'never mind', 'nevermind', 'huwag na', 'wag na', 'forget it')) {
        unset($_SESSION['cb_draft']);
        cbTrack('intent', 'draft');
        cbTrack('meta', json_encode(['event' => 'cancelled']));
        return "👌 Okay, I cancelled the job draft. Type something like **I need 2 plumbers tomorrow at 9am** whenever you want to start again.";
    }

    // Editing a finished draft: "change workers to 3", "make it Saturday"
    $ready = $_SESSION['cb_job_draft'] ?? null;
    if (!$active && $ready && cbHas($msg, 'change', 'edit', 'update', 'make it', 'palitan', 'instead')) {
        $active = $ready + ['awaiting' => null];
    }

    if (!$active) {
        if (!cbDraftWanted($pdo, $msg)) return null;
        $active = ['awaiting' => null];
    }

    $found = cbDraftExtract($pdo, $msg, $raw, $active['awaiting'] ?? null);
    foreach ($found as $k => $v) {
        if ($k === 'description' && !empty($active['description']) && ($active['awaiting'] ?? null) !== 'description') {
            continue;   // keep the first description unless we asked for it again
        }
        $active[$k] = $v;
    }

    // Title: from the work words, else "<Category> service needed"
    if (empty($active['title']) || isset($found['title_hint']) || isset($found['description'])) {
        $hint = $active['title_hint'] ?? (isset($active['description']) ? $active['description'] : '');
        $hint = trim(preg_replace('/\s+/', ' ', $hint));
        $active['title'] = $hint !== '' && str_word_count($hint) <= 8
            ? ucfirst(mb_substr($hint, 0, 90))
            : (isset($active['category']) ? $active['category'][1] . ' service needed' : 'Home service needed');
    }

    $missing = array_values(array_filter(CB_DRAFT_FIELDS, fn($f) => empty($active[$f])));
    cbTrack('intent', 'draft');
    cbTrack('meta', json_encode([
        'extracted' => array_diff_key($found, ['title_hint' => 1]),
        'missing'   => $missing,
        'awaiting'  => $active['awaiting'] ?? null,
    ], JSON_UNESCAPED_UNICODE));

    if ($missing) {
        $got = array_intersect(array_keys($found), CB_DRAFT_FIELDS);
        if (empty($active['started'])) {
            $intro = "📝 Sure, let's make a job request together!"
                   . ($got ? " Here's what I got so far:\n" . cbDraftSummary($active) . "\n\n" : "\n");
        } else {
            $intro = $got ? "👍 Got it.\n" : "🙂 Sorry, I didn't catch that.\n";
        }
        $active['awaiting'] = $missing[0];
        $active['started'] = true;
        $_SESSION['cb_draft'] = $active;
        return $intro . cbDraftAsk($missing[0], $active) . "\n(Type **cancel** to stop.)";
    }

    // Complete: hand it to the Post Job page
    unset($active['awaiting'], $active['started'], $active['title_hint']);
    unset($_SESSION['cb_draft']);
    $_SESSION['cb_job_draft'] = $active;
    cbTrack('intent', 'draft_ready');

    $verifiedNote = empty($user['is_verified'])
        ? "\n\n⚠️ Your account isn't verified yet, so you can't publish until an admin approves your ID."
        : '';
    return "✅ Your job request draft is ready:\n" . cbDraftSummary($active)
        . "\n\nAdd your **address** and **budget**, check everything, then publish:\n[Review & submit draft](modules/client/post_job.php?draft=1)"
        . "\n\nWant to change something? Say e.g. **change workers to 3** or **make it Saturday**." . $verifiedNote;
}

function chatbotHelp($role) {
    if ($role === 'admin') {
        return "🤖 Here's what you can ask me:\n"
            . "• **How many users / workers / clients?**\n"
            . "• **List 10 workers**\n"
            . "• **How many open jobs?** or **List plumbing jobs**\n"
            . "• **Show open complaints**\n"
            . "• **Pending verifications** / **Banned users**\n"
            . "• **Top workers by trust score**\n"
            . "• **Budget stats** / **Top clients**\n"
            . "• **About Maria** (look up a user)\n"
            . "• **System overview**";
    }
    if ($role === 'client') {
        return "🤖 Here's what you can ask me:\n"
            . "• **I need 2 plumbers tomorrow at 9am for 3 days** (I'll draft the job for you)\n"
            . "• **My open jobs** / **My completed jobs**\n"
            . "• **My applicants**\n"
            . "• **Workers to rate**\n"
            . "• **How many plumbers are there?**\n"
            . "• **My trust score** / **Am I verified?**\n"
            . "• **Unread messages**\n"
            . "• **How do I post a job?** / **How do I report someone?**";
    }
    return "🤖 Here's what you can ask me:\n"
        . "• **Available jobs** or **Plumbing jobs**\n"
        . "• **My applications** / **Pending applications**\n"
        . "• **My accepted jobs** / **Finished jobs**\n"
        . "• **Clients to rate**\n"
        . "• **My trust score** / **Am I verified?**\n"
        . "• **Unread messages**\n"
        . "• **How do I apply?** / **How do I report someone?**";
}

// ---------- Admin ----------

function chatbotAdmin($pdo, $msg) {
    $count = cbIsCount($msg);
    $limit = cbLimit($msg, 5);

    // Overview
    if (cbHas($msg, 'overview', 'summary', 'statistics', 'system status', 'everything', 'dashboard')) {
        $q = fn($sql) => (int)$pdo->query($sql)->fetchColumn();
        return "📊 **System overview**\n"
            . "• Users: **" . $q("SELECT COUNT(*) FROM users") . "** (" . $q("SELECT COUNT(*) FROM users WHERE role='worker'") . " workers, " . $q("SELECT COUNT(*) FROM users WHERE role='client'") . " clients)\n"
            . "• Verified users: **" . $q("SELECT COUNT(*) FROM users WHERE is_verified=1") . "**, waiting for review: **" . $q("SELECT COUNT(*) FROM users WHERE is_verified=0 AND verification_docs IS NOT NULL AND verification_docs <> ''") . "**\n"
            . "• Jobs: **" . $q("SELECT COUNT(*) FROM job_requests") . "** (open " . $q("SELECT COUNT(*) FROM job_requests WHERE status='open'") . ", in progress " . $q("SELECT COUNT(*) FROM job_requests WHERE status='in_progress'") . ", completed " . $q("SELECT COUNT(*) FROM job_requests WHERE status='completed'") . ")\n"
            . "• Applications: **" . $q("SELECT COUNT(*) FROM job_matches") . "**\n"
            . "• Open complaints: **" . $q("SELECT COUNT(*) FROM complaints WHERE status='open'") . "**\n"
            . "• Banned accounts: **" . $q("SELECT COUNT(*) FROM users WHERE is_banned=1") . "**";
    }

    // Verification queue
    if (cbHas($msg, 'verification', 'verify', 'documents', 'docs', 'pending id')) {
        $rows = $pdo->query("SELECT id, full_name, role FROM users WHERE is_verified = 0 AND verification_docs IS NOT NULL AND verification_docs <> '' ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
        $unverified = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE is_verified = 0 AND role <> 'admin'")->fetchColumn();
        if (!$rows) return "✅ No documents are waiting for review. ($unverified " . cbPlural($unverified, 'user') . " haven't uploaded an ID yet.)";
        $out = "🪪 **" . count($rows) . "** " . cbPlural(count($rows), 'user') . " waiting for verification:\n";
        foreach (array_slice($rows, 0, $limit) as $r) {
            $out .= "• [" . cbClean($r['full_name']) . "](modules/admin/view_document.php?user={$r['id']}) (" . $r['role'] . ")\n";
        }
        return $out . "[Open Verify Docs](modules/admin/verify_docs.php)";
    }

    // Banned accounts
    if (cbHas($msg, 'banned', 'suspended', 'ban')) {
        $rows = $pdo->query("SELECT id, full_name, role, banned_reason FROM users WHERE is_banned = 1 ORDER BY banned_at DESC")->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return "✅ No accounts are banned right now.";
        $out = "⛔ **" . count($rows) . "** banned " . cbPlural(count($rows), 'account') . ":\n";
        foreach (array_slice($rows, 0, $limit) as $r) {
            $out .= "• [" . cbClean($r['full_name']) . "](modules/admin/view_user.php?id={$r['id']}) (" . $r['role'] . ")" . ($r['banned_reason'] ? " – " . cbClean($r['banned_reason']) : '') . "\n";
        }
        return rtrim($out);
    }

    // Complaints / reports
    if (cbHas($msg, 'complaint', 'report', 'dispute')) {
        $status = cbHas($msg, 'resolved') ? 'resolved' : (cbHas($msg, 'dismissed') ? 'dismissed' : (cbHas($msg, 'open', 'pending', 'new', 'unresolved') ? 'open' : null));
        $where = $status ? "WHERE c.status = " . $pdo->quote($status) : '';
        $total = (int)$pdo->query("SELECT COUNT(*) FROM complaints c $where")->fetchColumn();
        $label = $status ? "$status " : '';
        if ($count || !$total) {
            return "🚩 There " . ($total == 1 ? 'is' : 'are') . " **$total** {$label}" . cbPlural($total, 'complaint') . ". [Open Complaints](modules/admin/complaints.php" . ($status ? "?status=$status" : '') . ")";
        }
        $rows = $pdo->query("
            SELECT c.subject, c.status, rep.full_name AS reporter, res.full_name AS respondent
            FROM complaints c
            JOIN users rep ON rep.id = c.complainant_id
            JOIN users res ON res.id = c.respondent_id
            $where ORDER BY c.created_at DESC LIMIT $limit
        ")->fetchAll(PDO::FETCH_ASSOC);
        $out = "🚩 Latest {$label}complaints ($total total):\n";
        foreach ($rows as $r) {
            $out .= "• **" . cbClean($r['subject']) . "**: " . cbClean($r['reporter']) . " → " . cbClean($r['respondent']) . " (" . $r['status'] . ")\n";
        }
        return $out . "[Open Complaints](modules/admin/complaints.php" . ($status ? "?status=$status" : '') . ")";
    }

    // Trust score rankings
    if (cbHas($msg, 'trust', 'rating', 'best', 'top worker', 'highest', 'lowest', 'worst')
        && !cbHas($msg, 'budget', 'price', 'cost', 'job')) {
        $role = cbHas($msg, 'client') ? 'client' : (cbHas($msg, 'worker') ? 'worker' : null);
        $roleSql = $role ? "role = '$role'" : "role <> 'admin'";
        $order = cbHas($msg, 'lowest', 'worst', 'bottom') ? 'ASC' : 'DESC';
        $avg = (float)$pdo->query("SELECT AVG(trust_score) FROM users WHERE $roleSql")->fetchColumn();
        $rows = $pdo->query("SELECT id, full_name, role, trust_score FROM users WHERE $roleSql ORDER BY trust_score $order, full_name LIMIT $limit")->fetchAll(PDO::FETCH_ASSOC);
        $who = $role ? $role . 's' : 'users';
        $out = "⭐ " . ($order === 'DESC' ? 'Highest' : 'Lowest') . " trust scores among $who (average **" . number_format($avg, 2) . "**):\n";
        foreach ($rows as $i => $r) {
            $out .= ($i + 1) . ". [" . cbClean($r['full_name']) . "](modules/admin/view_user.php?id={$r['id']}) – " . number_format((float)$r['trust_score'], 2) . ($role ? '' : " ({$r['role']})") . "\n";
        }
        return rtrim($out);
    }

    // Budgets
    if (cbHas($msg, 'budget', 'price', 'cost', 'expensive', 'cheapest')) {
        $row = $pdo->query("SELECT COUNT(*) AS n, AVG(budget) AS avg, SUM(budget) AS total FROM job_requests")->fetch(PDO::FETCH_ASSOC);
        if (!(int)$row['n']) return "💰 No jobs have been posted yet.";
        $max = $pdo->query("SELECT title, budget FROM job_requests ORDER BY budget DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $min = $pdo->query("SELECT title, budget FROM job_requests ORDER BY budget ASC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        return "💰 **Job budgets** ({$row['n']} jobs)\n"
            . "• Average: **" . cbPeso($row['avg']) . "**\n"
            . "• Highest: " . cbClean($max['title']) . " (" . cbPeso($max['budget']) . ")\n"
            . "• Lowest: " . cbClean($min['title']) . " (" . cbPeso($min['budget']) . ")\n"
            . "• All jobs combined: " . cbPeso($row['total']);
    }

    // Most active clients
    if (cbHas($msg, 'top client', 'active client', 'jobs per client', 'most jobs', 'posted the most')) {
        $rows = $pdo->query("
            SELECT u.id, u.full_name, COUNT(j.id) AS jobs FROM users u
            JOIN job_requests j ON j.client_id = u.id
            WHERE u.role = 'client' GROUP BY u.id ORDER BY jobs DESC, u.full_name LIMIT $limit
        ")->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return "📊 No client has posted a job yet.";
        $out = "📊 Clients who posted the most jobs:\n";
        foreach ($rows as $i => $r) {
            $out .= ($i + 1) . ". [" . cbClean($r['full_name']) . "](modules/admin/view_user.php?id={$r['id']}) – {$r['jobs']} " . cbPlural($r['jobs'], 'job') . "\n";
        }
        return rtrim($out);
    }

    // Look up one user by name: "about maria", "who is juan", "find santos"
    if (preg_match('/\b(?:about|who is|whois|find|search|look up|lookup|info on|info about|details of|profile of)\s+(?:the\s+)?(?:user|worker|client)?\s*([a-z][a-z .\'-]{1,60})$/u', $msg, $m)) {
        $name = trim($m[1]);
        if (!preg_match('/^(users?|workers?|clients?|jobs?|complaints?|admins?)$/', $name)) {
            return chatbotAdminUser($pdo, $name);
        }
    }

    // Jobs
    if (cbHas($msg, 'job', 'post', 'trabaho')) {
        $status = cbJobStatus($msg);
        $cat = cbCategory($pdo, $msg);
        $where = []; $params = [];
        if ($status) { $where[] = "j.status = ?"; $params[] = $status; }
        if ($cat)    { $where[] = "j.category_id = ?"; $params[] = $cat[0]; }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $desc = trim(($status ? strtolower(cbStatusLabel($status)) . ' ' : '') . ($cat ? $cat[1] . ' ' : ''));

        $s = $pdo->prepare("SELECT COUNT(*) FROM job_requests j $whereSql");
        $s->execute($params);
        $total = (int)$s->fetchColumn();
        if ($count || !$total) {
            return "📋 There " . ($total == 1 ? 'is' : 'are') . " **$total** " . ($desc ? "$desc " : '') . cbPlural($total, 'job') . ".";
        }
        $s = $pdo->prepare("
            SELECT j.title, j.status, j.budget, c.name AS category, u.full_name AS client
            FROM job_requests j LEFT JOIN service_categories c ON c.id = j.category_id LEFT JOIN users u ON u.id = j.client_id
            $whereSql ORDER BY j.created_at DESC LIMIT $limit
        ");
        $s->execute($params);
        $out = "📋 Latest " . ($desc ? "$desc " : '') . "jobs ($total total):\n";
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $j) {
            $out .= "• **" . cbClean($j['title']) . "** – " . cbClean($j['category'] ?? 'No category') . ", " . cbStatusLabel($j['status']) . ", " . cbPeso($j['budget']) . " (by " . cbClean($j['client'] ?? '?') . ")\n";
        }
        return rtrim($out);
    }

    // Users
    if (cbHas($msg, 'user', 'worker', 'client', 'admin', 'member', 'account', 'people', 'plumber', 'electrician', 'carpenter', 'painter', 'cleaner')) {
        $role = cbHas($msg, 'admin') ? 'admin' : (cbHas($msg, 'client') ? 'client' : (cbHas($msg, 'worker', 'plumber', 'electrician', 'carpenter', 'painter', 'cleaner') ? 'worker' : null));
        $cat = $role === 'worker' ? cbCategory($pdo, $msg) : null;
        $where = []; $params = [];
        if ($role) { $where[] = "u.role = ?"; $params[] = $role; }
        if ($cat)  { $where[] = "wp.service_category_id = ?"; $params[] = $cat[0]; }
        $qual = '';
        if (cbHas($msg, 'unverified', 'not verified')) { $where[] = "u.is_verified = 0"; $qual = 'unverified '; }
        elseif (cbHas($msg, 'verified')) { $where[] = "u.is_verified = 1"; $qual = 'verified '; }
        if (cbHas($msg, 'new', 'recent', 'this week')) { $where[] = "u.created_at >= NOW() - INTERVAL 7 DAY"; $qual = 'new ' . $qual; }
        $join = $cat ? "JOIN worker_profiles wp ON wp.user_id = u.id" : '';
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $who = $qual . ($cat ? $cat[1] . ' ' : '') . ($role ?: 'user');

        $s = $pdo->prepare("SELECT COUNT(*) FROM users u $join $whereSql");
        $s->execute($params);
        $total = (int)$s->fetchColumn();
        if ($count || !$total) {
            return "👤 There " . ($total == 1 ? 'is' : 'are') . " **$total** " . cbPlural($total, $who) . ".";
        }
        $limit = cbLimit($msg, 10);
        $s = $pdo->prepare("SELECT u.id, u.full_name, u.role, u.is_verified, u.is_banned FROM users u $join $whereSql ORDER BY u.created_at DESC LIMIT $limit");
        $s->execute($params);
        $out = "👤 Latest " . cbPlural(2, $who) . " ($total total):\n";
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $u) {
            $out .= "• [" . cbClean($u['full_name']) . "](modules/admin/view_user.php?id={$u['id']})" . ($role ? '' : " ({$u['role']})")
                . ($u['is_verified'] ? ' ✅' : '') . ($u['is_banned'] ? ' ⛔ banned' : '') . "\n";
        }
        return rtrim($out);
    }

    // A bare name ("maria santos") – try it as a user lookup before giving up
    if (preg_match('/^[a-z][a-z .\'-]{2,40}$/u', $msg) && str_word_count($msg) <= 3) {
        $s = $pdo->prepare("SELECT COUNT(*) FROM users WHERE full_name LIKE ?");
        $s->execute(['%' . $msg . '%']);
        if ((int)$s->fetchColumn()) return chatbotAdminUser($pdo, $msg);
    }

    return "🤔 Sorry, I didn't understand that. Try **how many workers**, **list open jobs**, **show complaints**, **about Maria** or **system overview**. Type **help** for more.";
}

/** Details about the users whose name (or email) matches. */
function chatbotAdminUser($pdo, $name) {
    $s = $pdo->prepare("SELECT * FROM users WHERE full_name LIKE ? OR email LIKE ? ORDER BY full_name LIMIT 4");
    $s->execute(['%' . $name . '%', '%' . $name . '%']);
    $rows = $s->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows) return "❌ I couldn't find a user matching **" . cbClean($name) . "**.";
    if (count($rows) > 1) {
        $out = "🔎 I found " . (count($rows) === 4 ? 'several' : count($rows)) . " users matching **" . cbClean($name) . "**:\n";
        foreach ($rows as $u) $out .= "• [" . cbClean($u['full_name']) . "](modules/admin/view_user.php?id={$u['id']}) ({$u['role']})\n";
        return $out . "Type the full name to see details.";
    }
    $u = $rows[0];
    $reports = getUserReportStats($pdo, $u['id']);
    $out = "👤 [" . cbClean($u['full_name']) . "](modules/admin/view_user.php?id={$u['id']})\n"
        . "• Role: " . ucfirst($u['role']) . "\n"
        . "• Email: " . cbClean($u['email']) . "\n"
        . "• Phone: " . cbClean($u['phone'] ?: 'Not set') . "\n"
        . "• Verified: " . ($u['is_verified'] ? '✅ Yes' : '❌ No') . "\n"
        . "• Trust score: " . number_format((float)$u['trust_score'], 2) . "\n"
        . "• Reports: {$reports['total']} ({$reports['warnings']} " . cbPlural($reports['warnings'], 'warning') . ")"
        . ($u['is_banned'] ? "\n• ⛔ **Banned**" . ($u['banned_reason'] ? ": " . cbClean($u['banned_reason']) : '') : '');
    if ($u['role'] === 'worker') {
        $p = $pdo->prepare("SELECT skills, service_category_id FROM worker_profiles WHERE user_id = ?");
        $p->execute([$u['id']]);
        if ($p = $p->fetch(PDO::FETCH_ASSOC)) {
            $out .= "\n• Category: " . cbClean(getCategoryName($pdo, $p['service_category_id'])) . "\n• Skills: " . cbClean($p['skills'] ?: 'Not set');
        }
    } elseif ($u['role'] === 'client') {
        $j = $pdo->prepare("SELECT COUNT(*) FROM job_requests WHERE client_id = ?");
        $j->execute([$u['id']]);
        $out .= "\n• Jobs posted: " . (int)$j->fetchColumn();
    }
    return $out;
}

// ---------- Client ----------

function chatbotClient($pdo, array $user, $msg) {
    $uid = $user['id'];
    $count = cbIsCount($msg);
    $limit = cbLimit($msg, 5);

    if (cbHas($msg, 'how', 'where', 'paano') && cbHas($msg, 'post', 'create', 'add', 'hire', 'new job')) {
        return "📝 Press **Post a Job** on your dashboard or go to [Post a Job](modules/client/post_job.php). Fill in the title, category, budget, date, time and estimated days, then publish. Workers will be notified right away.";
    }
    if (cbHas($msg, 'how', 'where', 'paano') && cbHas($msg, 'accept', 'choose', 'pick', 'book')) {
        return "🤝 Open the job in [My Jobs](modules/client/my_jobs.php), go to **Applicants**, and press **Accept** on the worker you want.";
    }
    if (cbHas($msg, 'how', 'where', 'paano') && cbHas($msg, 'complete', 'finish', 'close')) {
        return "✅ Open the job's details from [My Jobs](modules/client/my_jobs.php) and mark it as **Completed** once the work is done. You can then rate your workers.";
    }

    // Workers waiting for a rating
    if (cbHas($msg, 'rate', 'review', 'feedback')) {
        $s = $pdo->prepare("
            SELECT j.id, j.title, u.full_name FROM job_matches jm
            JOIN job_requests j ON jm.job_id = j.id JOIN users u ON u.id = jm.worker_id
            WHERE j.client_id = ? AND jm.status IN ('accepted','booked') AND j.status = 'completed'
              AND NOT EXISTS (SELECT 1 FROM ratings r JOIN bookings b ON r.booking_id = b.id
                              WHERE r.reviewer_id = ? AND r.reviewee_id = jm.worker_id AND b.job_id = j.id)
            ORDER BY j.created_at DESC
        ");
        $s->execute([$uid, $uid]);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return "⭐ You're all caught up – there are no workers waiting for a rating. Workers can be rated after a job is marked **Completed**.";
        $out = "⭐ **" . count($rows) . "** " . cbPlural(count($rows), 'worker') . " waiting for your rating:\n";
        foreach (array_slice($rows, 0, $limit) as $r) {
            $out .= "• " . cbClean($r['full_name']) . " – [" . cbClean($r['title']) . "](modules/client/job_details.php?id={$r['id']}#rate-workers)\n";
        }
        return rtrim($out);
    }

    // Applicants
    if (cbHas($msg, 'applicant', 'applied', 'application', 'candidate', 'who wants')) {
        $s = $pdo->prepare("
            SELECT j.id, j.title, u.full_name, jm.matched_at FROM job_matches jm
            JOIN job_requests j ON jm.job_id = j.id JOIN users u ON u.id = jm.worker_id
            WHERE j.client_id = ? AND jm.status = 'pending' ORDER BY jm.matched_at DESC
        ");
        $s->execute([$uid]);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return "👤 No new applicants right now. Workers who apply to your open jobs will show up here.";
        if ($count) return "👤 You have **" . count($rows) . "** " . cbPlural(count($rows), 'applicant') . " waiting for review. [Open My Jobs](modules/client/my_jobs.php)";
        $out = "👤 **" . count($rows) . "** " . cbPlural(count($rows), 'applicant') . " waiting for review:\n";
        foreach (array_slice($rows, 0, $limit) as $r) {
            $out .= "• " . cbClean($r['full_name']) . " → [" . cbClean($r['title']) . "](modules/client/job_details.php?id={$r['id']}#applicants)\n";
        }
        return rtrim($out);
    }

    // How many workers offer a service
    if (cbHas($msg, 'worker', 'plumber', 'electrician', 'carpenter', 'painter', 'cleaner', 'builder')) {
        $cat = cbCategory($pdo, $msg);
        if ($cat) {
            $s = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(u.is_verified),0) FROM users u JOIN worker_profiles wp ON wp.user_id = u.id WHERE u.role='worker' AND u.is_banned = 0 AND wp.service_category_id = ?");
            $s->execute([$cat[0]]);
            [$n, $v] = $s->fetch(PDO::FETCH_NUM);
            return "🛠️ There " . ($n == 1 ? 'is' : 'are') . " **$n** " . cbClean($cat[1]) . " " . cbPlural($n, 'worker') . " on TrabaHanap ($v verified). Post a [{$cat[1]} job](modules/client/post_job.php) and they'll be notified.";
        }
        $n = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role='worker' AND is_banned = 0")->fetchColumn();
        return "🛠️ There are **$n** workers on TrabaHanap. Ask e.g. **how many plumbers** to see a specific trade.";
    }

    // Jobs
    if (cbHas($msg, 'job', 'post', 'trabaho', 'open', 'completed', 'progress', 'cancel', 'ongoing')) {
        $status = cbJobStatus($msg);
        $where = "client_id = ?"; $params = [$uid];
        if ($status) { $where .= " AND status = ?"; $params[] = $status; }
        $s = $pdo->prepare("SELECT COUNT(*) FROM job_requests WHERE $where");
        $s->execute($params);
        $total = (int)$s->fetchColumn();
        $desc = $status ? strtolower(cbStatusLabel($status)) . ' ' : '';
        if (!$total) {
            return "📋 You have no {$desc}jobs." . ($status === null || $status === 'open' ? " [Post a Job](modules/client/post_job.php)" : '');
        }
        if ($count) {
            if ($status) return "📋 You have **$total** {$desc}" . cbPlural($total, 'job') . ". [Open My Jobs](modules/client/my_jobs.php)";
            $s = $pdo->prepare("SELECT status, COUNT(*) FROM job_requests WHERE client_id = ? GROUP BY status");
            $s->execute([$uid]);
            $by = $s->fetchAll(PDO::FETCH_KEY_PAIR);
            $parts = [];
            foreach (['open', 'in_progress', 'completed', 'cancelled'] as $st) if (!empty($by[$st])) $parts[] = strtolower(cbStatusLabel($st)) . ' ' . $by[$st];
            return "📋 You have posted **$total** " . cbPlural($total, 'job') . " (" . implode(', ', $parts) . ").";
        }
        $s = $pdo->prepare("
            SELECT j.id, j.title, j.status, (SELECT COUNT(*) FROM job_matches WHERE job_id = j.id) AS applicants
            FROM job_requests j WHERE j.$where ORDER BY j.created_at DESC LIMIT $limit
        ");
        $s->execute($params);
        $out = "📋 Your latest {$desc}jobs ($total total):\n";
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $j) {
            $out .= "• [" . cbClean($j['title']) . "](modules/client/job_details.php?id={$j['id']}) – " . cbStatusLabel($j['status']) . ", {$j['applicants']} " . cbPlural($j['applicants'], 'applicant') . "\n";
        }
        return rtrim($out);
    }

    return "🤔 Sorry, I didn't get that. Try **my open jobs**, **my applicants**, **workers to rate** or **how do I post a job**. Type **help** for more.";
}

// ---------- Worker ----------

function chatbotWorker($pdo, array $user, $msg) {
    $uid = $user['id'];
    $count = cbIsCount($msg);
    $limit = cbLimit($msg, 5);

    if (cbHas($msg, 'how', 'where', 'paano') && cbHas($msg, 'apply', 'get a job', 'find work', 'get hired')) {
        return "🙋 On your [Dashboard](modules/worker/dashboard.php), find a job you like and press **Apply** (or open it with **View**). The client is notified and you can follow it in [My Applications](modules/worker/job_requests.php).";
    }
    if (cbHas($msg, 'how', 'where', 'paano') && cbHas($msg, 'skill', 'category', 'profile', 'experience')) {
        return "🧰 Open your [Profile](modules/worker/profile.php) and press **Edit Profile** to update your skills, service category and experience.";
    }

    // Clients waiting for a rating
    if (cbHas($msg, 'rate', 'review', 'feedback')) {
        $s = $pdo->prepare("
            SELECT j.id, j.title, u.full_name FROM job_matches jm
            JOIN job_requests j ON jm.job_id = j.id JOIN users u ON u.id = j.client_id
            WHERE jm.worker_id = ? AND jm.status IN ('accepted','booked') AND j.status = 'completed'
              AND NOT EXISTS (SELECT 1 FROM ratings r JOIN bookings b ON r.booking_id = b.id WHERE r.reviewer_id = ? AND b.job_id = j.id)
            ORDER BY j.created_at DESC
        ");
        $s->execute([$uid, $uid]);
        $rows = $s->fetchAll(PDO::FETCH_ASSOC);
        if (!$rows) return "⭐ No clients are waiting for your rating. You can rate a client once their job is **Done**.";
        $out = "⭐ **" . count($rows) . "** " . cbPlural(count($rows), 'client') . " you can rate:\n";
        foreach (array_slice($rows, 0, $limit) as $r) $out .= "• " . cbClean($r['full_name']) . " – " . cbClean($r['title']) . "\n";
        return $out . "[Rate them in Work Done](modules/worker/job_requests.php?status=done)";
    }

    // My applications
    if (cbHas($msg, 'my application', 'applications', 'applied', 'pending', 'declined', 'rejected', 'accepted', 'my job', 'hired', 'finished', 'done', 'completed', 'booked', 'booking')) {
        $s = $pdo->prepare("
            SELECT COALESCE(SUM(jm.status = 'pending'),0) AS pending,
                   COALESCE(SUM(jm.status IN ('accepted','booked') AND j.status NOT IN ('completed','cancelled')),0) AS booked,
                   COALESCE(SUM(jm.status IN ('accepted','booked') AND j.status = 'completed'),0) AS done,
                   COALESCE(SUM(jm.status = 'declined'),0) AS declined
            FROM job_matches jm JOIN job_requests j ON j.id = jm.job_id WHERE jm.worker_id = ?
        ");
        $s->execute([$uid]);
        $c = array_map('intval', $s->fetch(PDO::FETCH_ASSOC));

        $pick = null;
        if (cbHas($msg, 'pending', 'waiting')) $pick = 'pending';
        elseif (cbHas($msg, 'declined', 'rejected')) $pick = 'declined';
        elseif (cbHas($msg, 'finished', 'done', 'completed')) $pick = 'done';
        elseif (cbHas($msg, 'accepted', 'hired', 'booked', 'booking', 'in progress', 'ongoing')) $pick = 'booked';

        if (!$pick) {
            $total = array_sum($c);
            if (!$total) return "📄 You haven't applied to any jobs yet. Browse jobs on your [Dashboard](modules/worker/dashboard.php).";
            return "📄 You have **$total** " . cbPlural($total, 'application') . ":\n• ⏳ Pending: **{$c['pending']}**\n• 🔨 Accepted (in progress): **{$c['booked']}**\n• ✅ Done: **{$c['done']}**\n• ❌ Declined: **{$c['declined']}**\n[Open My Applications](modules/worker/job_requests.php)";
        }

        $labels = ['pending' => 'pending', 'booked' => 'accepted', 'done' => 'finished', 'declined' => 'declined'];
        $cond = [
            'pending'  => "jm.status = 'pending'",
            'booked'   => "jm.status IN ('accepted','booked') AND j.status NOT IN ('completed','cancelled')",
            'done'     => "jm.status IN ('accepted','booked') AND j.status = 'completed'",
            'declined' => "jm.status = 'declined'",
        ][$pick];
        $n = $c[$pick];
        $link = "[Open My Applications](modules/worker/job_requests.php?status=$pick)";
        if (!$n) return "📄 You have no {$labels[$pick]} jobs right now. $link";
        if ($count) return "📄 You have **$n** {$labels[$pick]} " . cbPlural($n, 'job') . ". $link";
        $s = $pdo->prepare("
            SELECT j.id, j.title, j.budget, j.preferred_date, u.full_name AS client FROM job_matches jm
            JOIN job_requests j ON j.id = jm.job_id JOIN users u ON u.id = j.client_id
            WHERE jm.worker_id = ? AND $cond ORDER BY jm.matched_at DESC LIMIT $limit
        ");
        $s->execute([$uid]);
        $out = "📄 Your {$labels[$pick]} jobs ($n):\n";
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $j) {
            $out .= "• [" . cbClean($j['title']) . "](modules/worker/view_job.php?id={$j['id']}) – " . cbClean($j['client']) . ", " . cbPeso($j['budget'])
                . ($j['preferred_date'] && $pick === 'booked' ? ", " . date('M j', strtotime($j['preferred_date'])) : '') . "\n";
        }
        return $out . $link;
    }

    // Available jobs
    if (cbHas($msg, 'job', 'work', 'available', 'open', 'trabaho', 'hiring', 'new', 'plumb', 'electric', 'carpent', 'paint', 'clean', 'construct')) {
        $cat = cbCategory($pdo, $msg);
        if (!$cat && cbHas($msg, 'my category', 'my skill', 'for me', 'match')) {
            $p = $pdo->prepare("SELECT wp.service_category_id, c.name FROM worker_profiles wp JOIN service_categories c ON c.id = wp.service_category_id WHERE wp.user_id = ?");
            $p->execute([$uid]);
            if ($r = $p->fetch(PDO::FETCH_NUM)) $cat = [(int)$r[0], $r[1]];
        }
        $where = "j.status = 'open' AND j.id NOT IN (SELECT job_id FROM job_matches WHERE worker_id = ?)";
        $params = [$uid];
        if ($cat) { $where .= " AND j.category_id = ?"; $params[] = $cat[0]; }
        $s = $pdo->prepare("SELECT COUNT(*) FROM job_requests j WHERE $where");
        $s->execute($params);
        $total = (int)$s->fetchColumn();
        $desc = $cat ? cbClean($cat[1]) . ' ' : '';
        if (!$total) return "📋 There are no open {$desc}jobs you haven't applied to yet. I'll show new ones on your dashboard as they're posted.";
        if ($count) return "📋 There " . ($total == 1 ? 'is' : 'are') . " **$total** open {$desc}" . cbPlural($total, 'job') . " you can apply to. [Browse jobs](modules/worker/dashboard.php)";
        $s = $pdo->prepare("
            SELECT j.id, j.title, j.budget, j.address, c.name AS category FROM job_requests j
            LEFT JOIN service_categories c ON c.id = j.category_id
            WHERE $where ORDER BY j.created_at DESC LIMIT $limit
        ");
        $s->execute($params);
        $out = "📋 Newest open {$desc}jobs ($total total):\n";
        foreach ($s->fetchAll(PDO::FETCH_ASSOC) as $j) {
            $out .= "• [" . cbClean($j['title']) . "](modules/worker/view_job.php?id={$j['id']}) – " . cbClean($j['category'] ?? '') . ", " . cbPeso($j['budget'])
                . ($j['address'] ? ", " . cbClean(mb_strimwidth($j['address'], 0, 40, '…')) : '') . "\n";
        }
        return rtrim($out);
    }

    return "🤔 Sorry, I didn't get that. Try **available jobs**, **my applications**, **plumbing jobs** or **how do I apply**. Type **help** for more.";
}
