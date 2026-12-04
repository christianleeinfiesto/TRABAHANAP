<?php
/**
 * Changing the phone number on a client/worker profile needs SMS confirmation:
 *   1. The user saves a new number → it is NOT saved yet; a 6-digit code is texted to the NEW number.
 *   2. The user types the code in the pop-up → the number is saved.
 *   3. The OLD number gets a security alert, in case someone else made the change.
 * The code is stored only as a hash in the session, expires after 5 minutes, allows 5 tries,
 * and can be re-sent after 60 seconds.
 */

const PHONE_CODE_TTL = 300;
const PHONE_CODE_TRIES = 5;
const PHONE_CODE_RESEND = 60;

/** True when $new is a different number from $old (ignoring format: 0917… vs +63917…). */
function phoneChanged($old, $new) {
    $a = smsNormalizePhone($old) ?: preg_replace('/\D/', '', (string)$old);
    $b = smsNormalizePhone($new) ?: preg_replace('/\D/', '', (string)$new);
    return $a !== $b;
}

/** Another account already using this number? */
function phoneTakenByOther($pdo, $phone, $user_id) {
    $n = smsNormalizePhone($phone);
    $stmt = $pdo->prepare("SELECT id, phone FROM users WHERE id <> ? AND phone LIKE ?");
    $stmt->execute([$user_id, '%' . substr($n, 3)]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $u) {
        if (smsNormalizePhone($u['phone']) === $n) return true;
    }
    return false;
}

/** Create a code for the pending change and text it to the new number. */
function phoneChangeSendCode() {
    $code = (string)random_int(100000, 999999);
    $_SESSION['phone_change']['code_hash'] = password_hash($code, PASSWORD_DEFAULT);
    $_SESSION['phone_change']['expires']   = time() + PHONE_CODE_TTL;
    $_SESSION['phone_change']['sent_at']   = time();
    $_SESSION['phone_change']['attempts']  = 0;
    $_SESSION['phone_change']['demo_code'] = smsDemoShowCode() ? $code : null;
    $sent = sendSMS($_SESSION['phone_change']['phone'],
        "TrabaHanap: Your code to confirm this as your new phone number is $code. Valid for 5 minutes. Do not share this code.");
    return $sent || smsDemoShowCode();
}

/**
 * Called by the profile update: start confirming a new number.
 * Returns null on success (code sent), or an error message.
 */
function phoneChangeStart($pdo, $user_id, $new_phone) {
    $new_phone = preg_replace('/[\s-]/', '', $new_phone);
    if (!preg_match('/^(09|\+639)\d{9}$/', $new_phone)) {
        return "Please enter a valid Philippine mobile number (e.g., 09123456789). Your phone number was not changed.";
    }
    if (phoneTakenByOther($pdo, $new_phone, $user_id)) {
        return "That phone number is already used by another account. Your phone number was not changed.";
    }
    unset($_SESSION['phone_change_error'], $_SESSION['phone_change_info']);   // no leftovers from an earlier attempt
    $_SESSION['phone_change'] = ['user_id' => $user_id, 'phone' => $new_phone];
    if (!phoneChangeSendCode()) {
        unset($_SESSION['phone_change']);
        return "We couldn't send a code to $new_phone. Please check the number and try again. Your phone number was not changed.";
    }
    return null;
}

/** The pending change for this user, or null. */
function phoneChangePending($user_id) {
    $p = $_SESSION['phone_change'] ?? null;
    return ($p && (int)$p['user_id'] === (int)$user_id) ? $p : null;
}

/**
 * Handle the pop-up's buttons (verify / resend / cancel). Redirects and exits when it handled one.
 */
function phoneChangeHandlePost($pdo, $user) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_POST['phone_change_action'])) return;
    $uid = (int)$user['id'];
    $p = phoneChangePending($uid);
    $action = $_POST['phone_change_action'];

    if (!$p) {
        $_SESSION['error'] = "There is no phone number change waiting for confirmation.";
    } elseif ($action === 'cancel') {
        unset($_SESSION['phone_change']);
        $_SESSION['success'] = "Phone number change cancelled. Your number is still " . ($user['phone'] ?: 'not set') . ".";
    } elseif ($action === 'resend') {
        $wait = PHONE_CODE_RESEND - (time() - ($p['sent_at'] ?? 0));
        if ($wait > 0) {
            $_SESSION['phone_change_error'] = "Please wait $wait seconds before asking for a new code.";
        } elseif (phoneChangeSendCode()) {
            $_SESSION['phone_change_info'] = "A new code was sent to " . maskPhone($p['phone']) . ".";
        } else {
            $_SESSION['phone_change_error'] = "We couldn't send the code. Please try again in a minute.";
        }
    } elseif ($action === 'verify') {
        $code = preg_replace('/\D/', '', $_POST['code'] ?? '');
        if (($p['expires'] ?? 0) < time()) {
            $_SESSION['phone_change_error'] = "This code has expired. Tap \"Send a new code\".";
        } elseif (($p['attempts'] ?? 0) >= PHONE_CODE_TRIES) {
            $_SESSION['phone_change_error'] = "Too many wrong codes. Tap \"Send a new code\".";
        } elseif (strlen($code) !== 6 || !password_verify($code, $p['code_hash'])) {
            $_SESSION['phone_change']['attempts'] = ($p['attempts'] ?? 0) + 1;
            $left = PHONE_CODE_TRIES - $_SESSION['phone_change']['attempts'];
            $_SESSION['phone_change_error'] = "Wrong code. " . ($left > 0 ? "$left tries left." : "Tap \"Send a new code\".");
        } elseif (phoneTakenByOther($pdo, $p['phone'], $uid)) {
            unset($_SESSION['phone_change']);
            $_SESSION['error'] = "That phone number was just registered by another account. Your phone number was not changed.";
        } else {
            $old = $user['phone'];
            $pdo->prepare("UPDATE users SET phone = ? WHERE id = ?")->execute([$p['phone'], $uid]);
            unset($_SESSION['phone_change']);
            notifyUser($pdo, $uid, 'system', 'Phone number changed',
                'Your phone number was changed to ' . maskPhone($p['phone']) . '. If you did not do this, change your password and contact the admin.',
                'modules/{role}/profile.php');
            if ($old && isPhMobile($old)) {
                sendSMS($old, 'TrabaHanap: The phone number on your account was changed to ' . maskPhone($p['phone'])
                    . '. If you did not do this, log in, change your password and contact the admin.');
            }
            $_SESSION['success'] = "Phone number confirmed and updated to {$p['phone']}.";
        }
    }
    if (!phoneChangePending($uid)) unset($_SESSION['phone_change_error'], $_SESSION['phone_change_info']);
    header('Location: profile.php');
    exit;
}

/** The confirmation pop-up (opens by itself while a change is pending). Place it just before </body>. */
function phoneChangeModal($user_id) {
    $p = phoneChangePending($user_id);
    if (!$p) return '';
    $error = $_SESSION['phone_change_error'] ?? '';
    $info  = $_SESSION['phone_change_info'] ?? '';
    unset($_SESSION['phone_change_error'], $_SESSION['phone_change_info']);
    $expired = ($p['expires'] ?? 0) < time();
    $resend_in = max(0, PHONE_CODE_RESEND - (time() - ($p['sent_at'] ?? 0)));
    $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);

    ob_start(); ?>
<div class="modal fade" id="phoneChangeModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false" aria-labelledby="phoneChangeTitle">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="phoneChangeTitle"><i class="fas fa-shield-halved me-2 text-success"></i>Confirm your new number</h5>
            </div>
            <form method="POST" id="phoneCodeForm" autocomplete="off">
                <div class="modal-body">
                    <p class="mb-3">For your security, we texted a 6-digit code to <strong><?= $h(maskPhone($p['phone'])) ?></strong>.
                        Your phone number will only change after you enter it.</p>
                    <?php if ($error): ?><div class="alert alert-danger py-2 small mb-3"><?= $h($error) ?></div><?php endif; ?>
                    <?php if ($info): ?><div class="alert alert-success py-2 small mb-3"><?= $h($info) ?></div><?php endif; ?>
                    <?php if (!empty($p['demo_code'])): ?><div class="alert alert-warning py-2 small mb-3">Demo mode – your code is <strong><?= $h($p['demo_code']) ?></strong></div><?php endif; ?>
                    <input type="hidden" name="phone_change_action" value="verify">
                    <label class="form-label small fw-bold" for="phoneCodeInput">Verification code</label>
                    <input type="text" name="code" id="phoneCodeInput" class="form-control form-control-lg text-center fw-bold"
                           style="letter-spacing: 8px;" inputmode="numeric" pattern="\d{6}" maxlength="6"
                           autocomplete="one-time-code" placeholder="&bull;&bull;&bull;&bull;&bull;&bull;" <?= $expired ? '' : 'required autofocus' ?>>
                    <div class="small text-muted mt-2"><?= $expired ? 'This code has expired.' : 'The code is valid for 5 minutes.' ?></div>
                </div>
                <div class="modal-footer justify-content-between">
                    <div class="d-flex gap-2">
                        <button type="submit" form="phoneResendForm" class="btn btn-link btn-sm px-0" id="phoneResendBtn"
                                data-wait="<?= (int)$resend_in ?>" <?= $resend_in > 0 ? 'disabled' : '' ?>>Send a new code</button>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" form="phoneCancelForm" class="btn btn-secondary">Cancel</button>
                        <button type="submit" class="btn btn-success"><i class="fas fa-check me-1"></i> Confirm</button>
                    </div>
                </div>
            </form>
            <form method="POST" id="phoneResendForm"><input type="hidden" name="phone_change_action" value="resend"></form>
            <form method="POST" id="phoneCancelForm"><input type="hidden" name="phone_change_action" value="cancel"></form>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var el = document.getElementById('phoneChangeModal');
    document.body.appendChild(el);   // keep it above the page's animated cards
    bootstrap.Modal.getOrCreateInstance(el).show();
    el.addEventListener('shown.bs.modal', function () { var i = document.getElementById('phoneCodeInput'); if (i) i.focus(); });

    // Only digits; submit as soon as 6 are typed
    var input = document.getElementById('phoneCodeInput');
    input.addEventListener('input', function () {
        this.value = this.value.replace(/\D/g, '').slice(0, 6);
        if (this.value.length === 6) document.getElementById('phoneCodeForm').requestSubmit();
    });

    // "Send a new code" countdown
    var btn = document.getElementById('phoneResendBtn');
    var wait = parseInt(btn.dataset.wait, 10) || 0;
    var label = btn.textContent;
    (function tick() {
        if (wait <= 0) { btn.disabled = false; btn.textContent = label; return; }
        btn.textContent = label + ' (' + wait + 's)';
        wait--; setTimeout(tick, 1000);
    })();
    document.getElementById('phoneCancelForm').addEventListener('submit', function (e) {
        if (!confirm('Cancel changing your phone number?')) e.preventDefault();
    });
});
</script>
<?php
    return ob_get_clean();
}
