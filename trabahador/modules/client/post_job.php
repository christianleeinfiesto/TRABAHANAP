<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('client');

$categories = $pdo->query("SELECT * FROM service_categories")->fetchAll();

// Only clients whose ID has been approved by an admin may post jobs
$me = getUser($pdo, $_SESSION['user_id']);
$client_verified = !empty($me['is_verified']);
$has_pending_docs = !$client_verified && count(getVerificationDocs($me['verification_docs'] ?? '')) > 0;

// Draft prepared by the TrabaHanap Assistant (includes/chatbot.php → cbDraftHandle)
$draft = (isset($_GET['draft']) && !empty($_SESSION['cb_job_draft'])) ? $_SESSION['cb_job_draft'] : null;
$dv = function ($key, $default = '') use ($draft) { return htmlspecialchars((string)($draft[$key] ?? $default)); };
$draft_cat = $draft['category'][0] ?? null;

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !$client_verified) {
    $_SESSION['error'] = "Your account must be verified before you can post a job.";
    header("Location: post_job.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $client_id        = $_SESSION['user_id'];
    $category_id      = (int)$_POST['category_id'];
    $title            = trim($_POST['title']);
    $description      = trim($_POST['description']);
    $required_workers = (int)$_POST['required_workers'];
    $preferred_date   = $_POST['preferred_date'] ?: null;
    $preferred_time   = $_POST['preferred_time'] ?: null;
    $estimated_days  = (int)round((float)($_POST['estimated_days'] ?? 0));
    $estimated_days  = $estimated_days > 0 ? min($estimated_days, 365) : null;
    $address          = trim($_POST['address']);
    $budget           = $_POST['budget'];

    if (!$preferred_date || !$preferred_time || !$estimated_days) {
        $_SESSION['error'] = "Please fill in the preferred date, preferred time and estimated days.";
        header("Location: post_job.php");
        exit;
    }

    $stmt = $pdo->prepare("INSERT INTO job_requests (client_id, category_id, title, description, required_workers, preferred_date, preferred_time, estimated_days, address, budget, status) VALUES (?,?,?,?,?,?,?,?,?,?, 'open')");
    $stmt->execute([$client_id, $category_id, $title, $description, $required_workers, $preferred_date, $preferred_time, $estimated_days, $address, $budget]);
    $job_id = $pdo->lastInsertId();

    $sql = "SELECT u.id, u.phone, u.full_name FROM users u
            JOIN worker_profiles wp ON u.id = wp.user_id
            WHERE u.role = 'worker' AND u.is_verified = 1 AND wp.service_category_id = ?";
    $stmt2 = $pdo->prepare($sql);
    $stmt2->execute([$category_id]);
    $workers = $stmt2->fetchAll();

    $matched_count = 0;
    foreach ($workers as $worker) {
        $pdo->prepare("INSERT INTO job_matches (job_id, worker_id, status) VALUES (?,?, 'pending')")->execute([$job_id, $worker['id']]);

        notifyUser($pdo, $worker['id'], 'job_match',
            'New Job Available: ' . $title,
            "A new job matching your skills has been posted. Budget: ₱" . number_format($budget, 2) . " | Location: " . $address,
            'modules/worker/view_job.php?id=' . (int)$job_id);

        // Plain text only: a "₱" or emoji makes the SMS Unicode, which splits it into 2-3 texts
        sendSMS($worker['phone'], "TrabaHanap: New job '" . mb_substr($title, 0, 40) . "' matching your skills. Budget: PHP " . number_format($budget, 2) . ". Open the app to view and apply.");
        $matched_count++;
    }

    unset($_SESSION['cb_job_draft']);   // the assistant's draft has been used
    $_SESSION['success'] = "Job posted! $matched_count worker(s) have been notified.";
    header("Location: my_jobs.php");
    exit;
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Post Job – TrabaHanap</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --brand: #0f766e; --brand-dark: #115e59; }
        body { background: var(--th-bg); }

        .page { width: min(900px, calc(100% - 32px)); margin: 18px auto 40px; }

        /* ---------- Panel ---------- */
        .post-job {
            background: var(--th-surface);
            border: 1px solid var(--th-border);
            border-radius: 6px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.08);
            overflow: hidden;
            animation: pjIn 0.35s ease both;
        }
        @keyframes pjIn { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }

        .pj-hero {
            position: relative;
            overflow: hidden;
            padding: 24px 28px;
            color: #fff;
            background: linear-gradient(135deg, #115e59 0%, #0f766e 60%, #2dd4bf 100%);
        }
        .pj-hero::after {
            content: "\f0a1";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            position: absolute;
            right: 24px; top: -18px;
            font-size: 140px;
            color: rgba(255, 255, 255, 0.09);
            transform: rotate(-12deg);
            pointer-events: none;
        }
        .pj-hero h2 { position: relative; margin: 0; font-weight: 800; font-size: 1.6rem; }
        .pj-hero p { position: relative; margin: 4px 0 0; opacity: 0.92; font-size: 14px; }

        .pj-body { padding: 24px 28px 26px; }
        @media (max-width: 576px) {
            .pj-hero { padding: 20px 18px; }
            .pj-body { padding: 18px 16px; }
        }

        /* ---------- Sections ---------- */
        .pj-section + .pj-section { margin-top: 22px; padding-top: 20px; border-top: 1px dashed var(--th-border); }
        .pj-section-title { display: flex; align-items: center; gap: 10px; font-weight: 700; color: var(--th-text); margin-bottom: 14px; }
        .pj-section-title .num {
            width: 26px; height: 26px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 12px; font-weight: 800;
            background: rgba(15, 118, 110, 0.14); color: var(--brand);
        }

        .field { margin-bottom: 14px; }
        .field label, .field .label {
            display: block;
            font-weight: 600;
            font-size: 12.5px;
            color: var(--th-text-2);
            margin-bottom: 5px;
        }
        .req { color: #e74a3b; }

        .form-control {
            border: 1.5px solid var(--th-border);
            border-radius: 6px;
            padding: 9px 13px;
            font-size: 14px;
            background: var(--th-surface);
            transition: border-color 0.15s, box-shadow 0.15s;
        }
        .form-control:focus { border-color: var(--brand); box-shadow: 0 0 0 0.2rem rgba(15, 118, 110, 0.15); }
        textarea.form-control { min-height: 90px; resize: vertical; }
        .counter { font-size: 11.5px; color: var(--th-muted); text-align: right; margin-top: 4px; }

        /* Input with a leading icon */
        .ico { position: relative; }
        .ico > i, .ico > .prefix {
            position: absolute; left: 13px; top: 50%; transform: translateY(-50%);
            color: var(--brand); font-size: 14px; font-weight: 700; pointer-events: none;
        }
        .ico .form-control { padding-left: 38px; }

        .field-row { display: grid; grid-template-columns: repeat(3, 1fr); gap: 12px; }
        @media (max-width: 640px) { .field-row { grid-template-columns: 1fr; } }

        /* Workers stepper */
        .stepper { display: flex; }
        .stepper button {
            width: 40px; flex-shrink: 0;
            border: 1.5px solid var(--th-border);
            background: var(--th-surface-2);
            color: var(--th-text-2);
            font-weight: 700;
            transition: color 0.15s, background 0.15s;
        }
        .stepper button:hover { color: var(--brand); background: var(--th-brand-soft); }
        .stepper button:first-child { border-radius: 6px 0 0 6px; border-right: 0; }
        .stepper button:last-child { border-radius: 0 6px 6px 0; border-left: 0; }
        .stepper .form-control { border-radius: 0; text-align: center; }

        /* ---------- Category picker ---------- */
        .category-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(130px, 1fr)); gap: 10px; }
        .category-tile { position: relative; }
        .category-tile input { position: absolute; opacity: 0; pointer-events: none; }
        .category-tile label {
            display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 6px;
            padding: 14px 10px;
            border: 1.5px solid var(--th-border);
            border-radius: 6px;
            cursor: pointer;
            background: var(--th-surface);
            min-height: 78px;
            transition: border-color 0.15s, background 0.15s, transform 0.15s, box-shadow 0.15s;
        }
        .category-tile label i {
            width: 34px; height: 34px; border-radius: 6px;
            display: flex; align-items: center; justify-content: center;
            font-size: 15px; color: var(--th-muted); background: var(--th-surface-2);
            transition: background 0.15s, color 0.15s;
        }
        .category-tile label span { font-size: 12.5px; font-weight: 600; color: var(--th-text-2); }
        .category-tile label:hover { border-color: rgba(15, 118, 110, 0.5); transform: translateY(-2px); }
        .category-tile input:checked + label {
            border-color: var(--brand);
            background: var(--th-brand-soft);
            box-shadow: 0 4px 12px rgba(15, 118, 110, 0.18);
        }
        .category-tile input:checked + label i { background: var(--brand); color: #fff; }
        .category-tile input:checked + label span { color: var(--brand-dark); }
        html[data-bs-theme="dark"] .category-tile input:checked + label span { color: #5eead4; }
        .category-tile input:focus-visible + label { outline: 2px solid var(--brand); outline-offset: 2px; }

        /* ---------- Live summary ---------- */
        .summary {
            display: grid; grid-template-columns: repeat(3, 1fr); gap: 10px;
            margin-top: 4px; padding: 14px;
            border-radius: 6px;
            background: var(--th-brand-soft);
            border: 1px solid rgba(15, 118, 110, 0.25);
        }
        .summary .s-lbl { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; color: var(--th-muted); }
        .summary .s-val { font-size: 18px; font-weight: 800; color: var(--th-text); }
        .summary .s-val.green { color: var(--brand); }
        @media (max-width: 480px) { .summary .s-val { font-size: 15px; } }

        /* ---------- Actions ---------- */
        .actions {
            display: flex; justify-content: flex-end; align-items: center; gap: 10px;
            margin-top: 22px; padding-top: 18px;
            border-top: 1px solid var(--th-border);
        }
        .btn-publish {
            background: linear-gradient(135deg, #0f766e, #2dd4bf);
            color: #fff; border: none;
            padding: 11px 28px; border-radius: 6px;
            font-weight: 700; font-size: 14.5px;
            box-shadow: 0 4px 12px rgba(15, 118, 110, 0.28);
            transition: transform 0.2s, box-shadow 0.2s;
        }
        .btn-publish:hover { transform: translateY(-1px); box-shadow: 0 6px 16px rgba(15, 118, 110, 0.35); color: #fff; }
        .btn-cancel {
            padding: 10px 22px; border-radius: 6px;
            font-weight: 600; font-size: 13.5px;
            border: 1.5px solid var(--th-border);
            background: var(--th-surface); color: var(--th-muted);
            text-decoration: none; transition: background 0.2s, color 0.2s;
        }
        .btn-cancel:hover { background: var(--th-surface-2); color: var(--th-text); }
        @media (max-width: 640px) {
            .actions { flex-direction: column-reverse; align-items: stretch; }
            .btn-publish, .btn-cancel { width: 100%; text-align: center; }
        }

        @media (prefers-reduced-motion: reduce) {
            .post-job { animation: none; }
            .category-tile label:hover { transform: none; }
        }
    </style>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=3"></script>
</head>
<body>
<?php
// Icon per service category (matched by name); falls back to a generic tool icon
function categoryIcon($name) {
    $n = strtolower($name);
    $map = [
        'plumb' => 'fa-faucet-drip', 'electr' => 'fa-bolt', 'carpent' => 'fa-hammer',
        'paint' => 'fa-paint-roller', 'clean' => 'fa-broom', 'construct' => 'fa-helmet-safety',
        'garden' => 'fa-seedling', 'landscap' => 'fa-seedling', 'appliance' => 'fa-plug',
    ];
    foreach ($map as $key => $icon) {
        if (str_contains($n, $key)) return $icon;
    }
    return 'fa-screwdriver-wrench';
}
?>

<div class="page">
    <a href="dashboard.php" class="btn btn-outline-secondary btn-sm mb-3">
        <i class="fas fa-arrow-left me-1"></i> Back to Dashboard
    </a>

    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success"><i class="fas fa-check-circle me-1"></i> <?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?></div>
    <?php endif; ?>
    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger"><i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?></div>
    <?php endif; ?>

    <?php if (!$client_verified): ?>
    <div class="post-job">
        <div class="pj-hero">
            <h2><i class="fas fa-user-shield me-2"></i>Verify Your Account First</h2>
            <p>Only verified clients can post jobs. This keeps workers safe from fake requests.</p>
        </div>
        <div class="pj-body">
            <?php if ($has_pending_docs): ?>
                <p class="mb-3"><i class="fas fa-hourglass-half me-1 text-warning"></i> Your ID has been submitted and is <strong>waiting for admin review</strong>. You can post jobs once it is approved. We'll notify you.</p>
                <a href="profile.php" class="btn btn-outline-secondary"><i class="fas fa-user me-1"></i> View My Profile</a>
            <?php else: ?>
                <p class="mb-3">Upload a valid government ID on your profile. An admin will review it, and you can post jobs once it is approved.</p>
                <a href="profile.php?open_verify=1" class="btn btn-success"><i class="fas fa-id-card me-1"></i> Upload My ID</a>
            <?php endif; ?>
        </div>
    </div>
    <?php else: ?>
    <div class="post-job">
        <div class="pj-hero">
            <h2><i class="fas fa-bullhorn me-2"></i>Post a New Job</h2>
            <p>Verified workers in your chosen category will be notified instantly.</p>
        </div>

        <form method="POST" id="postJobForm" class="pj-body">
            <?php if ($draft): ?>
            <div class="alert alert-info d-flex align-items-start gap-2 mb-4" role="status">
                <i class="fas fa-robot mt-1"></i>
                <div><strong>Filled in by the TrabaHanap Assistant.</strong> Review and edit the details, add your address and budget, then publish.</div>
            </div>
            <?php endif; ?>

            <!-- 1. What -->
            <div class="pj-section">
                <div class="pj-section-title"><span class="num">1</span> What do you need?</div>

                <div class="field">
                    <span class="label">Category <span class="req">*</span></span>
                    <div class="category-grid" role="radiogroup" aria-label="Category">
                        <?php foreach ($categories as $idx => $c): ?>
                            <div class="category-tile">
                                <input type="radio" name="category_id" id="cat_<?= (int)$c['id'] ?>" value="<?= (int)$c['id'] ?>" <?= ($draft_cat ? (int)$c['id'] === (int)$draft_cat : $idx === 0) ? 'checked' : '' ?> required>
                                <label for="cat_<?= (int)$c['id'] ?>">
                                    <i class="fas <?= categoryIcon($c['name']) ?>"></i>
                                    <span><?= htmlspecialchars($c['name']) ?></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="field">
                    <label for="title">Job Title <span class="req">*</span></label>
                    <div class="ico">
                        <i class="fas fa-heading"></i>
                        <input type="text" name="title" id="title" class="form-control" placeholder="e.g. Fix leaking kitchen sink" required maxlength="100" value="<?= $dv('title') ?>">
                    </div>
                </div>

                <div class="field mb-0">
                    <label for="description">Description <span class="req">*</span></label>
                    <textarea name="description" id="description" class="form-control" maxlength="2000" placeholder="Describe the work, materials, and any special requirements..." required><?= $dv('description') ?></textarea>
                    <div class="counter" id="descCounter">0 / 2000</div>
                </div>
            </div>

            <!-- 2. When & where -->
            <div class="pj-section">
                <div class="pj-section-title"><span class="num">2</span> When &amp; where?</div>
                <div class="field-row">
                    <div class="field">
                        <label for="preferred_date">Preferred Date <span class="req">*</span></label>
                        <div class="ico">
                            <i class="far fa-calendar-alt"></i>
                            <input type="date" name="preferred_date" id="preferred_date" class="form-control" min="<?= date('Y-m-d') ?>" required value="<?= $dv('date') ?>">
                        </div>
                    </div>
                    <div class="field">
                        <label for="preferred_time">Preferred Time <span class="req">*</span></label>
                        <div class="ico">
                            <i class="far fa-clock"></i>
                            <input type="time" name="preferred_time" id="preferred_time" class="form-control" required value="<?= $dv('time') ?>">
                        </div>
                    </div>
                    <div class="field">
                        <label for="estimated_days">Est. Days <span class="req">*</span></label>
                        <div class="ico">
                            <i class="fas fa-calendar-day"></i>
                            <input type="number" step="1" min="1" max="365" name="estimated_days" id="estimated_days" class="form-control" placeholder="e.g. 2" required value="<?= $dv('days') ?>">
                        </div>
                    </div>
                </div>
                <div class="field mb-0">
                    <label for="address">Service Address <span class="req">*</span></label>
                    <div class="ico">
                        <i class="fas fa-map-marker-alt"></i>
                        <input type="text" name="address" id="address" class="form-control" placeholder="House no., street, barangay, city" required value="<?= $draft ? htmlspecialchars((string)($me['address'] ?? '')) : '' ?>">
                    </div>
                </div>
            </div>

            <!-- 3. Workers & budget -->
            <div class="pj-section">
                <div class="pj-section-title"><span class="num">3</span> Workers &amp; budget</div>
                <div class="field-row" style="grid-template-columns: 1fr 1fr;">
                    <div class="field">
                        <label for="workersInput">Workers Needed <span class="req">*</span></label>
                        <div class="stepper">
                            <button type="button" data-step="-1" aria-label="Fewer workers">−</button>
                            <input type="number" name="required_workers" id="workersInput" class="form-control" min="1" max="50" value="<?= $dv('workers', 1) ?>" required>
                            <button type="button" data-step="1" aria-label="More workers">+</button>
                        </div>
                    </div>
                    <div class="field">
                        <label for="budgetInput">Total Budget <span class="req">*</span></label>
                        <div class="ico">
                            <span class="prefix">₱</span>
                            <input type="number" step="0.01" min="1" name="budget" id="budgetInput" class="form-control" placeholder="0.00" required>
                        </div>
                    </div>
                </div>

                <!-- Live summary -->
                <div class="summary" aria-live="polite">
                    <div><div class="s-lbl">Workers</div><div class="s-val" id="sumWorkers">1</div></div>
                    <div><div class="s-lbl">Total</div><div class="s-val">₱<span id="sumBudget">0.00</span></div></div>
                    <div><div class="s-lbl">Per worker</div><div class="s-val green">₱<span id="sumPerWorker">0.00</span></div></div>
                </div>
            </div>

            <!-- Actions -->
            <div class="actions">
                <a href="dashboard.php" class="btn-cancel"><i class="fas fa-times me-1"></i> Cancel</a>
                <button type="submit" class="btn-publish"><i class="fas fa-paper-plane me-1"></i> Publish Job</button>
            </div>
        </form>
    </div>
    <?php endif; ?>
</div>

<?php if ($client_verified): ?>
<script>
    const budgetInput  = document.getElementById('budgetInput');
    const workersInput = document.getElementById('workersInput');
    const peso = v => v.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function updateSummary() {
        const budget  = parseFloat(budgetInput.value) || 0;
        const workers = Math.max(1, parseInt(workersInput.value) || 1);
        document.getElementById('sumWorkers').textContent   = workers;
        document.getElementById('sumBudget').textContent    = peso(budget);
        document.getElementById('sumPerWorker').textContent = peso(budget / workers);
    }
    budgetInput.addEventListener('input', updateSummary);
    workersInput.addEventListener('input', updateSummary);
    updateSummary();

    // Workers − / + buttons
    document.querySelectorAll('.stepper button').forEach(b => b.addEventListener('click', () => {
        workersInput.value = Math.min(50, Math.max(1, (parseInt(workersInput.value) || 1) + Number(b.dataset.step)));
        updateSummary();
    }));

    // Description character counter
    const desc = document.getElementById('description');
    const descCounter = document.getElementById('descCounter');
    desc.addEventListener('input', () => { descCounter.textContent = desc.value.length + ' / 2000'; });
    descCounter.textContent = desc.value.length + ' / 2000';

    document.getElementById('postJobForm').addEventListener('submit', function (e) {
        if (!confirm('Publish this job? Verified workers will be notified instantly.')) {
            e.preventDefault();
        }
    });
</script>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
