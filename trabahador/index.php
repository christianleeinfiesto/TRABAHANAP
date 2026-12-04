<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once 'includes/config.php';

// Fetch all open jobs
$stmt = $pdo->prepare("
    SELECT j.*, c.name as category_name, u.full_name as client_name
    FROM job_requests j
    JOIN service_categories c ON j.category_id = c.id
    JOIN users u ON j.client_id = u.id
    WHERE j.status = 'open'
    ORDER BY j.created_at DESC
");
$stmt->execute();
$jobs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get all categories (filter dropdown + "Our Services"), with open-job counts
$all_categories = $pdo->query("
    SELECT c.*, (SELECT COUNT(*) FROM job_requests j WHERE j.category_id = c.id AND j.status = 'open') AS open_jobs
    FROM service_categories c ORDER BY c.name
")->fetchAll();

// Real numbers for the "About" section
$stat_workers   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'worker' AND is_verified = 1")->fetchColumn();
$stat_clients   = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role = 'client'")->fetchColumn();
$stat_completed = (int)$pdo->query("SELECT COUNT(*) FROM job_requests WHERE status = 'completed'")->fetchColumn();

$logged_in = isset($_SESSION['user_id']);

function landingCategoryIcon($name) {
    $n = strtolower($name);
    $map = ['plumb' => 'fa-faucet-drip', 'electr' => 'fa-bolt', 'carpent' => 'fa-hammer', 'paint' => 'fa-paint-roller',
            'clean' => 'fa-broom', 'construct' => 'fa-helmet-safety', 'garden' => 'fa-seedling', 'appliance' => 'fa-plug'];
    foreach ($map as $k => $icon) if (str_contains($n, $k)) return $icon;
    return 'fa-screwdriver-wrench';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TrabaHanap – Find Home Services</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        html { scroll-behavior: smooth; }
        body { background: var(--th-bg); }
        section { scroll-margin-top: 70px; }

        /* ---------- Header bar ---------- */
        .site-header { position: sticky; top: 0; z-index: 1030; background: #fff; border-bottom: 1px solid var(--th-border); box-shadow: 0 2px 10px rgba(0,0,0,0.04); }
        html[data-bs-theme="dark"] .site-header { background: var(--th-surface); }
        .site-header .inner { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 10px 0; }
        .logo { display: inline-flex; align-items: center; gap: 8px; text-decoration: none; font-family: var(--font-head); font-weight: 800; font-size: 1.25rem; color: var(--brand-dark); text-transform: uppercase; letter-spacing: 0.5px; }
        .logo .tag { background: var(--accent); color: #fff; font-size: 0.6rem; padding: 2px 6px; border-radius: 2px; letter-spacing: 0.8px; }
        html[data-bs-theme="dark"] .logo { color: var(--brand-light); }
        .main-nav { display: flex; gap: 2px; flex-wrap: wrap; }
        .main-nav a { font-family: var(--font-head); font-size: 0.7rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px; color: #4f5b58; text-decoration: none; padding: 8px 10px; border-bottom: 2px solid transparent; }
        .main-nav a:hover { color: var(--brand-dark); border-bottom-color: var(--accent); }
        html[data-bs-theme="dark"] .main-nav a { color: var(--th-text-2); }
        .header-actions { display: flex; gap: 8px; }
        @media (max-width: 991px) { .main-nav { display: none; } }

        /* ---------- Hero ---------- */
        .hero {
            position: relative; overflow: hidden; color: #fff; text-align: center;
            padding: 90px 0 80px;
            background:
                linear-gradient(120deg, rgba(17, 94, 89,0.94), rgba(15, 118, 110,0.92) 55%, rgba(45, 212, 191,0.92)),
                repeating-linear-gradient(45deg, rgba(255,255,255,0.05) 0 2px, transparent 2px 22px);
        }
        .hero::before, .hero::after { content: ""; position: absolute; border: 2px solid rgba(255,255,255,0.12); border-radius: 50%; }
        .hero::before { width: 420px; height: 420px; left: -140px; top: -160px; }
        .hero::after  { width: 300px; height: 300px; right: -90px; bottom: -150px; }
        .hero h1 { font-weight: 800; font-size: clamp(2rem, 5vw, 3.3rem); text-transform: uppercase; letter-spacing: 1px; margin: 0; position: relative; }
        .hero p { font-size: 1.05rem; max-width: 640px; margin: 14px auto 26px; opacity: 0.95; position: relative; }
        .hero .btns { position: relative; display: flex; gap: 10px; justify-content: center; flex-wrap: wrap; }
        .hero .btn-outline-light:hover { color: var(--brand-dark); }
        /* ---------- Sections & titles ---------- */
        .sec { padding: 64px 0; }
        .sec.white { background: var(--th-surface); }
        .sec.gray  { background: var(--th-surface-2); }
        .sec-title { text-align: center; margin-bottom: 40px; }
        .sec-title h2 { font-size: 1.6rem; font-weight: 800; text-transform: uppercase; margin: 0; color: var(--th-text); letter-spacing: 0.5px; }
        .sec-title h2 span { font-weight: 500; color: var(--th-muted); }
        .sec-title .bar { width: 50px; height: 3px; background: var(--brand); margin: 12px auto 0; }
        .sec-title p { color: var(--th-muted); max-width: 560px; margin: 12px auto 0; font-size: 0.95rem; }

        /* Circle outline icons (Advantages / Process) */
        .circle-ico { width: 78px; height: 78px; border-radius: 50%; border: 2px solid var(--brand); color: var(--brand-dark); display: flex; align-items: center; justify-content: center; font-size: 26px; margin: 0 auto 14px; background: var(--th-surface); transition: background 0.2s, color 0.2s; }
        html[data-bs-theme="dark"] .circle-ico { color: var(--brand-light); }
        .adv:hover .circle-ico, .step:hover .circle-ico { background: var(--brand); color: #fff; }
        .adv h6, .step h6 { font-family: var(--font-head); font-weight: 700; text-transform: uppercase; font-size: 0.78rem; letter-spacing: 0.6px; color: var(--th-text); }
        .adv p, .step p { font-size: 0.82rem; color: var(--th-muted); margin: 0; }

        /* About */
        .about-text h3 { font-weight: 800; text-transform: uppercase; font-size: 1.4rem; }
        .about-text h3 span { color: var(--brand); }
        .about-text p { color: var(--th-text-2); }
        .stat-box { background: var(--th-surface); border: 1px solid var(--th-border); border-top: 3px solid var(--brand); border-radius: 4px; padding: 20px; text-align: center; height: 100%; }
        .stat-box .n { font-family: var(--font-head); font-size: 2rem; font-weight: 800; color: var(--brand-dark); line-height: 1; }
        html[data-bs-theme="dark"] .stat-box .n { color: var(--brand-light); }
        .stat-box .l { font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; color: var(--th-muted); margin-top: 6px; }

        /* Services */
        .service { background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 4px; padding: 26px 18px; text-align: center; height: 100%; transition: transform 0.2s, box-shadow 0.2s, border-color 0.2s; cursor: pointer; }
        .service:hover { transform: translateY(-4px); box-shadow: 0 10px 24px rgba(0,0,0,0.08); border-color: var(--brand); }
        .service .s-ico { width: 56px; height: 56px; border-radius: 50%; background: var(--accent); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 22px; margin: 0 auto 14px; }
        .service h6 { font-family: var(--font-head); font-weight: 700; text-transform: uppercase; font-size: 0.85rem; letter-spacing: 0.5px; color: var(--th-text); }
        .service .count { font-size: 0.8rem; color: var(--th-muted); }
        .service .go { margin-top: 12px; font-family: var(--font-head); font-size: 0.68rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6px; color: var(--brand-dark); }

        /* Process */
        .process { position: relative; }
        .process::before { content: ""; position: absolute; left: 10%; right: 10%; top: 39px; height: 2px; background: repeating-linear-gradient(90deg, var(--brand) 0 8px, transparent 8px 14px); }
        .process .step { position: relative; }
        .process .step .num { position: absolute; top: -4px; left: calc(50% + 22px); width: 22px; height: 22px; border-radius: 50%; background: var(--accent); color: #fff; font-size: 0.7rem; font-weight: 800; display: flex; align-items: center; justify-content: center; font-family: var(--font-head); }
        @media (max-width: 767px) { .process::before { display: none; } }

        /* Jobs */
        .search-section { max-width: 700px; margin: 0 auto 20px auto; text-align: center; }
        .search-container { position: relative; width: 100%; }
        .search-container .form-control { padding-left: 40px; border: 2px solid var(--th-border); font-size: 14px; }
        .search-container .search-icon { position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: var(--th-muted); z-index: 10; }
        .search-container .clear-btn { position: absolute; right: 15px; top: 50%; transform: translateY(-50%); color: var(--th-muted); cursor: pointer; z-index: 10; display: none; }
        .search-container .clear-btn.visible { display: block; }
        .search-container .clear-btn:hover { color: #dc3545; }
        .filter-section { background: var(--th-surface); border: 1px solid var(--th-border); border-radius: 4px; padding: 15px; margin: 10px 0 20px; text-align: left; }
        .filter-section .filter-label { font-size: 11px; font-weight: 700; color: var(--th-muted); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px; }
        .filter-toggle-btn { background: transparent; border: 2px solid var(--brand); color: var(--brand-dark); border-radius: 4px; padding: 8px 18px; font-family: var(--font-head); font-size: 0.75rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; transition: all 0.2s ease; }
        .filter-toggle-btn:hover, .filter-toggle-btn.active { background: var(--brand); color: #fff; }
        .filter-badge { background: var(--accent); color: #fff; padding: 1px 7px; border-radius: 3px; font-size: 11px; margin-left: 5px; }

        .job-card { background: var(--th-surface); border: 1px solid var(--th-border); border-top: 3px solid var(--brand); border-radius: 4px; height: 100%; transition: box-shadow 0.2s ease, transform 0.2s ease; }
        .job-card:hover { box-shadow: 0 10px 26px rgba(0,0,0,0.08); transform: translateY(-2px); }
        .job-card .card-header { background: transparent; border-bottom: 1px solid var(--th-border); padding: 14px 18px; }
        .job-card .card-body { padding: 18px; }
        .job-card .card-title { font-weight: 700; font-size: 1.05rem; }
        .job-card .category-badge { background: var(--th-brand-soft); color: var(--brand-dark); padding: 3px 10px; border-radius: 3px; font-family: var(--font-head); font-size: 0.68rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.4px; }
        html[data-bs-theme="dark"] .job-card .category-badge { color: var(--brand-light); }
        .job-card .budget { font-family: var(--font-head); font-weight: 800; color: var(--brand-dark); font-size: 1.1rem; }
        html[data-bs-theme="dark"] .job-card .budget { color: var(--brand-light); }
        .job-card .meta li { color: var(--th-text-2); margin-bottom: 3px; }
        .job-card .meta i { color: var(--brand); width: 16px; }
        .job-card-wrapper.hidden { display: none !important; }
        .no-results { display: none; text-align: center; padding: 40px 20px; }
        .no-results.visible { display: block; }
        .search-stat { font-size: 14px; color: var(--th-muted); text-align: center; }

        /* CTA band */
        .cta { background: linear-gradient(120deg, #115e59, #0f766e); color: #fff; padding: 56px 0; text-align: center; }
        .cta h2 { font-weight: 800; text-transform: uppercase; letter-spacing: 1px; margin: 0 0 8px; }
        .cta p { opacity: 0.92; margin-bottom: 22px; }

        /* Footer */
        .site-footer { background: #12302d; color: rgba(255,255,255,0.78); padding: 46px 0 0; font-size: 0.88rem; }
        .site-footer h6 { color: #fff; font-family: var(--font-head); font-weight: 700; text-transform: uppercase; font-size: 0.78rem; letter-spacing: 0.8px; margin-bottom: 14px; }
        .site-footer a { color: rgba(255,255,255,0.78); text-decoration: none; }
        .site-footer a:hover { color: var(--accent); }
        .site-footer ul { list-style: none; padding: 0; margin: 0; }
        .site-footer li { margin-bottom: 6px; }
        .site-footer .logo { color: #fff; }
        .site-footer .bottom { border-top: 1px solid rgba(255,255,255,0.12); margin-top: 30px; padding: 14px 0; font-size: 0.8rem; text-align: center; }

        /* Modals (login) */
        .modal-content { border: none; box-shadow: 0 20px 60px rgba(0,0,0,0.15); }
        .modal-header { border-bottom: none; padding: 20px 30px 0; }
        .modal-header .modal-title { font-family: var(--font-head); font-weight: 800; text-transform: uppercase; letter-spacing: 0.5px; }
        .modal-body { padding: 20px 30px 30px; }
        .modal-footer { border-top: none; }
        .modal-body .form-control { border: 2px solid var(--th-border); padding: 12px 15px; }
        .modal-error, .modal-success { display: none; }
        .modal-switch-link { color: var(--brand-dark); font-weight: 700; cursor: pointer; text-decoration: none; }
        .modal-switch-link:hover { text-decoration: underline; }
        .modal-title i { margin-right: 8px; }

        @media (prefers-reduced-motion: reduce) {
            html { scroll-behavior: auto; }
            .service:hover, .job-card:hover { transform: none; }
        }
    </style>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=5"></script>
</head>
<body>

<!-- ============ HEADER ============ -->
<header class="site-header">
    <div class="container inner">
        <a href="#top" class="logo"><i class="fas fa-screwdriver-wrench"></i> TrabaHanap <span class="tag">HOME SERVICES</span></a>
        <nav class="main-nav" aria-label="Sections">
            <a href="#top">Home</a>
            <a href="#advantages">Advantages</a>
            <a href="#about">About</a>
            <a href="#services">Services</a>
            <a href="#process">Process</a>
            <a href="#jobs">Jobs</a>
        </nav>
        <div class="header-actions">
            <?php if ($logged_in): ?>
                <a href="modules/<?= htmlspecialchars($_SESSION['role']) ?>/dashboard.php" class="btn btn-success btn-sm"><i class="fas fa-gauge me-1"></i> Dashboard</a>
            <?php else: ?>
                <button class="btn btn-outline-success btn-sm" data-bs-toggle="modal" data-bs-target="#loginModal">Login</button>
                <a href="modules/auth/register.php" class="btn btn-accent btn-sm">Register</a>
            <?php endif; ?>
        </div>
    </div>
</header>

<?php if (isset($_GET['banned']) || isset($_GET['removed'])): ?>
    <div class="container mt-3">
        <div class="alert alert-danger mb-0" role="alert">
            <i class="fas fa-ban me-1"></i>
            <?= isset($_GET['banned'])
                ? 'Your account has been suspended by the TrabaHanap admin after reports from other users were confirmed.'
                : 'Your account no longer exists.' ?>
        </div>
    </div>
<?php endif; ?>

<!-- ============ HERO ============ -->
<section class="hero" id="top">
    <div class="container">
        <h1>Find Trusted Workers Near You</h1>
        <p>Post a job in minutes and get matched with verified plumbers, electricians, carpenters, painters and more — or find work that fits your skills.</p>
        <div class="btns">
            <a href="#jobs" class="btn btn-accent btn-lg px-4"><i class="fas fa-search me-2"></i> Browse Jobs</a>
            <?php if ($logged_in): ?>
                <a href="modules/<?= htmlspecialchars($_SESSION['role']) ?>/dashboard.php" class="btn btn-outline-light btn-lg px-4">Go to Dashboard</a>
            <?php else: ?>
                <button class="btn btn-outline-light btn-lg px-4" data-bs-toggle="modal" data-bs-target="#loginModal">Login</button>
            <?php endif; ?>
        </div>    </div>
</section>

<!-- ============ OUR ADVANTAGES ============ -->
<section class="sec white" id="advantages">
    <div class="container">
        <div class="sec-title">
            <h2><span>Our</span> Advantages</h2>
            <div class="bar"></div>
        </div>
        <div class="row g-4 justify-content-center text-center">
            <?php foreach ([
                ['fa-user-shield',  'Verified Workers', 'Workers upload IDs that our team reviews before verifying them.'],
                ['fa-bolt',         'Fast Matching',    'Workers in the right category are notified the moment you post.'],
                ['fa-star',         'Trust Scores',     'Ratings from real, completed jobs on both sides.'],
                ['fa-comments',     'In-App Chat',      'Message your worker or client without sharing your number.'],
                ['fa-lock',         'Verified Sign-up', 'Every new account confirms its mobile number with an SMS code.'],
            ] as [$icon, $title, $text]): ?>
                <div class="col-6 col-md-4 col-lg adv">
                    <div class="circle-ico"><i class="fas <?= $icon ?>"></i></div>
                    <h6><?= $title ?></h6>
                    <p><?= $text ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ============ ABOUT US ============ -->
<section class="sec gray" id="about">
    <div class="container">
        <div class="row g-4 align-items-center">
            <div class="col-lg-6 about-text">
                <div class="sec-title text-start mb-3">
                    <h2><span>About</span> Us</h2>
                    <div class="bar ms-0"></div>
                </div>
                <h3>Home services, <span>made simple</span></h3>
                <p>TrabaHanap connects households and businesses with skilled local workers. Clients post what they need, workers apply, and both sides rate each other when the work is done — so good work gets noticed.</p>
                <a href="#process" class="btn btn-accent mt-2">How it works</a>
            </div>
            <div class="col-lg-6">
                <div class="row g-3">
                    <div class="col-4"><div class="stat-box"><div class="n"><?= $stat_workers ?></div><div class="l">Verified workers</div></div></div>
                    <div class="col-4"><div class="stat-box"><div class="n"><?= $stat_clients ?></div><div class="l">Clients</div></div></div>
                    <div class="col-4"><div class="stat-box"><div class="n"><?= $stat_completed ?></div><div class="l">Jobs done</div></div></div>
                    <div class="col-12"><div class="stat-box"><div class="n"><?= count($jobs) ?></div><div class="l">Open jobs right now</div></div></div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ============ OUR SERVICES ============ -->
<section class="sec white" id="services">
    <div class="container">
        <div class="sec-title">
            <h2><span>Our</span> Services</h2>
            <div class="bar"></div>
            <p>Pick a service to see the open jobs in that category.</p>
        </div>
        <div class="row g-3 justify-content-center">
            <?php foreach ($all_categories as $cat): ?>
                <div class="col-6 col-md-4 col-lg-2">
                    <div class="service" role="button" tabindex="0" data-category="<?= htmlspecialchars(strtolower($cat['name'])) ?>">
                        <div class="s-ico"><i class="fas <?= landingCategoryIcon($cat['name']) ?>"></i></div>
                        <h6><?= htmlspecialchars($cat['name']) ?></h6>
                        <div class="count"><?= (int)$cat['open_jobs'] ?> open job<?= $cat['open_jobs'] != 1 ? 's' : '' ?></div>
                        <div class="go">View jobs <i class="fas fa-arrow-right ms-1"></i></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ============ OUR PROCESS ============ -->
<section class="sec gray" id="process">
    <div class="container">
        <div class="sec-title">
            <h2><span>Our</span> Process</h2>
            <div class="bar"></div>
        </div>
        <div class="row g-4 text-center process">
            <?php foreach ([
                ['fa-pen-to-square', 'Post a Job',   'Describe the work, schedule and budget.'],
                ['fa-bell',          'Get Matched',  'Workers in that category are notified.'],
                ['fa-handshake',     'Hire',         'Accept applicants and finalize the booking.'],
                ['fa-check-double',  'Work Done',    'Mark the job completed when it is finished.'],
                ['fa-star',          'Rate',         'Both sides rate each other.'],
            ] as $i => [$icon, $title, $text]): ?>
                <div class="col-6 col-md step">
                    <div class="circle-ico"><i class="fas <?= $icon ?>"></i></div>
                    <span class="num"><?= $i + 1 ?></span>
                    <h6><?= $title ?></h6>
                    <p><?= $text ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- ============ AVAILABLE JOBS ============ -->
<section class="sec white" id="jobs">
<div class="container">
    <div class="sec-title">
        <h2><span>Available</span> Jobs</h2>
        <div class="bar"></div>
    </div>

<!-- Centered Search & Filter Row -->
<div class="search-section">
    <div class="d-flex justify-content-center align-items-center gap-2 flex-wrap">
        <div class="search-container" style="max-width: 420px; flex: 1 1 280px;">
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

<!-- Filter Section (collapsible) -->
<div class="filter-section" id="filterSection" style="display:none;">
    <div class="row g-3 align-items-end">
        <div class="col-md-3 col-sm-6">
            <div class="filter-label"><i class="fas fa-tag me-1"></i> Category</div>
            <select id="filterCategory" class="form-select">
                <option value="all">All Categories</option>
                <?php foreach($all_categories as $cat): ?>
                    <option value="<?= htmlspecialchars(strtolower($cat['name'])) ?>"><?= htmlspecialchars($cat['name']) ?></option>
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

    <!-- Job Cards -->
    <div id="jobsContainer">
        <?php if (count($jobs) === 0): ?>
            <div class="alert alert-info" id="noJobsMessage">No open jobs at the moment. Check back later!</div>
        <?php else: ?>
            <div class="row" id="jobsGrid">
                <?php foreach ($jobs as $job): ?>
                    <div class="col-md-6 col-lg-4 mb-4 job-card-wrapper"
                         data-title="<?= strtolower(htmlspecialchars($job['title'])) ?>"
                         data-category="<?= strtolower(htmlspecialchars($job['category_name'])) ?>"
                         data-location="<?= strtolower(htmlspecialchars($job['address'])) ?>"
                         data-budget="<?= $job['budget'] ?>"
                         data-created="<?= $job['created_at'] ?>">
                        <div class="job-card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <span class="category-badge"><i class="fas <?= landingCategoryIcon($job['category_name']) ?> me-1"></i><?= htmlspecialchars($job['category_name']) ?></span>
                                <small class="text-muted">Posted <?= date('M d', strtotime($job['created_at'])) ?></small>
                            </div>
                            <div class="card-body">
                                <h5 class="card-title"><?= htmlspecialchars($job['title']) ?></h5>
                                <p class="card-text text-muted small"><?= htmlspecialchars(mb_strimwidth($job['description'], 0, 100, '…')) ?></p>
                                <div class="budget mb-2">₱<span class="job-budget"><?= number_format($job['budget'], 2) ?></span></div>
                                <ul class="list-unstyled small meta">
                                    <li><i class="fas fa-map-marker-alt"></i> <span class="job-location"><?= htmlspecialchars($job['address']) ?></span></li>
                                    <li><i class="fas fa-users"></i> <?= (int)$job['required_workers'] ?> worker<?= $job['required_workers'] > 1 ? 's' : '' ?> needed</li>
                                </ul>
                                <div class="d-flex gap-2 mt-3">
                                    <?php if ($logged_in): ?>
                                        <a href="modules/worker/view_job.php?id=<?= $job['id'] ?>" class="btn btn-outline-success btn-sm flex-grow-1" target="_blank">View Details</a>
                                        <a href="modules/worker/dashboard.php?apply=<?= $job['id'] ?>" class="btn btn-success btn-sm flex-grow-1" onclick="return confirm('Apply to this job?')">Apply Now</a>
                                    <?php else: ?>
                                        <a href="#" class="btn btn-outline-success btn-sm flex-grow-1" onclick="openLoginModal('modules/worker/view_job.php?id=<?= $job['id'] ?>')">View Details</a>
                                        <a href="#" class="btn btn-success btn-sm flex-grow-1" onclick="openLoginModal('modules/worker/dashboard.php?apply=<?= $job['id'] ?>')">Apply Now</a>
                                    <?php endif; ?>
                                </div>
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
</section>

<!-- ============ CALL TO ACTION ============ -->
<section class="cta">
    <div class="container">
        <h2>Start Your New Project</h2>
        <p>Need something fixed, built or cleaned? Post it today — or sign up to start earning from your skills.</p>
        <?php if ($logged_in): ?>
            <a href="modules/<?= htmlspecialchars($_SESSION['role']) ?>/dashboard.php" class="btn btn-accent btn-lg px-4">Go to Dashboard</a>
        <?php else: ?>
            <a href="modules/auth/register.php" class="btn btn-accent btn-lg px-4 me-2">Create an Account</a>
            <button class="btn btn-outline-light btn-lg px-4" data-bs-toggle="modal" data-bs-target="#loginModal">I have an account</button>
        <?php endif; ?>
    </div>
</section>

<!-- ============ FOOTER ============ -->
<footer class="site-footer">
    <div class="container">
        <div class="row g-4">
            <div class="col-md-5">
                <a href="#top" class="logo mb-2"><i class="fas fa-screwdriver-wrench"></i> TrabaHanap</a>
                <p class="mt-2 mb-0">Smart home-service matching: verified workers, honest ratings, and in-app messaging in one place.</p>
            </div>
            <div class="col-6 col-md-3">
                <h6>Explore</h6>
                <ul>
                    <li><a href="#advantages">Advantages</a></li>
                    <li><a href="#services">Services</a></li>
                    <li><a href="#process">How it works</a></li>
                    <li><a href="#jobs">Available jobs</a></li>
                </ul>
            </div>
            <div class="col-6 col-md-4">
                <h6>Get started</h6>
                <ul>
                    <?php if ($logged_in): ?>
                        <li><a href="modules/<?= htmlspecialchars($_SESSION['role']) ?>/dashboard.php">Dashboard</a></li>
                    <?php else: ?>
                        <li><a href="modules/auth/register.php">Create an account</a></li>
                        <li><a href="#" data-bs-toggle="modal" data-bs-target="#loginModal">Login</a></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </div>
    <div class="bottom">&copy; <?= date('Y') ?> TrabaHanap – Smart Home-Service Matching</div>
</footer>

<!-- ============================================== -->
<!-- LOGIN MODAL -->
<!-- ============================================== -->
<div class="modal fade" id="loginModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="fas fa-sign-in-alt text-success"></i> Login</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div id="loginError" class="alert alert-danger modal-error"></div>
                <div id="loginSuccess" class="alert alert-success modal-success"></div>
                <form id="loginForm">
                    <div class="mb-3">
                        <label class="form-label">Email or Phone Number</label>
                        <input type="text" name="login" class="form-control" placeholder="your@email.com or 09XXXXXXXXX" autocomplete="username" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Password</label>
                        <input type="password" name="password" class="form-control" placeholder="••••••••" required>
                    </div>
                    <input type="hidden" name="redirect" id="loginRedirect" value="">
                    <button type="submit" class="btn btn-primary w-100" id="loginBtn">Login</button>
                </form>

                <!-- 2FA step (shown after a correct password) -->
                <form id="twoFactorForm" style="display:none;" class="text-center">
                    <i class="fas fa-shield-alt text-success mb-2" style="font-size: 40px;"></i>
                    <h6 class="fw-bold">Two-Factor Verification</h6>
                    <p class="text-muted small" id="twoFactorInfo">Enter the 6-digit code we texted to your phone.</p>
                    <div class="alert alert-warning small py-2" id="twoFactorDemo" style="display:none;"></div>
                    <input type="text" name="code" id="twoFactorCode" class="form-control form-control-lg text-center mb-3"
                           placeholder="••••••" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="\d{6}"
                           style="letter-spacing: 6px; font-size: 22px;" required>
                    <button type="submit" class="btn btn-primary w-100" id="twoFactorBtn">Verify</button>
                    <div class="d-flex justify-content-between mt-3 small">
                        <a href="#" class="modal-switch-link" id="twoFactorBack"><i class="fas fa-arrow-left me-1"></i> Back</a>
                        <a href="#" class="modal-switch-link" id="twoFactorResend">Resend code</a>
                    </div>
                </form>

                <div class="text-center mt-3" id="loginRegisterLink">
                    <span class="text-muted">Don't have an account?</span>
                    <a href="modules/auth/register.php" class="modal-switch-link">Register</a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // =============================================
    // MODAL HELPERS & AUTO-OPEN
    // =============================================
    function openLoginModal(redirectUrl) {
        document.getElementById('loginRedirect').value = redirectUrl || '';
        const modal = new bootstrap.Modal(document.getElementById('loginModal'));
        modal.show();
    }

    document.addEventListener('DOMContentLoaded', function() {
        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.has('login') && urlParams.get('login') === '1') {
            // e.g. sent here by an expired session: return to that page after logging in
            document.getElementById('loginRedirect').value = urlParams.get('redirect') || '';
            const loginModal = new bootstrap.Modal(document.getElementById('loginModal'));
            loginModal.show();
            const newUrl = window.location.pathname;
            window.history.replaceState({}, document.title, newUrl);
        }
    });

    // =============================================
    // LOGIN FORM (AJAX)
    // =============================================
    document.getElementById('loginForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const form = this;
        const errorDiv = document.getElementById('loginError');
        const successDiv = document.getElementById('loginSuccess');
        errorDiv.style.display = 'none';
        successDiv.style.display = 'none';
        document.getElementById('loginBtn').disabled = true;

        const formData = new FormData(form);
        fetch('modules/auth/login_ajax.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            if (data.success && data.requires_2fa) {
                showTwoFactorStep(data.message);
                showDemoCode(data.demo_code);
                return;
            }
            if (data.success) {
                successDiv.textContent = data.message;
                successDiv.style.display = 'block';
                setTimeout(() => {
                    if (data.redirect) {
                        window.location.href = data.redirect;
                    } else {
                        window.location.reload();
                    }
                }, 1000);
            } else {
                errorDiv.textContent = data.message || 'Login failed.';
                errorDiv.style.display = 'block';
                document.getElementById('loginBtn').disabled = false;
            }
        })
        .catch(err => {
            errorDiv.textContent = 'An error occurred. Please try again.';
            errorDiv.style.display = 'block';
            document.getElementById('loginBtn').disabled = false;
        });
    });

    // =============================================
    // 2FA STEP (SMS code via textbee)
    // =============================================
    const loginForm = document.getElementById('loginForm');
    const twoFactorForm = document.getElementById('twoFactorForm');

    function showLoginMessage(type, text) {
        const errorDiv = document.getElementById('loginError');
        const successDiv = document.getElementById('loginSuccess');
        errorDiv.style.display = 'none';
        successDiv.style.display = 'none';
        if (!text) return;
        const div = type === 'error' ? errorDiv : successDiv;
        div.textContent = text;
        div.style.display = 'block';
    }

    function showTwoFactorStep(message) {
        showLoginMessage(null, null);
        loginForm.style.display = 'none';
        document.getElementById('loginRegisterLink').style.display = 'none';
        twoFactorForm.style.display = 'block';
        document.getElementById('twoFactorInfo').textContent = message + ' Enter it below.';
        document.getElementById('twoFactorCode').value = '';
        document.getElementById('twoFactorBtn').disabled = false;
        document.getElementById('twoFactorCode').focus();
    }

    // Demo backup (SMS_DEMO_SHOW_CODE): show the code in case the SMS doesn't arrive
    function showDemoCode(code) {
        const box = document.getElementById('twoFactorDemo');
        if (!code) { box.style.display = 'none'; return; }
        box.innerHTML = '<i class="fas fa-flask me-1"></i> Demo mode – SMS backup code: <strong></strong>';
        box.querySelector('strong').textContent = code;
        box.style.display = 'block';
    }

    function showPasswordStep() {
        twoFactorForm.style.display = 'none';
        loginForm.style.display = 'block';
        document.getElementById('loginRegisterLink').style.display = 'block';
        document.getElementById('loginBtn').disabled = false;
    }

    function postTwoFactor(formData) {
        return fetch('modules/auth/verify_2fa_ajax.php', { method: 'POST', body: formData }).then(r => r.json());
    }

    twoFactorForm.addEventListener('submit', function(e) {
        e.preventDefault();
        const btn = document.getElementById('twoFactorBtn');
        btn.disabled = true;
        const fd = new FormData();
        fd.append('action', 'verify');
        fd.append('code', document.getElementById('twoFactorCode').value);
        postTwoFactor(fd).then(data => {
            if (data.success) {
                showLoginMessage('success', data.message);
                setTimeout(() => { window.location.href = data.redirect || window.location.pathname; }, 800);
            } else {
                showLoginMessage('error', data.message);
                if (data.expired) { showPasswordStep(); } else { btn.disabled = false; }
            }
        }).catch(() => {
            showLoginMessage('error', 'An error occurred. Please try again.');
            btn.disabled = false;
        });
    });

    document.getElementById('twoFactorResend').addEventListener('click', function(e) {
        e.preventDefault();
        const fd = new FormData();
        fd.append('action', 'resend');
        postTwoFactor(fd).then(data => {
            showLoginMessage(data.success ? 'success' : 'error', data.message);
            if (data.success) showDemoCode(data.demo_code);
            if (data.expired) showPasswordStep();
        }).catch(() => showLoginMessage('error', 'An error occurred. Please try again.'));
    });

    document.getElementById('twoFactorBack').addEventListener('click', function(e) {
        e.preventDefault();
        showLoginMessage(null, null);
        showPasswordStep();
    });

    // Reset login form when modal closes
    document.getElementById('loginModal').addEventListener('hidden.bs.modal', function () {
        loginForm.reset();
        twoFactorForm.reset();
        showLoginMessage(null, null);
        showPasswordStep();
    });

    // =============================================
    // SEARCH & FILTER FUNCTIONALITY
    // =============================================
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
            const sorted = visibleWrappers.sort((a, b) => {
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

            if (jobsGrid) {
                sorted.forEach(el => jobsGrid.appendChild(el));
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

    // =============================================
    // EVENT LISTENERS FOR SEARCH & FILTER
    // =============================================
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

    searchInput.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            clearBtn.click();
        }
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

    // "Our Services" tiles → filter jobs by that category
    document.querySelectorAll('.service[data-category]').forEach(tile => {
        const pick = () => {
            filterCategory.value = tile.dataset.category;
            if (filterSection.style.display === 'none') filterToggleBtn.click();
            filterAndSortJobs();
            document.getElementById('jobs').scrollIntoView({ behavior: 'smooth' });
        };
        tile.addEventListener('click', pick);
        tile.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); pick(); } });
    });

    // Initial run on page load
    setTimeout(filterAndSortJobs, 300);
</script>
</body>
</html>