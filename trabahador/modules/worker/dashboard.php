<?php
session_start();
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/chatbot.php';
requireLogin();
requireRole('worker');

$worker_id = $_SESSION['user_id'];
$user = getUser($pdo, $worker_id);

// Handle applying to a job
if (isset($_GET['apply']) && is_numeric($_GET['apply'])) {
    $r = applyWorkerToJob($pdo, $worker_id, (int)$_GET['apply'], 'app');
    if ($r['ok']) {
        $_SESSION['success'] = "Application submitted successfully!";
    } else {
        $_SESSION['error'] = match ($r['code']) {
            'already' => "You have already applied to this job.",
            'closed'  => "This job is no longer accepting applications.",
            default   => "Job not found.",
        };
    }
    header("Location: dashboard.php");
    exit;
}

// Fetch available jobs
$sql = "
    SELECT j.*, c.name as category_name
    FROM job_requests j
    JOIN service_categories c ON j.category_id = c.id
    WHERE j.status = 'open'
    AND j.id NOT IN (SELECT job_id FROM job_matches WHERE worker_id = ?)
    AND j.id NOT IN (SELECT job_id FROM job_invites WHERE worker_id = ? AND status = 'declined')
    ORDER BY j.created_at DESC
";
$stmt = $pdo->prepare($sql);
$stmt->execute([$worker_id, $worker_id]);
$available_jobs = $stmt->fetchAll();

$current_ids = array_column($available_jobs, 'id');
if (!isset($_SESSION['last_job_ids'])) {
    $_SESSION['last_job_ids'] = $current_ids;
}

$all_categories = $pdo->query("SELECT * FROM service_categories ORDER BY name")->fetchAll();
?>
<!DOCTYPE html>
<html>
<head>
    <title>Worker Dashboard – TrabaHanap</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../../assets/css/style.css">
    <style>
        .job-card { background-color: var(--th-surface); border: 1px solid var(--th-border); transition: box-shadow 0.3s ease; }
        .job-card:hover { box-shadow: 0 8px 20px rgba(0,0,0,0.1); }
        .job-card.new-job { border: 2px solid #0f766e; }
        
        /* --- FIXED BUTTON BLINKING --- */
        .job-card .btn { 
            pointer-events: auto !important; 
            animation: none !important; 
            transition: none !important; 
            box-shadow: none !important; 
        }
        .job-card .btn-success { background-color: #0f766e !important; border-color: #0f766e !important; color: white !important; }
        .job-card .btn-success:hover { background-color: #115e59 !important; }
        .job-card .btn-outline-primary { background-color: transparent !important; border-color: #0d6efd !important; color: #0d6efd !important; }
        .job-card .btn-outline-primary:hover { background-color: #0d6efd !important; color: white !important; }

        .toast-container { position:fixed; top:84px; right:20px; z-index:9999; }
        .toast-notification { background:#0f766e; color:#fff; padding:15px 25px; border-radius: 8px; box-shadow:0 4px 12px rgba(0,0,0,0.2); animation:slideIn 0.5s ease; margin-bottom:10px; min-width:280px; }
        @keyframes slideIn { 0% { transform:translateX(100%); opacity:0; } 100% { transform:translateX(0); opacity:1; } }
        .toast-notification .close-btn { background:none; border:none; color:#fff; float:right; font-size:20px; cursor:pointer; margin-left:15px; }
        
        .live-indicator { display:inline-block; width:10px; height:10px; background:#0f766e; border-radius: 50%; margin-right:8px; animation:blink 1s infinite; }
        @keyframes blink { 0% { opacity:1; } 50% { opacity:0.3; } 100% { opacity:1; } }
        
        .job-count-badge { transition: all 0.3s ease; }
        .job-count-badge.updated { color:#0f766e; transform:scale(1.1); }
        
        .search-container { position:relative; max-width:300px; width:100%; }
        .search-container .form-control { padding-left:40px; border-radius: 6px; border:2px solid var(--th-border); font-size:14px; }
        .search-container .form-control:focus { border-color:#0f766e; box-shadow:0 0 0 0.2rem rgba(15, 118, 110,0.25); }
        .search-container .search-icon { position:absolute; left:15px; top:50%; transform:translateY(-50%); color:var(--th-muted); z-index:10; }
        .search-container .clear-btn { position:absolute; right:15px; top:50%; transform:translateY(-50%); color:var(--th-muted); cursor:pointer; z-index:10; display:none; }
        .search-container .clear-btn.visible { display:block; }
        .search-container .clear-btn:hover { color:#dc3545; }
        
        .filter-section { background:var(--th-surface-2); border-radius: 6px; padding:15px; margin:10px 0; }
        .filter-section .form-control, .filter-section .form-select { border-radius: 8px; border:2px solid var(--th-border); padding:8px 12px; font-size:14px; }
        .filter-section .form-control:focus, .filter-section .form-select:focus { border-color:#0f766e; box-shadow:0 0 0 0.2rem rgba(15, 118, 110,0.15); }
        .filter-section .filter-label { font-size:11px; font-weight:700; color:var(--th-muted); text-transform:uppercase; letter-spacing:0.5px; margin-bottom:4px; }
        .filter-toggle-btn { background:transparent; border:1px solid #0f766e; color:#0f766e; border-radius: 6px; padding:8px 20px; font-size:14px; transition:all 0.3s ease; min-width:120px; text-align:center; white-space:nowrap; }
        .filter-toggle-btn:hover { background:#0f766e; color:white; }
        .filter-toggle-btn.active { background:#0f766e; color:white; }
        
        .job-card-wrapper.hidden { display:none !important; }
        .no-results { display:none; text-align:center; padding:40px 20px; }
        .no-results.visible { display:block; }
        .search-stat { font-size:14px; color:var(--th-muted); }
        .filter-badge { background:#0f766e; color:white; padding:2px 10px; border-radius: 6px; font-size:11px; margin-left:5px; }
            </style>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=5"></script>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark bg-success sticky-top shadow-sm">
        <div class="container">
            <?= navProfileChip($user, 'profile.php') ?>            <ul class="navbar-nav me-auto">
                <li class="nav-item"><a class="nav-link active" href="dashboard.php">Dashboard</a></li>
                <li class="nav-item"><a class="nav-link" href="job_requests.php">My Applications</a></li>                <li class="nav-item"><a class="nav-link" href="../shared/notifications.php">Notifications <span class="badge bg-danger"><?= getUnreadNotifications($pdo, $worker_id) ?></span></a></li>
                <li class="nav-item"><a class="nav-link" href="../shared/messaging.php">Messages</a></li>
            </ul>
            <a class="navbar-brand ms-3 me-0" href="dashboard.php">🛠️ TrabaHanap</a>
        </div>
    </nav>

    <div class="container mt-4">
        <div id="toastContainer" class="toast-container"></div>

        <?php if(isset($_SESSION['success'])): ?>
            <div class="alert alert-success"><?= $_SESSION['success']; unset($_SESSION['success']); ?></div>
        <?php endif; ?>
        <?php if(isset($_SESSION['error'])): ?>
            <div class="alert alert-danger"><?= $_SESSION['error']; unset($_SESSION['error']); ?></div>
        <?php endif; ?>

        <?php
            // Job offers are texted only to verified workers who chose a service category
            $s = $pdo->prepare("SELECT service_category_id FROM worker_profiles WHERE user_id = ?");
            $s->execute([$worker_id]);
            $has_category = (bool)$s->fetchColumn();
        ?>
        <?php if (!$has_category): ?>
            <div class="alert alert-warning d-flex align-items-center justify-content-between flex-wrap gap-2">
                <span><i class="fas fa-sms me-1"></i> <strong>Choose your service category</strong> to receive job offers by SMS on <?= htmlspecialchars($user['phone'] ?? 'your number') ?>.</span>
                <a href="profile.php" class="btn btn-sm btn-warning">Set it in my profile</a>
            </div>
        <?php elseif (empty($user['is_verified'])): ?>
            <div class="alert alert-info"><i class="fas fa-id-card me-1"></i> Job offers are texted to verified workers only. Upload your ID on your <a href="profile.php">profile</a> to get verified.</div>
        <?php endif; ?>

        <div class="d-flex justify-content-between align-items-center flex-wrap">
            <h3>
                Worker Dashboard
                <small class="text-muted" style="font-size:14px;">
                    <span class="live-indicator"></span> Live
                </small>
            </h3>
            <span class="text-muted small" id="lastUpdateTime">Updating...</span>
        </div>

        <?php if(!$user['is_verified']): ?>
            <div class="alert alert-warning mt-3">
                ⚠️ Your account is not verified.
                <a href="profile.php?open_verify=1" class="alert-link fw-bold">Upload documents now</a>.
            </div>
        <?php endif; ?>

        <hr class="mt-4">

        <!-- Search & Filter Area -->
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <h4 class="mb-0">📌 Available Jobs For You</h4>
            <div class="d-flex gap-2 align-items-center flex-wrap">
                <div class="search-container">
                    <span class="search-icon"><i class="fas fa-search"></i></span>
                    <input type="text" id="searchInput" class="form-control" placeholder="Search jobs..." autocomplete="off">
                    <span class="clear-btn" id="clearSearch"><i class="fas fa-times-circle"></i></span>
                </div>
                <button class="filter-toggle-btn" id="filterToggleBtn">
                    <i class="fas fa-sliders-h me-1"></i> Filters
                    <span class="filter-badge" id="activeFilterCount" style="display:none;">0</span>
                </button>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-section" id="filterSection" style="display:none;">
            <div class="row g-3 align-items-end">
                <div class="col-md-3 col-sm-6">
                    <div class="filter-label"><i class="fas fa-tag me-1"></i> Category</div>
                    <select id="filterCategory" class="form-select">
                        <option value="all">All Categories</option>
                        <?php foreach($all_categories as $cat): ?>
                            <option value="<?= strtolower($cat['name']) ?>"><?= htmlspecialchars($cat['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 col-sm-6">
                    <div class="filter-label"><i class="fas fa-map-marker-alt me-1"></i> Location</div>
                    <input type="text" id="filterLocation" class="form-control" placeholder="City or address">
                </div>
                <div class="col-md-2 col-sm-6">
                    <div class="filter-label"><i class="fas fa-coins me-1"></i> Min Budget</div>
                    <input type="number" id="filterBudgetMin" class="form-control" placeholder="0" min="0">
                </div>
                <div class="col-md-2 col-sm-6">
                    <div class="filter-label"><i class="fas fa-coins me-1"></i> Max Budget</div>
                    <input type="number" id="filterBudgetMax" class="form-control" placeholder="Any" min="0">
                </div>
                <div class="col-md-2 col-sm-6">
                    <div class="filter-label"><i class="fas fa-sort me-1"></i> Sort By</div>
                    <select id="filterSort" class="form-select">
                        <option value="newest">Newest First</option>
                        <option value="oldest">Oldest First</option>
                        <option value="budget_high">Budget: High to Low</option>
                        <option value="budget_low">Budget: Low to High</option>
                    </select>
                </div>
            </div>
            <div class="d-flex justify-content-end mt-2">
                <button class="btn btn-sm btn-outline-secondary" id="clearFiltersBtn"><i class="fas fa-undo me-1"></i> Reset Filters</button>
            </div>
        </div>

        <!-- Search results count -->
        <div class="search-stat mb-2" id="searchStat"></div>

        <div id="jobsContainer">
            <?php if(count($available_jobs) == 0): ?>
                <div class="alert alert-info" id="noJobsMessage">No open jobs match your skills at the moment. Check back later!</div>
            <?php else: ?>
                <div class="row" id="jobsGrid">
                    <?php foreach($available_jobs as $job): ?>
                        <div class="col-md-6 mb-3 job-card-wrapper" 
                             data-title="<?= strtolower(htmlspecialchars($job['title'])) ?>"
                             data-category="<?= strtolower(htmlspecialchars($job['category_name'])) ?>"
                             data-location="<?= strtolower(htmlspecialchars($job['address'])) ?>"
                             data-budget="<?= $job['budget'] ?>"
                             data-id="<?= $job['id'] ?>"
                             data-created="<?= $job['created_at'] ?>">
                            <div class="card h-100 shadow-sm job-card <?= (strtotime($job['created_at']) > strtotime('-1 hour')) ? 'new-job' : '' ?>">
                                <?php if(strtotime($job['created_at']) > strtotime('-1 hour')): ?>
                                    <div class="card-header bg-success text-white py-1">
                                        <small>🆕 Newly Posted</small>
                                    </div>
                                <?php endif; ?>
                                <div class="card-body">
                                    <h5 class="card-title job-title"><?= htmlspecialchars($job['title']) ?></h5>
                                    <h6 class="card-subtitle mb-2 text-muted job-category"><?= htmlspecialchars($job['category_name']) ?></h6>
                                    <p class="card-text job-description"><?= htmlspecialchars(mb_strimwidth($job['description'], 0, 120, '...')) ?></p>
                                    <ul class="list-unstyled small">
                                        <li><strong>Budget:</strong> ₱<span class="job-budget"><?= number_format($job['budget'], 2) ?></span></li>
                                        <li><strong>Workers needed:</strong> <?= $job['required_workers'] ?></li>
                                        <li><strong>Location:</strong> <span class="job-location"><?= htmlspecialchars($job['address']) ?></span></li>
                                        <li><strong>Preferred date:</strong> <?= $job['preferred_date'] ? date('M d, Y', strtotime($job['preferred_date'])) : 'Flexible' ?></li>
                                        <li><small class="text-muted">Posted: <?= date('M d, Y h:i A', strtotime($job['created_at'])) ?></small></li>
                                    </ul>

                                    <!-- WORKING BUTTONS -->
                                    <a href="dashboard.php?apply=<?= $job['id'] ?>" class="btn btn-success btn-sm" onclick="return confirm('Apply to this job?')">Apply Now</a>
                                    <a href="view_job.php?id=<?= $job['id'] ?>" class="btn btn-outline-primary btn-sm">View Details</a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- No results message -->
        <div class="no-results" id="noResults">
            <i class="fas fa-search" style="font-size:48px; color:#ccc; margin-bottom:15px;"></i>
            <h5>No matching jobs found</h5>
            <p class="text-muted">Try adjusting your search terms or filters.</p>
        </div>
    </div>

    <!-- Assistant chat widget (includes/chatbot.php) -->
    <?php chatbotWidget($user); ?>

    <script>
        const searchInput = document.getElementById('searchInput');
        const clearBtn = document.getElementById('clearSearch');
        const filterToggleBtn = document.getElementById('filterToggleBtn');
        const filterSection = document.getElementById('filterSection');
        const filterCategory = document.getElementById('filterCategory');
        const filterLocation = document.getElementById('filterLocation');
        const filterBudgetMin = document.getElementById('filterBudgetMin');
        const filterBudgetMax = document.getElementById('filterBudgetMax');
        const filterSort = document.getElementById('filterSort');
        const clearFiltersBtn = document.getElementById('clearFiltersBtn');
        const searchStat = document.getElementById('searchStat');
        const noResults = document.getElementById('noResults');
        const jobsGrid = document.getElementById('jobsGrid');
        const noJobsMessage = document.getElementById('noJobsMessage');
        const activeFilterCount = document.getElementById('activeFilterCount');

        let jobWrappers = [];

        function refreshJobList() {
            jobWrappers = document.querySelectorAll('.job-card-wrapper');
        }

        function countActiveFilters() {
            let count = 0;
            if (filterCategory.value !== 'all') count++;
            if (filterLocation.value.trim() !== '') count++;
            if (filterBudgetMin.value !== '') count++;
            if (filterBudgetMax.value !== '') count++;
            if (filterSort.value !== 'newest') count++;
            if (searchInput.value.trim() !== '') count++;
            return count;
        }

        function updateFilterBadge() {
            const count = countActiveFilters();
            if (count > 0) {
                activeFilterCount.style.display = 'inline';
                activeFilterCount.textContent = count;
            } else {
                activeFilterCount.style.display = 'none';
            }
        }

        function filterAndSortJobs() {
            refreshJobList();
            const query = searchInput.value.toLowerCase().trim();
            const categoryFilter = filterCategory.value.toLowerCase();
            const locationFilter = filterLocation.value.toLowerCase().trim();
            const budgetMin = parseFloat(filterBudgetMin.value) || 0;
            const budgetMax = parseFloat(filterBudgetMax.value) || Infinity;
            const sortBy = filterSort.value;

            let visibleCount = 0;
            const visibleWrappers = [];

            jobWrappers.forEach(wrapper => {
                const title = wrapper.dataset.title || '';
                const category = wrapper.dataset.category || '';
                const location = wrapper.dataset.location || '';
                const budget = parseFloat(wrapper.dataset.budget) || 0;

                const textMatch = query === '' ||
                    title.includes(query) ||
                    category.includes(query) ||
                    location.includes(query) ||
                    budget.toString().includes(query);

                const categoryMatch = categoryFilter === 'all' || category === categoryFilter;
                const locationMatch = locationFilter === '' || location.includes(locationFilter);
                const budgetMatch = budget >= budgetMin && (budgetMax === Infinity || budget <= budgetMax);

                const isVisible = textMatch && categoryMatch && locationMatch && budgetMatch;

                if (isVisible) {
                    wrapper.classList.remove('hidden');
                    visibleCount++;
                    visibleWrappers.push(wrapper);
                } else {
                    wrapper.classList.add('hidden');
                }
            });

            if (visibleWrappers.length > 1) {
                const sorted = visibleWrappers.slice().sort((a, b) => {
                    const budgetA = parseFloat(a.dataset.budget) || 0;
                    const budgetB = parseFloat(b.dataset.budget) || 0;
                    const dateA = new Date(a.dataset.created);
                    const dateB = new Date(b.dataset.created);
                    switch (sortBy) {
                        case 'newest': return dateB - dateA;
                        case 'oldest': return dateA - dateB;
                        case 'budget_high': return budgetB - budgetA;
                        case 'budget_low': return budgetA - budgetB;
                        default: return 0;
                    }
                });
                // Only move cards when the order actually changed. Moving them on every
                // call was cancelling clicks/taps on "Apply Now" and "View Details".
                const orderChanged = sorted.some((el, i) => el !== visibleWrappers[i]);
                const grid = document.getElementById('jobsGrid');
                if (grid && orderChanged) {
                    sorted.forEach(el => grid.appendChild(el));
                }
            }

            const hasAnyFilter = query || categoryFilter !== 'all' || locationFilter || budgetMin > 0 || budgetMax < Infinity;
            if (visibleCount === 0 && hasAnyFilter) {
                noResults.classList.add('visible');
                if (noJobsMessage) noJobsMessage.style.display = 'none';
            } else {
                noResults.classList.remove('visible');
                if (noJobsMessage) noJobsMessage.style.display = 'block';
            }

            const total = jobWrappers.length;
            if (hasAnyFilter) {
                searchStat.textContent = `Showing ${visibleCount} of ${total} job${total !== 1 ? 's' : ''}`;
                searchStat.style.display = 'block';
            } else {
                searchStat.textContent = '';
                searchStat.style.display = 'none';
            }
            updateFilterBadge();
        }

        searchInput.addEventListener('input', function() {
            if (this.value.length > 0) {
                clearBtn.classList.add('visible');
            } else {
                clearBtn.classList.remove('visible');
            }
            filterAndSortJobs();
        });

        clearBtn.addEventListener('click', function() {
            searchInput.value = '';
            clearBtn.classList.remove('visible');
            filterAndSortJobs();
            searchInput.focus();
        });

        filterToggleBtn.addEventListener('click', function() {
            if (filterSection.style.display === 'none') {
                filterSection.style.display = 'block';
                this.classList.add('active');
                this.innerHTML = '<i class="fas fa-times me-1"></i> Hide Filters';
            } else {
                filterSection.style.display = 'none';
                this.classList.remove('active');
                this.innerHTML = '<i class="fas fa-sliders-h me-1"></i> Filters';
            }
        });

        filterCategory.addEventListener('change', filterAndSortJobs);
        filterLocation.addEventListener('input', filterAndSortJobs);
        filterBudgetMin.addEventListener('input', filterAndSortJobs);
        filterBudgetMax.addEventListener('input', filterAndSortJobs);
        filterSort.addEventListener('change', filterAndSortJobs);

        clearFiltersBtn.addEventListener('click', function() {
            filterCategory.value = 'all';
            filterLocation.value = '';
            filterBudgetMin.value = '';
            filterBudgetMax.value = '';
            filterSort.value = 'newest';
            searchInput.value = '';
            clearBtn.classList.remove('visible');
            filterAndSortJobs();
            searchInput.focus();
        });

        setTimeout(filterAndSortJobs, 300);

        // Live updates
        let jobIdSet = new Set(<?= json_encode($current_ids) ?>);

        function updateDashboard() {
            fetch('check_new_jobs.php')
                .then(response => response.json())
                .then(data => {
                    if (data.new_jobs > 0 && data.new_job_ids) {
                        data.new_job_ids.forEach(jobId => {
                            if (!jobIdSet.has(jobId)) {
                                jobIdSet.add(jobId);
                                fetch('get_job_card.php?id=' + jobId)
                                    .then(res => res.text())
                                    .then(html => {
                                        const noMsg = document.getElementById('noJobsMessage');
                                        if (noMsg) noMsg.remove();
                                        let grid = document.getElementById('jobsGrid');
                                        if (!grid) {
                                            const container = document.getElementById('jobsContainer');
                                            const newGrid = document.createElement('div');
                                            newGrid.className = 'row';
                                            newGrid.id = 'jobsGrid';
                                            container.innerHTML = '';
                                            container.appendChild(newGrid);
                                            grid = newGrid;
                                        }
                                        const temp = document.createElement('div');
                                        temp.innerHTML = html;
                                        const card = temp.firstElementChild;
                                        if (card) {
                                            card.classList.add('new-job');
                                            grid.insertBefore(card, grid.firstChild);
                                            showToast('New Job Available!', data.new_jobs + ' new job(s) have been posted.');
                                            document.getElementById('lastUpdateTime').textContent = 'Updated: ' + new Date().toLocaleTimeString();
                                            setTimeout(filterAndSortJobs, 100);
                                        }
                                    });
                            }
                        });
                    }
                    if (data.unread_notifications !== undefined) {
                        const badge = document.querySelector('.badge.bg-danger');
                        if (badge) {
                            badge.textContent = data.unread_notifications;
                            if (data.unread_notifications > 0) {
                                badge.style.display = 'inline';
                            } else {
                                badge.style.display = 'none';
                            }
                        }
                    }
                    document.getElementById('lastUpdateTime').textContent = 'Updated: ' + new Date().toLocaleTimeString();
                })
                .catch(err => console.log('Error:', err));
        }

        function showToast(title, message) {
            const container = document.getElementById('toastContainer');
            const toast = document.createElement('div');
            toast.className = 'toast-notification';
            toast.innerHTML = `
                <button class="close-btn" onclick="this.parentElement.remove()">×</button>
                <strong>${title}</strong><br>${message}
            `;
            container.appendChild(toast);
            setTimeout(() => {
                if (toast.parentElement) {
                    toast.style.opacity = '0';
                    toast.style.transition = 'opacity 0.5s';
                    setTimeout(() => toast.remove(), 500);
                }
            }, 5000);
        }

        setInterval(updateDashboard, 5000);
        setTimeout(updateDashboard, 500);

        if (Notification.permission === 'default') Notification.requestPermission();
        // New cards call filterAndSortJobs() themselves when inserted (see updateDashboard),
        // so no MutationObserver is needed – it caused an endless re-sort loop.
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>