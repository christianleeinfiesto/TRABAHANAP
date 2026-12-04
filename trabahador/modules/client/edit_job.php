<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('client');

$uid    = $_SESSION['user_id'];
$user   = getUser($pdo, $uid);
$job_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Fetch job details – must belong to this client and be open
$stmt = $pdo->prepare("
    SELECT j.*, c.name AS category_name
    FROM job_requests j
    JOIN service_categories c ON j.category_id = c.id
    WHERE j.id = ? AND j.client_id = ?
");
$stmt->execute([$job_id, $uid]);
$job = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$job) {
    $_SESSION['error'] = "Job not found.";
    header("Location: my_jobs.php");
    exit;
}
if ($job['status'] !== 'open') {
    $_SESSION['error'] = "Only open jobs can be edited.";
    header("Location: job_details.php?id=$job_id");
    exit;
}

// Fetch categories for dropdown
$categories = $pdo->query("SELECT * FROM service_categories ORDER BY name")->fetchAll();
$category_ids = array_map('intval', array_column($categories, 'id'));

// Applicant count (shown as a warning: they applied to the old version)
$stmt = $pdo->prepare("SELECT COUNT(*) FROM job_matches WHERE job_id = ? AND status <> 'declined'");
$stmt->execute([$job_id]);
$applicant_count = (int)$stmt->fetchColumn();

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $category_id      = (int)$_POST['category_id'];
    $title            = trim($_POST['title']);
    $description      = trim($_POST['description']);
    $required_workers = (int)$_POST['required_workers'];
    $preferred_date   = $_POST['preferred_date'] ?: null;
    $preferred_time   = $_POST['preferred_time'] ?: null;
    $estimated_days  = (int)round((float)($_POST['estimated_days'] ?? 0));
    $estimated_days  = $estimated_days > 0 ? min($estimated_days, 365) : null;
    $address          = trim($_POST['address']);
    $budget           = (float)$_POST['budget'];

    // Keep what was typed if validation fails
    $job = array_merge($job, compact('category_id', 'title', 'description', 'required_workers',
        'preferred_date', 'preferred_time', 'estimated_days', 'address', 'budget'));

    if ($title === '' || $description === '' || $address === '' || $budget <= 0) {
        $error = "Please fill in all required fields correctly.";
    } elseif (!$preferred_date || !$preferred_time || !$estimated_days) {
        $error = "Please fill in the preferred date, preferred time and estimated days.";
    } elseif (!in_array($category_id, $category_ids, true)) {
        $error = "Please choose a valid category.";
    } elseif ($required_workers < 1) {
        $error = "At least 1 worker is required.";
    } elseif (mb_strlen($title) > 100) {
        $error = "The title can be at most 100 characters.";
    } else {
        $update = $pdo->prepare("
            UPDATE job_requests
            SET category_id = ?, title = ?, description = ?, required_workers = ?,
                preferred_date = ?, preferred_time = ?, estimated_days = ?,
                address = ?, budget = ?
            WHERE id = ? AND client_id = ? AND status = 'open'
        ");
        $updated = $update->execute([
            $category_id, $title, $description, $required_workers,
            $preferred_date, $preferred_time, $estimated_days,
            $address, $budget, $job_id, $uid
        ]);
        if ($updated) {
            $_SESSION['success'] = "Job updated successfully!";
            header("Location: job_details.php?id=$job_id");
            exit;
        } else {
            $error = "Failed to update job. Please try again.";
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Edit Job – TrabaHanap</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root { --brand: #0f766e; --brand-dark: #115e59; }
        body { background: var(--th-bg); }
        .page { max-width: 1060px; }

        .ej-head {
            position: relative;
            overflow: hidden;
            border-radius: 6px;
            padding: 22px 26px;
            color: #fff;
            background: linear-gradient(135deg, #115e59 0%, #0f766e 60%, #2dd4bf 100%);
            box-shadow: 0 10px 28px rgba(15, 118, 110, 0.22);
            margin-bottom: 18px;
        }
        .ej-head::after {
            content: "\f303";
            font-family: "Font Awesome 6 Free";
            font-weight: 900;
            position: absolute;
            right: 10px; top: -30px;
            font-size: 150px;
            color: rgba(255, 255, 255, 0.08);
            transform: rotate(-12deg);
            pointer-events: none;
        }
        .ej-head h3 { font-weight: 800; margin: 0; position: relative; }
        .ej-head p { margin: 4px 0 0; opacity: 0.9; position: relative; }

        .layout { display: grid; grid-template-columns: 1fr 300px; gap: 18px; align-items: start; }
        @media (max-width: 900px) { .layout { grid-template-columns: 1fr; } .preview-col { order: -1; } }

        .section {
            background: var(--th-surface);
            border: 1px solid var(--th-border);
            border-radius: 6px;
            padding: 20px;
            margin-bottom: 14px;
        }
        .section-title { display: flex; align-items: center; gap: 10px; font-weight: 700; margin-bottom: 14px; color: var(--th-text); }
        .section-title .num {
            width: 26px; height: 26px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 12px; font-weight: 800;
            background: rgba(15, 118, 110,0.14); color: var(--brand);
        }
        .form-label { font-size: 13px; font-weight: 600; color: var(--th-text-2); margin-bottom: 5px; }
        .form-label .req { color: #e74a3b; }
        .input-group-text { background: var(--th-surface-2); color: var(--brand); border-color: var(--th-border); min-width: 42px; justify-content: center; }
        .form-control, .form-select { border-color: var(--th-border); }
        .form-control:focus, .form-select:focus { border-color: var(--brand); box-shadow: 0 0 0 0.2rem rgba(15, 118, 110,0.15); }
        .counter { font-size: 11.5px; color: var(--th-muted); text-align: right; margin-top: 4px; }
        .counter.warn { color: #e74a3b; }

        .stepper { display: flex; align-items: stretch; }
        .stepper button {
            width: 40px; border: 1px solid var(--th-border); background: var(--th-surface-2); color: var(--th-text-2); font-weight: 700;
        }
        .stepper button:first-child { border-radius: 8px 0 0 8px; }
        .stepper button:last-child { border-radius: 0 8px 8px 0; }
        .stepper button:hover { color: var(--brand); }
        .stepper input { border-radius: 0; text-align: center; border-left: 0; border-right: 0; }

        /* Live preview */
        .preview-col { position: sticky; top: 20px; }
        .pv-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: var(--th-muted); margin-bottom: 8px; }
        .pv-card {
            background: var(--th-surface);
            border: 1px solid var(--th-border);
            border-top: 3px solid #2dd4bf;
            border-radius: 6px;
            padding: 16px;
            box-shadow: 0 6px 18px rgba(0,0,0,0.06);
        }
        .pv-cat { font-size: 10.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; color: var(--th-muted); }
        .pv-title { font-weight: 700; font-size: 15px; color: var(--th-text); margin: 3px 0 8px; word-break: break-word; }
        .pv-desc { font-size: 12.5px; color: var(--th-text-2); display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; margin-bottom: 10px; }
        .pv-meta { display: flex; flex-wrap: wrap; gap: 6px 12px; font-size: 12px; color: var(--th-muted); padding-top: 10px; border-top: 1px dashed var(--th-border); }
        .pv-meta i { color: var(--brand); margin-right: 3px; }
        .pv-note { font-size: 12px; color: var(--th-muted); margin-top: 10px; }

        .notice {
            display: flex; gap: 10px; align-items: flex-start;
            padding: 12px 14px; border-radius: 6px; margin-top: 14px;
            background: rgba(246,194,62,0.14); color: var(--th-text-2); font-size: 12.5px;
        }
        .notice i { color: #d69e00; margin-top: 2px; }

        .actions {
            position: sticky; bottom: 16px; z-index: 5;
            display: flex; justify-content: flex-end; gap: 10px; flex-wrap: wrap;
            padding: 12px 16px; border-radius: 6px;
            background: var(--th-surface); border: 1px solid var(--th-border);
            box-shadow: 0 8px 24px rgba(0,0,0,0.08);
        }
        .actions .btn { border-radius: 6px; font-weight: 700; padding: 9px 22px; }
        .btn-save { background: var(--brand); border-color: var(--brand); color: #fff; }
        .btn-save:hover { background: var(--brand-dark); border-color: var(--brand-dark); color: #fff; }
        .dirty-dot { display: none; width: 8px; height: 8px; border-radius: 50%; background: #f6c23e; margin-right: auto; align-self: center; }
        .actions.dirty .dirty-dot { display: inline-block; }
        .dirty-text { display: none; font-size: 12.5px; color: var(--th-muted); align-self: center; margin-right: auto; margin-left: -4px; }
        .actions.dirty .dirty-text { display: inline; }
    </style>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=5"></script>
</head>
<body>
    <div class="container page mt-3 mb-5">
        <a href="job_details.php?id=<?= $job_id ?>" class="btn btn-outline-secondary btn-sm mb-3">
            <i class="fas fa-arrow-left me-1"></i> Back to Job
        </a>

        <div class="ej-head">
            <h3><i class="fas fa-pen-to-square me-2"></i>Edit Job</h3>
            <p>Update the details below. Changes are saved only when you press <strong>Save Changes</strong>.</p>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-danger"><i class="fas fa-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="POST" id="editForm">
            <div class="layout">
                <div>
                    <!-- 1. Basics -->
                    <div class="section">
                        <div class="section-title"><span class="num">1</span> What do you need?</div>
                        <div class="row g-3">
                            <div class="col-md-5">
                                <label class="form-label" for="category_id">Category <span class="req">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-tag"></i></span>
                                    <select name="category_id" id="category_id" class="form-select" required>
                                        <?php foreach ($categories as $c): ?>
                                            <option value="<?= (int)$c['id'] ?>" <?= $c['id'] == $job['category_id'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($c['name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-7">
                                <label class="form-label" for="title">Job Title <span class="req">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-heading"></i></span>
                                    <input type="text" name="title" id="title" class="form-control" maxlength="100" value="<?= htmlspecialchars($job['title']) ?>" required>
                                </div>
                                <div class="counter" data-for="title"></div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="description">Description <span class="req">*</span></label>
                                <textarea name="description" id="description" class="form-control" rows="5" maxlength="2000" required
                                    placeholder="Describe the work, tools needed, and anything the worker should know."><?= htmlspecialchars($job['description']) ?></textarea>
                                <div class="counter" data-for="description"></div>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Workers & schedule -->
                    <div class="section">
                        <div class="section-title"><span class="num">2</span> Workers &amp; schedule</div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="required_workers">Workers Needed <span class="req">*</span></label>
                                <div class="stepper">
                                    <button type="button" data-step="-1" aria-label="Fewer workers">−</button>
                                    <input type="number" name="required_workers" id="required_workers" class="form-control" min="1" max="50" value="<?= (int)$job['required_workers'] ?>" required>
                                    <button type="button" data-step="1" aria-label="More workers">+</button>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="estimated_days">Estimated Days <span class="req">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-calendar-day"></i></span>
                                    <input type="number" step="1" min="1" max="365" name="estimated_days" id="estimated_days" class="form-control" placeholder="e.g. 2" required value="<?= $job['estimated_days'] ? max(1, (int)round((float)$job['estimated_days'])) : '' ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="preferred_date">Preferred Date <span class="req">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="far fa-calendar-alt"></i></span>
                                    <input type="date" name="preferred_date" id="preferred_date" class="form-control" required value="<?= htmlspecialchars((string)$job['preferred_date']) ?>">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label" for="preferred_time">Preferred Time <span class="req">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="far fa-clock"></i></span>
                                    <input type="time" name="preferred_time" id="preferred_time" class="form-control" required value="<?= htmlspecialchars(substr((string)$job['preferred_time'], 0, 5)) ?>">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- 3. Location & budget -->
                    <div class="section">
                        <div class="section-title"><span class="num">3</span> Location &amp; budget</div>
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label" for="address">Service Address <span class="req">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text"><i class="fas fa-map-marker-alt"></i></span>
                                    <input type="text" name="address" id="address" class="form-control" value="<?= htmlspecialchars($job['address']) ?>" required>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="budget">Budget <span class="req">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text fw-bold">₱</span>
                                    <input type="number" step="0.01" min="1" name="budget" id="budget" class="form-control" value="<?= htmlspecialchars((string)$job['budget']) ?>" required>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="actions" id="actions">
                        <span class="dirty-dot"></span><span class="dirty-text">Unsaved changes</span>
                        <a href="job_details.php?id=<?= $job_id ?>" class="btn btn-outline-secondary">Cancel</a>
                        <button type="submit" class="btn btn-save"><i class="fas fa-save me-1"></i> Save Changes</button>
                    </div>
                </div>

                <!-- Live preview -->
                <aside class="preview-col">
                    <div class="pv-label"><i class="fas fa-eye me-1"></i> How workers will see it</div>
                    <div class="pv-card">
                        <div class="pv-cat" id="pvCat"></div>
                        <div class="pv-title" id="pvTitle"></div>
                        <div class="pv-desc" id="pvDesc"></div>
                        <div class="pv-meta">
                            <span><i class="fas fa-coins"></i><span id="pvBudget"></span></span>
                            <span><i class="fas fa-users"></i><span id="pvWorkers"></span></span>
                            <span id="pvDateWrap"><i class="far fa-calendar-alt"></i><span id="pvDate"></span></span>
                        </div>
                    </div>
                    <?php if ($applicant_count > 0): ?>
                        <div class="notice">
                            <i class="fas fa-exclamation-triangle"></i>
                            <div><strong><?= $applicant_count ?> worker<?= $applicant_count != 1 ? 's have' : ' has' ?> already applied.</strong> Big changes (budget, date, address) may affect their availability.</div>
                        </div>
                    <?php endif; ?>
                </aside>
            </div>
        </form>
    </div>

    <script>
        const $ = id => document.getElementById(id);
        const form = $('editForm');

        // Character counters
        document.querySelectorAll('.counter').forEach(c => {
            const input = $(c.dataset.for);
            const update = () => {
                const max = +input.maxLength, len = input.value.length;
                c.textContent = len + ' / ' + max;
                c.classList.toggle('warn', len > max * 0.9);
            };
            input.addEventListener('input', update); update();
        });

        // Workers stepper
        document.querySelectorAll('.stepper button').forEach(b => b.addEventListener('click', () => {
            const input = $('required_workers');
            input.value = Math.min(50, Math.max(1, (parseInt(input.value) || 1) + (+b.dataset.step)));
            input.dispatchEvent(new Event('input', { bubbles: true }));
        }));

        // Live preview
        const peso = v => '₱' + (parseFloat(v) || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        function renderPreview() {
            const cat = $('category_id');
            $('pvCat').textContent = cat.options[cat.selectedIndex]?.text.trim() || '';
            $('pvTitle').textContent = $('title').value.trim() || 'Untitled Job';
            $('pvDesc').textContent = $('description').value.trim() || 'No description yet.';
            $('pvBudget').textContent = peso($('budget').value);
            const n = parseInt($('required_workers').value) || 1;
            $('pvWorkers').textContent = n + ' worker' + (n !== 1 ? 's' : '');
            const d = $('preferred_date').value;
            $('pvDateWrap').style.display = d ? '' : 'none';
            if (d) $('pvDate').textContent = new Date(d + 'T00:00').toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
        }
        form.addEventListener('input', renderPreview);
        form.addEventListener('change', renderPreview);
        renderPreview();

        // Unsaved-changes indicator + leave warning
        const initial = new URLSearchParams(new FormData(form)).toString();
        let submitting = false;
        const isDirty = () => new URLSearchParams(new FormData(form)).toString() !== initial;
        form.addEventListener('input', () => $('actions').classList.toggle('dirty', isDirty()));
        form.addEventListener('change', () => $('actions').classList.toggle('dirty', isDirty()));
        form.addEventListener('submit', () => { submitting = true; });
        window.addEventListener('beforeunload', e => { if (!submitting && isDirty()) { e.preventDefault(); e.returnValue = ''; } });
    </script>
</body>
</html>
