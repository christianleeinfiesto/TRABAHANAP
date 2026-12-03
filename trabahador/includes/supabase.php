<?php
/**
 * Supabase integration
 * --------------------
 * Used for:
 *   1. Two-factor authentication (email one-time code via Supabase Auth)
 *   2. Real-time in-app messaging (Supabase Realtime "broadcast" pings)
 *
 * MySQL remains the main database. Supabase only sends the login codes and
 * delivers "you have a new message" signals. Message text never goes to Supabase.
 *
 * Fill in the values below from: Supabase Dashboard → Project Settings → API.
 * Leave SUPABASE_URL empty to switch both features off (login works without
 * 2FA and chat falls back to polling).
 *
 * KEEP THE SERVICE ROLE KEY SECRET. It is only ever used server-side in PHP.
 */

define('SUPABASE_URL', 'https://gehbuwtrazvqgevngisb.supabase.co');               // e.g. https://abcdefghijkl.supabase.co
define('SUPABASE_ANON_KEY', 'sb_publishable_IAkeLYfkfKvX-hemeCcS3A_dNgb67hc');          // "anon" / "publishable" key (safe for the browser)
define('SUPABASE_SERVICE_ROLE_KEY', 'sb_secret_faSN182kLe0cgaEleV5pSQ_7XWlY6Yx');  // "service_role" / "secret" key (server only!)

// Turn login 2FA on/off without removing the keys (off: users log in with just email/phone + password).
define('SUPABASE_2FA_ENABLED', false);

// Random secret used to derive private realtime channel names.
// Change this to any long random string.
define('REALTIME_CHANNEL_SECRET', 'change-me-to-a-long-random-string');

function supabaseConfigured() {
    return SUPABASE_URL !== '' && SUPABASE_ANON_KEY !== '';
}

function twoFactorEnabled() {
    return SUPABASE_2FA_ENABLED && supabaseConfigured();
}

function realtimeEnabled() {
    return supabaseConfigured() && SUPABASE_SERVICE_ROLE_KEY !== '';
}

/**
 * Low-level HTTP call to Supabase. Returns ['status' => int, 'body' => array|null].
 */
function supabaseRequest($method, $path, $body = null, $useServiceKey = false) {
    $key = $useServiceKey ? SUPABASE_SERVICE_ROLE_KEY : SUPABASE_ANON_KEY;
    $ch = curl_init(rtrim(SUPABASE_URL, '/') . $path);
    $headers = [
        'apikey: ' . $key,
        'Authorization: Bearer ' . $key,
        'Content-Type: application/json',
    ];
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
    ]);
    if ($body !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    }
    $response = curl_exec($ch);
    if ($response === false) {
        $err = curl_error($ch);
        curl_close($ch);
        supabaseLog("cURL error on $path: $err");
        return ['status' => 0, 'body' => null];
    }
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($status >= 400) {
        supabaseLog("HTTP $status on $path: $response");
    }
    return ['status' => $status, 'body' => json_decode($response, true)];
}

function supabaseLog($line) {
    @file_put_contents(__DIR__ . '/../supabase_log.txt', date('Y-m-d H:i:s') . " | $line\n", FILE_APPEND);
}

// ============================================================
// 2FA – EMAIL ONE-TIME CODE
// ============================================================

/**
 * Ask Supabase Auth to email a one-time code to this address.
 * The email templates in Supabase must contain {{ .Token }} (see setup notes).
 */
function supabaseSendEmailOtp($email) {
    $res = supabaseRequest('POST', '/auth/v1/otp', [
        'email'       => $email,
        'create_user' => true,
    ]);
    return $res['status'] >= 200 && $res['status'] < 300;
}

/**
 * Check a code the user typed. Returns true when Supabase accepts it.
 */
function supabaseVerifyEmailOtp($email, $token) {
    $res = supabaseRequest('POST', '/auth/v1/verify', [
        'type'  => 'email',
        'email' => $email,
        'token' => $token,
    ]);
    return $res['status'] === 200 && !empty($res['body']['access_token']);
}

// ============================================================
// REALTIME – PRIVATE PER-USER CHANNELS
// ============================================================

/**
 * Channel name for a user. Derived with a secret so other people cannot guess it.
 */
function userRealtimeChannel($user_id) {
    return 'user-' . substr(hash_hmac('sha256', (string)$user_id, REALTIME_CHANNEL_SECRET), 0, 32);
}

/**
 * Send a broadcast event to a user's channel. Only send IDs, never message text.
 */
function supabaseBroadcastToUser($user_id, $event, array $payload) {
    if (!realtimeEnabled()) return false;
    $res = supabaseRequest('POST', '/realtime/v1/api/broadcast', [
        'messages' => [[
            'topic'   => userRealtimeChannel($user_id),
            'event'   => $event,
            'payload' => $payload,
        ]],
    ], true);
    return $res['status'] >= 200 && $res['status'] < 300;
}
