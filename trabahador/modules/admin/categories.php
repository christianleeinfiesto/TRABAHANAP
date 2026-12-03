<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('admin');

$admin_id = $_SESSION['user_id'];

function logCategoryAction($pdo, $admin_id, $action, $details) {
    $pdo->prepare("INSERT INTO admin_logs (admin_id, action, details) VALUES (?, ?, ?)")->execute([$admin_id, $action, $details]);
}

/** Validate a category name/description. Returns an error message, or null when fine. */
function categoryError($pdo, $name, $desc, $except_id = 0) {
    if (mb_strlen($name) < 2 || mb_strlen($name) > 50) return 'The category name must be 2 to 50 characters.';
    if (mb_strlen($desc) > 500) return 'The description can be at most 500 characters.';
    $s = $pdo->prepare("SELECT COUNT(*) FROM service_categories WHERE LOWER(name) = LOWER(?) AND id <> ?");
    $s->execute([$name, (int)$except_id]);
    if ($s->fetchColumn()) return "A category named \"$name\" already exists.";
    return null;
}

// ---------- Add / Edit / Delete (POST, then redirect back) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $name = trim(preg_replace('/\s+/', ' ', (string)($_POST['name'] ?? '')));
    $desc = trim((string)($_POST['description'] ?? ''));
    $id   = (int)($_POST['id'] ?? 0);

    try {
        if ($action === 'add') {
            if ($err = categoryError($pdo, $name, $desc)) throw new RuntimeException($err);
            $pdo->prepare("INSERT INTO service_categories (name, description) VALUES (?, ?)")->execute([$name, $desc !== '' ? $desc : null]);
            logCategoryAction($pdo, $admin_id, 'add_category', "Added category \"$name\"");
            $_SESSION['success'] = "Category \"$name\" was added.";

        } elseif ($action === 'edit') {
            $old = $pdo->prepare("SELECT name FROM service_categories WHERE id = ?");
            $old->execute([$id]);
            $old_name = $old->fetchColumn();
            if ($old_name === false) throw new RuntimeException('That category no longer exists.');
            if ($err = categoryError($pdo, $name, $desc, $id)) throw new RuntimeException($err);
            $pdo->prepare("UPDATE service_categories SET name = ?, description = ? WHERE id = ?")->execute([$name, $desc !== '' ? $desc : null, $id]);
            logCategoryAction($pdo, $admin_id, 'edit_category', "Edited category #$id" . ($old_name !== $name ? " (\"$old_name\" → \"$name\")" : " \"$name\""));
            $_SESSION['success'] = "Category \"$name\" was updated.";

        } elseif ($action === 'delete') {
            $cat = $pdo->prepare("SELECT name FROM service_categories WHERE id = ?");
            $cat->execute([$id]);
            $cat_name = $cat->fetchColumn();
            if ($cat_name === false) throw new RuntimeException('That category no longer exists.');

            $jobs = $pdo->prepare("SELECT COUNT(*) FROM job_requests WHERE category_id = ?");
            $jobs->execute([$id]);
            $workers = $pdo->prepare("SELECT COUNT(*) FROM worker_profiles WHERE service_category_id = ?");
            $workers->execute([$id]);
            $in_use = (int)$jobs->fetchColumn() + (int)$workers->fetchColumn();
            $move_to = (int)($_POST['move_to'] ?? 0);

            $pdo->beginTransaction();
            if ($in_use) {
                // Jobs and worker profiles that use it must go to another category first
                $target = $pdo->prepare("SELECT name FROM service_categories WHERE id = ? AND id <> ?");
                $target->execute([$move_to, $id]);
                $target_name = $target->fetchColumn();
                if ($target_name === false) throw new RuntimeException("\"$cat_name\" is still used by jobs or workers. Choose a category to move them to.");
                $pdo->prepare("UPDATE job_requests SET category_id = ? WHERE category_id = ?")->execute([$move_to, $id]);
                $pdo->prepare("UPDATE worker_profiles SET service_category_id = ? WHERE service_category_id = ?")->execute([$move_to, $id]);
            }
            $pdo->prepare("DELETE FROM service_categories WHERE id = ?")->execute([$id]);
            logCategoryAction($pdo, $admin_id, 'delete_category', "Deleted category \"$cat_name\"" . ($in_use ? " (moved its jobs and workers to \"$target_name\")" : ''));
            $pdo->commit();
            $_SESSION['success'] = "Category \"$cat_name\" was deleted" . ($in_use ? " and its jobs and workers were moved to \"$target_name\"." : '.');
        }
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $_SESSION['error'] = $e instanceof RuntimeException ? $e->getMessage() : 'Something went wrong: ' . $e->getMessage();
        if ($action === 'add') $_SESSION['cat_form'] = ['name' => $name, 'description' => $desc];   // keep what was typed
    }
    header('Location: categories.php');
    exit;
}

// ---------- Data ----------
$categories = $pdo->query("
    SELECT c.*,
           (SELECT COUNT(*) FROM job_requests j WHERE j.category_id = c.id) AS jobs,
           (SELECT COUNT(*) FROM job_requests j WHERE j.category_id = c.id AND j.status = 'open') AS open_jobs,
           (SELECT COUNT(*) FROM worker_profiles w WHERE w.service_category_id = c.id) AS workers
    FROM service_categories c ORDER BY c.name
")->fetchAll(PDO::FETCH_ASSOC);

$total_jobs = array_sum(array_column($categories, 'jobs'));
$total_workers = array_sum(array_column($categories, 'workers'));
$form = $_SESSION['cat_form'] ?? ['name' => '', 'description' => ''];
unset($_SESSION['cat_form']);

$page_title = 'Categories';
$breadcrumb = 'Home / Categories';
$page_css = "
    .cat-layout { display: grid; grid-template-columns: 330px 1fr; gap: 20px; align-items: start; }
    @media (max-width: 992px) { .cat-layout { grid-template-columns: 1fr; } }
    .cat-panel { background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 6px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
    .cat-panel-head { padding: 16px 20px; border-bottom: 1px solid var(--th-border); display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
    .cat-panel-head h5 { margin: 0; font-size: 16px; font-weight: 700; }
    .cat-panel-head h5 i { color: #0f766e; margin-right: 8px; }
    .cat-panel-body { padding: 20px; }
    .add-panel { position: sticky; top: 20px; }
    .cat-panel .form-label { font-size: 13px; font-weight: 600; color: var(--th-text-2); }
    .cat-panel .form-control:focus { border-color: #0f766e; box-shadow: 0 0 0 0.2rem rgba(15, 118, 110,0.15); }
    .char-hint { font-size: 11.5px; color: var(--th-muted); }

    .cat-stats { display: flex; gap: 10px; flex-wrap: wrap; }
    .cat-stat { font-size: 12.5px; color: var(--th-text-2); background: var(--th-surface-2); border: 1px solid var(--th-border); border-radius: 4px; padding: 4px 10px; }
    .cat-stat b { color: #0f766e; }

    .cat-search { position: relative; max-width: 260px; width: 100%; }
    .cat-search i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--th-muted); font-size: 13px; }
    .cat-search input { padding-left: 34px; font-size: 14px; }

    .cat-list { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 14px; }
    .cat-card { border: 1px solid var(--th-border); border-left: 4px solid #0f766e; border-radius: 6px; padding: 16px; background: var(--th-surface); display: flex; flex-direction: column; gap: 10px; transition: box-shadow 0.2s ease, transform 0.2s ease; }
    .cat-card:hover { box-shadow: 0 6px 18px rgba(0,0,0,0.08); transform: translateY(-2px); }
    .cat-card .top { display: flex; align-items: center; gap: 12px; }
    .cat-icon { width: 40px; height: 40px; border-radius: 50%; background: rgba(15, 118, 110,0.14); color: #115e59; display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0; }
    html[data-bs-theme='dark'] .cat-icon { color: #2dd4bf; }
    .cat-card h6 { margin: 0; font-weight: 700; font-size: 15.5px; color: var(--th-text); word-break: break-word; }
    .cat-card .desc { font-size: 13px; color: var(--th-text-2); margin: 0; min-height: 20px; word-break: break-word; }
    .cat-card .desc.empty { color: var(--th-muted); font-style: italic; }
    .cat-card .counts { display: flex; gap: 8px; flex-wrap: wrap; }
    .cat-card .counts span { font-size: 12px; background: var(--th-surface-2); border-radius: 4px; padding: 3px 8px; color: var(--th-text-2); }
    .cat-card .counts i { color: #0f766e; margin-right: 4px; }
    .cat-card .actions { display: flex; gap: 8px; margin-top: auto; }
    .cat-card .actions .btn { flex: 1; }
    .cat-empty { text-align: center; padding: 40px 20px; color: var(--th-muted); }
    .cat-empty i { font-size: 34px; color: #0f766e; margin-bottom: 10px; display: block; }
    .move-note { font-size: 13px; background: rgba(201, 164, 106,0.12); border: 1px solid rgba(201, 164, 106,0.4); border-radius: 6px; padding: 10px 12px; color: var(--th-text); }
";

// One icon per known trade; anything else gets a tag
function categoryIcon($name) {
    $n = strtolower($name);
    foreach (['plumb' => 'fa-faucet-drip', 'electric' => 'fa-bolt', 'carpent' => 'fa-hammer', 'wood' => 'fa-hammer', 'paint' => 'fa-paint-roller',
              'clean' => 'fa-broom', 'construct' => 'fa-hard-hat', 'garden' => 'fa-seedling', 'landscap' => 'fa-seedling', 'weld' => 'fa-fire',
              'roof' => 'fa-house-chimney', 'tile' => 'fa-border-all', 'mason' => 'fa-trowel-bricks', 'aircon' => 'fa-snowflake', 'mechanic' => 'fa-wrench',
              'appliance' => 'fa-plug', 'moving' => 'fa-truck', 'tech' => 'fa-laptop'] as $k => $icon) {
        if (str_contains($n, $k)) return $icon;
    }
    return 'fa-tag';
}

include 'header.php';
?>

<?php if (isset($_SESSION['success'])): ?>
    <div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>
<?php if (isset($_SESSION['error'])): ?>
    <div class="alert alert-danger alert-dismissible fade show"><i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<div class="cat-layout">
    <!-- ADD -->
    <div class="cat-panel add-panel">
        <div class="cat-panel-head"><h5><i class="fas fa-plus-circle"></i>Add Category</h5></div>
        <form method="POST" class="cat-panel-body">
            <input type="hidden" name="action" value="add">
            <div class="mb-3">
                <label class="form-label" for="addName">Name <span class="text-danger">*</span></label>
                <input type="text" class="form-control" id="addName" name="name" maxlength="50" minlength="2" required placeholder="e.g. Welding" value="<?= htmlspecialchars($form['name']) ?>">
            </div>
            <div class="mb-3">
                <label class="form-label" for="addDesc">Description <span class="char-hint">(optional)</span></label>
                <textarea class="form-control" id="addDesc" name="description" rows="3" maxlength="500" placeholder="What kind of work belongs here?"><?= htmlspecialchars($form['description']) ?></textarea>
            </div>
            <button type="submit" class="btn btn-success w-100"><i class="fas fa-plus me-2"></i>Add Category</button>
            <p class="char-hint mt-3 mb-0"><i class="fas fa-info-circle me-1"></i>New categories appear right away when clients post jobs and workers edit their profile.</p>
        </form>
    </div>

    <!-- LIST -->
    <div class="cat-panel">
        <div class="cat-panel-head">
            <h5><i class="fas fa-tags"></i>All Categories</h5>
            <div class="cat-stats">
                <span class="cat-stat"><b><?= count($categories) ?></b> categories</span>
                <span class="cat-stat"><b><?= $total_jobs ?></b> jobs</span>
                <span class="cat-stat"><b><?= $total_workers ?></b> workers</span>
            </div>
            <div class="cat-search">
                <i class="fas fa-search"></i>
                <input type="search" class="form-control form-control-sm" id="catSearch" placeholder="Search categories..." aria-label="Search categories">
            </div>
        </div>
        <div class="cat-panel-body">
            <?php if (!$categories): ?>
                <div class="cat-empty"><i class="fas fa-tags"></i>No categories yet. Add the first one on the left.</div>
            <?php else: ?>
                <div class="cat-list" id="catList">
                    <?php foreach ($categories as $c): ?>
                        <div class="cat-card" data-search="<?= htmlspecialchars(strtolower($c['name'] . ' ' . $c['description'])) ?>">
                            <div class="top">
                                <span class="cat-icon"><i class="fas <?= categoryIcon($c['name']) ?>"></i></span>
                                <h6><?= htmlspecialchars($c['name']) ?></h6>
                            </div>
                            <p class="desc <?= trim((string)$c['description']) === '' ? 'empty' : '' ?>"><?= trim((string)$c['description']) !== '' ? htmlspecialchars($c['description']) : 'No description' ?></p>
                            <div class="counts">
                                <span><i class="fas fa-briefcase"></i><?= (int)$c['jobs'] ?> <?= $c['jobs'] == 1 ? 'job' : 'jobs' ?> (<?= (int)$c['open_jobs'] ?> open)</span>
                                <span><i class="fas fa-user-gear"></i><?= (int)$c['workers'] ?> <?= $c['workers'] == 1 ? 'worker' : 'workers' ?></span>
                            </div>
                            <div class="actions">
                                <button type="button" class="btn btn-sm btn-outline-success" data-bs-toggle="modal" data-bs-target="#editModal"
                                        data-id="<?= (int)$c['id'] ?>" data-name="<?= htmlspecialchars($c['name']) ?>" data-desc="<?= htmlspecialchars((string)$c['description']) ?>">
                                    <i class="fas fa-pen me-1"></i> Edit
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteModal"
                                        data-id="<?= (int)$c['id'] ?>" data-name="<?= htmlspecialchars($c['name']) ?>" data-jobs="<?= (int)$c['jobs'] ?>" data-workers="<?= (int)$c['workers'] ?>">
                                    <i class="fas fa-trash me-1"></i> Delete
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="cat-empty d-none" id="catNoResults"><i class="fas fa-search"></i>No category matches your search.</div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- EDIT MODAL -->
<div class="modal fade" id="editModal" tabindex="-1" aria-labelledby="editTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editTitle"><i class="fas fa-pen text-success me-2"></i>Edit Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="action" value="edit">
                <input type="hidden" name="id" id="editId">
                <div class="mb-3">
                    <label class="form-label" for="editName">Name <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="name" id="editName" maxlength="50" minlength="2" required>
                </div>
                <div>
                    <label class="form-label" for="editDesc">Description <span class="char-hint">(optional)</span></label>
                    <textarea class="form-control" name="description" id="editDesc" rows="3" maxlength="500"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success"><i class="fas fa-save me-2"></i>Save Changes</button>
            </div>
        </form>
    </div>
</div>

<!-- DELETE MODAL -->
<div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="deleteTitle"><i class="fas fa-trash text-danger me-2"></i>Delete Category</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="action" value="delete">
                <input type="hidden" name="id" id="deleteId">
                <p class="mb-3">Delete <strong id="deleteName"></strong>? This cannot be undone.</p>
                <div id="moveBox">
                    <div class="move-note mb-3"><i class="fas fa-exclamation-triangle text-warning me-1"></i>This category is used by <strong id="deleteUsage"></strong>. Choose where to move them before deleting.</div>
                    <label class="form-label" for="moveTo">Move them to</label>
                    <select class="form-select" name="move_to" id="moveTo">
                        <option value="">Choose a category...</option>
                        <?php foreach ($categories as $c): ?>
                            <option value="<?= (int)$c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger"><i class="fas fa-trash me-2"></i>Delete</button>
            </div>
        </form>
    </div>
</div>

<?php
$page_js = <<<'JS'
<script>
    // Fill the Edit modal from the clicked card
    document.getElementById('editModal').addEventListener('show.bs.modal', function (e) {
        const b = e.relatedTarget;
        document.getElementById('editId').value = b.dataset.id;
        document.getElementById('editName').value = b.dataset.name;
        document.getElementById('editDesc').value = b.dataset.desc;
    });
    document.getElementById('editModal').addEventListener('shown.bs.modal', () => document.getElementById('editName').focus());

    // Fill the Delete modal; ask for a replacement category only when this one is in use
    document.getElementById('deleteModal').addEventListener('show.bs.modal', function (e) {
        const b = e.relatedTarget, jobs = +b.dataset.jobs, workers = +b.dataset.workers;
        document.getElementById('deleteId').value = b.dataset.id;
        document.getElementById('deleteName').textContent = b.dataset.name;
        const inUse = jobs + workers > 0;
        const parts = [];
        if (jobs) parts.push(jobs + (jobs === 1 ? ' job' : ' jobs'));
        if (workers) parts.push(workers + (workers === 1 ? ' worker' : ' workers'));
        document.getElementById('deleteUsage').textContent = parts.join(' and ');
        document.getElementById('moveBox').style.display = inUse ? '' : 'none';
        const select = document.getElementById('moveTo');
        select.required = inUse;
        select.value = '';
        for (const opt of select.options) opt.hidden = opt.disabled = opt.value === b.dataset.id;
    });

    // Search
    const search = document.getElementById('catSearch');
    if (search && document.getElementById('catList')) {
        search.addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            let shown = 0;
            document.querySelectorAll('#catList .cat-card').forEach(card => {
                const match = card.dataset.search.includes(q);
                card.style.display = match ? '' : 'none';
                if (match) shown++;
            });
            document.getElementById('catNoResults').classList.toggle('d-none', shown > 0);
        });
    }
</script>
JS;
include 'footer.php';
?>
