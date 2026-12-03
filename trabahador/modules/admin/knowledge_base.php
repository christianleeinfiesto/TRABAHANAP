<?php
/**
 * Chatbot knowledge base (Objective 6b): admins add, edit, turn off and delete the
 * questions and answers the TrabaHanap Assistant uses for platform help.
 */
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/chatbot.php';
requireLogin();
requireRole('admin');

$admin_id = $_SESSION['user_id'];
$audiences = ['all' => 'Everyone', 'client' => 'Clients', 'worker' => 'Workers', 'admin' => 'Admins'];

function kbLog($pdo, $admin_id, $action, $details) {
    $pdo->prepare("INSERT INTO admin_logs (admin_id, action, details) VALUES (?, ?, ?)")->execute([$admin_id, $action, $details]);
}

// ---------- Add / Edit / Toggle / Delete ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action   = $_POST['action'] ?? '';
    $id       = (int)($_POST['id'] ?? 0);
    $question = trim(preg_replace('/\s+/', ' ', (string)($_POST['question'] ?? '')));
    $keywords = trim(preg_replace('/\s*,\s*/', ', ', strtolower((string)($_POST['keywords'] ?? ''))), ', ');
    $answer   = trim((string)($_POST['answer'] ?? ''));
    $audience = array_key_exists($_POST['audience'] ?? '', $audiences) ? $_POST['audience'] : 'all';

    try {
        if ($action === 'add' || $action === 'edit') {
            if (mb_strlen($question) < 5 || mb_strlen($question) > 255) throw new RuntimeException('The question must be 5 to 255 characters.');
            if ($keywords === '') throw new RuntimeException('Add at least one keyword so the chatbot can find this answer.');
            if (mb_strlen($answer) < 5) throw new RuntimeException('Please write an answer.');
            if ($action === 'add') {
                $pdo->prepare("INSERT INTO chatbot_kb (question, keywords, answer, audience, created_by) VALUES (?,?,?,?,?)")
                    ->execute([$question, $keywords, $answer, $audience, $admin_id]);
                kbLog($pdo, $admin_id, 'kb_add', "Added chatbot answer \"$question\"");
                $_SESSION['success'] = 'The answer was added. The chatbot uses it right away.';
            } else {
                $pdo->prepare("UPDATE chatbot_kb SET question = ?, keywords = ?, answer = ?, audience = ? WHERE id = ?")
                    ->execute([$question, $keywords, $answer, $audience, $id]);
                kbLog($pdo, $admin_id, 'kb_edit', "Edited chatbot answer #$id \"$question\"");
                $_SESSION['success'] = 'The answer was updated.';
            }
        } elseif ($action === 'toggle') {
            $pdo->prepare("UPDATE chatbot_kb SET is_active = 1 - is_active WHERE id = ?")->execute([$id]);
            kbLog($pdo, $admin_id, 'kb_toggle', "Turned chatbot answer #$id on/off");
            $_SESSION['success'] = 'The answer was turned ' . ((int)$pdo->query("SELECT is_active FROM chatbot_kb WHERE id = " . $id)->fetchColumn() ? 'on.' : 'off.');
        } elseif ($action === 'delete') {
            $q = $pdo->prepare("SELECT question FROM chatbot_kb WHERE id = ?");
            $q->execute([$id]);
            $old = $q->fetchColumn();
            $pdo->prepare("DELETE FROM chatbot_kb WHERE id = ?")->execute([$id]);
            kbLog($pdo, $admin_id, 'kb_delete', "Deleted chatbot answer \"$old\"");
            $_SESSION['success'] = 'The answer was deleted.';
        }
    } catch (RuntimeException $e) {
        $_SESSION['error'] = $e->getMessage();
        $_SESSION['kb_form'] = compact('id', 'question', 'keywords', 'answer', 'audience');
        header('Location: knowledge_base.php' . ($action === 'edit' ? '?edit=' . $id : '') . '#kbForm');
        exit;
    }
    header('Location: knowledge_base.php');
    exit;
}

// ---------- Data ----------
$editing = null;
if (isset($_GET['edit'])) {
    $s = $pdo->prepare("SELECT * FROM chatbot_kb WHERE id = ?");
    $s->execute([(int)$_GET['edit']]);
    $editing = $s->fetch(PDO::FETCH_ASSOC) ?: null;
}
$form = $_SESSION['kb_form'] ?? $editing ?? ['question' => '', 'keywords' => '', 'answer' => '', 'audience' => 'all'];
unset($_SESSION['kb_form']);

$search = trim((string)($_GET['q'] ?? ''));
$sql = "SELECT * FROM chatbot_kb";
$params = [];
if ($search !== '') {
    $sql .= " WHERE question LIKE ? OR keywords LIKE ? OR answer LIKE ?";
    $params = array_fill(0, 3, '%' . $search . '%');
}
$sql .= " ORDER BY is_active DESC, times_used DESC, id DESC";
$st = $pdo->prepare($sql);
$st->execute($params);
$rows = $st->fetchAll(PDO::FETCH_ASSOC);

// "Try a question": which answer would the chatbot give?
$tryQ = trim((string)($_GET['try'] ?? ''));
$tryRole = array_key_exists($_GET['as'] ?? '', $audiences) && ($_GET['as'] ?? '') !== 'all' ? $_GET['as'] : 'client';
$tryAnswer = null;
if ($tryQ !== '') {
    $m = trim(preg_replace('/[?!.,]+/', ' ', strtolower($tryQ)));
    $tryAnswer = cbKnowledge($pdo, $tryRole, $m, 1);
}

$page_title = 'Chatbot Knowledge Base';
$breadcrumb = 'Home / Chatbot / Knowledge Base';
$page_css = '
    .kb-grid { display: grid; grid-template-columns: minmax(0, 1fr) 380px; gap: 20px; align-items: start; }
    @media (max-width: 1100px) { .kb-grid { grid-template-columns: 1fr; } }
    .kb-card { background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 16px; box-shadow: var(--shadow-card); padding: 20px; }
    .kb-card h5 { font-weight: 700; margin-bottom: 14px; }
    .kb-item { border: 1px solid var(--th-border); border-radius: 12px; padding: 14px 16px; background: var(--th-surface); }
    .kb-item + .kb-item { margin-top: 10px; }
    .kb-item.off { opacity: 0.55; }
    .kb-q { font-weight: 700; color: var(--th-text); }
    .kb-a { color: var(--th-text-2); font-size: 14px; margin: 6px 0 8px; white-space: pre-line; }
    .kb-tags { display: flex; flex-wrap: wrap; gap: 6px; }
    .kb-tag { font-size: 11.5px; padding: 3px 9px; border-radius: 999px; background: var(--th-brand-soft); color: var(--brand-dark); }
    html[data-bs-theme="dark"] .kb-tag { color: var(--brand-light); }
    .kb-meta { font-size: 12px; color: var(--th-muted); }
    .kb-actions { display: flex; gap: 6px; flex-wrap: wrap; }
    .kb-actions form { margin: 0; }
    .kb-try-answer { background: var(--th-surface-2); border: 1px solid var(--th-border); border-radius: 12px; padding: 12px 14px; font-size: 14px; white-space: pre-line; }
    .kb-help { font-size: 12.5px; color: var(--th-muted); }
';
include 'header.php';
?>

<?php if (isset($_SESSION['success'])): ?>
    <div class="alert alert-success"><i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
<?php endif; ?>
<?php if (isset($_SESSION['error'])): ?>
    <div class="alert alert-danger"><i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
<?php endif; ?>

<p class="text-muted mb-3">These are the answers the TrabaHanap Assistant gives when people ask about the platform. Changes take effect immediately.</p>

<div class="kb-grid">
    <!-- List -->
    <div class="kb-card">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h5 class="mb-0"><i class="fas fa-book me-2 text-success"></i><?= count($rows) ?> <?= count($rows) === 1 ? 'answer' : 'answers' ?></h5>
            <form method="get" class="d-flex gap-2">
                <input type="search" name="q" class="form-control form-control-sm" placeholder="Search answers" value="<?= htmlspecialchars($search) ?>" aria-label="Search answers">
                <button class="btn btn-sm btn-outline-secondary" type="submit"><i class="fas fa-search"></i></button>
            </form>
        </div>

        <?php if (!$rows): ?>
            <p class="text-muted mb-0">No answers<?= $search !== '' ? ' match your search' : ' yet. Add the first one on the right' ?>.</p>
        <?php endif; ?>

        <?php foreach ($rows as $r): ?>
            <div class="kb-item <?= $r['is_active'] ? '' : 'off' ?>">
                <div class="d-flex justify-content-between gap-2 flex-wrap">
                    <div class="kb-q"><?= htmlspecialchars($r['question']) ?></div>
                    <div class="kb-meta">
                        <span class="badge bg-light text-dark border"><?= $audiences[$r['audience']] ?></span>
                        <?php if (!$r['is_active']): ?><span class="badge bg-secondary">Off</span><?php endif; ?>
                        · used <?= (int)$r['times_used'] ?>×
                    </div>
                </div>
                <div class="kb-a"><?= htmlspecialchars($r['answer']) ?></div>
                <div class="d-flex justify-content-between align-items-end gap-2 flex-wrap">
                    <div class="kb-tags">
                        <?php foreach (array_filter(array_map('trim', explode(',', $r['keywords']))) as $k): ?>
                            <span class="kb-tag"><?= htmlspecialchars($k) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <div class="kb-actions">
                        <a class="btn btn-sm btn-outline-secondary" href="?edit=<?= (int)$r['id'] ?>#kbForm"><i class="fas fa-pen"></i> Edit</a>
                        <form method="post">
                            <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                            <button class="btn btn-sm btn-outline-secondary" type="submit"><i class="fas fa-power-off"></i> <?= $r['is_active'] ? 'Turn off' : 'Turn on' ?></button>
                        </form>
                        <form method="post" onsubmit="return confirm('Delete this answer?');">
                            <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                            <button class="btn btn-sm btn-outline-danger" type="submit"><i class="fas fa-trash"></i> Delete</button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Form + tester -->
    <div class="d-flex flex-column gap-3">
        <div class="kb-card" id="kbForm">
            <h5><i class="fas <?= $editing ? 'fa-pen' : 'fa-plus' ?> me-2 text-success"></i><?= $editing ? 'Edit answer' : 'Add an answer' ?></h5>
            <form method="post">
                <input type="hidden" name="action" value="<?= $editing ? 'edit' : 'add' ?>">
                <?php if ($editing): ?><input type="hidden" name="id" value="<?= (int)$editing['id'] ?>"><?php endif; ?>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="kbQ">Question</label>
                    <input class="form-control" id="kbQ" name="question" maxlength="255" required placeholder="e.g. How do I cancel a job?" value="<?= htmlspecialchars($form['question']) ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="kbK">Keywords</label>
                    <input class="form-control" id="kbK" name="keywords" maxlength="500" required placeholder="cancel job, delete job, remove job" value="<?= htmlspecialchars($form['keywords']) ?>">
                    <div class="kb-help mt-1">Separate with commas. A keyword with several words matches when all its words are in the question.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="kbA">Answer</label>
                    <textarea class="form-control" id="kbA" name="answer" rows="5" required placeholder="Write the answer the chatbot should give."><?= htmlspecialchars($form['answer']) ?></textarea>
                    <div class="kb-help mt-1">Use **double asterisks** for bold, and [link text](modules/client/my_jobs.php) for a link.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="kbAud">Who sees it</label>
                    <select class="form-select" id="kbAud" name="audience">
                        <?php foreach ($audiences as $k => $label): ?>
                            <option value="<?= $k ?>" <?= ($form['audience'] ?? 'all') === $k ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-success" type="submit"><i class="fas fa-save"></i> <?= $editing ? 'Save changes' : 'Add answer' ?></button>
                    <?php if ($editing): ?><a class="btn btn-outline-secondary" href="knowledge_base.php">Cancel</a><?php endif; ?>
                </div>
            </form>
        </div>

        <div class="kb-card">
            <h5><i class="fas fa-vial me-2 text-success"></i>Try a question</h5>
            <form method="get" class="mb-2">
                <div class="input-group mb-2">
                    <input class="form-control" name="try" placeholder="e.g. is this app free?" value="<?= htmlspecialchars($tryQ) ?>" aria-label="Question to try">
                    <select class="form-select" name="as" style="max-width: 120px;" aria-label="Ask as">
                        <?php foreach (['client' => 'Client', 'worker' => 'Worker', 'admin' => 'Admin'] as $k => $label): ?>
                            <option value="<?= $k ?>" <?= $tryRole === $k ? 'selected' : '' ?>><?= $label ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn-sm btn-outline-success" type="submit"><i class="fas fa-play"></i> Test</button>
            </form>
            <?php if ($tryQ !== ''): ?>
                <?php if ($tryAnswer): ?>
                    <div class="kb-try-answer" id="kbTry"></div>
                    <script src="<?= BASE_URL ?>assets/js/chatbot.js?v=2"></script>
                    <script>document.getElementById('kbTry').innerHTML = TrabaChat.render(<?= json_encode($tryAnswer, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?>, <?= json_encode(BASE_URL) ?>);</script>
                <?php else: ?>
                    <div class="kb-try-answer text-muted">No knowledge-base answer matches. Add one with keywords from this question.</div>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php include 'footer.php'; ?>
