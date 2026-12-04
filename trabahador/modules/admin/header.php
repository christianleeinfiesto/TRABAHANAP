<?php
// Ensure session is started
if (session_status() === PHP_SESSION_NONE) session_start();

// Get current page name for active link
$current_page = basename($_SERVER['PHP_SELF']);

// Admin name from session
$admin_name = $_SESSION['full_name'] ?? 'Admin';
$admin_initial = mb_strtoupper(mb_substr($admin_name, 0, 1));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Panel – TrabaHanap</title>
    <!-- Bootstrap (admin pages use its buttons, forms, alerts, grid and tables) -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Icons -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <!-- Admin CSS -->
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background-color: var(--th-surface-2);
            color: var(--th-text);
            min-height: 100vh;
        }

        /* ===== SIDEBAR (FIXED) ===== */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            width: 250px;
            height: 100vh;
            background: #1d2b29;
            color: #fff;
            display: flex;
            flex-direction: column;
            overflow-y: auto;
            z-index: 1000;
            transition: transform 0.3s ease;
        }
        .sidebar .logo {
            padding: 22px 20px;
            font-size: 20px;
            font-weight: 700;
            border-bottom: 1px solid rgba(255,255,255,0.08);
            line-height: 1.3;
        }
        .sidebar .logo i { color: #0f766e; margin-right: 8px; }
        .sidebar nav {
            flex: 1;
            padding: 15px 0;
            display: flex;
            flex-direction: column;
        }
        .sidebar nav a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 22px;
            color: rgba(255,255,255,0.75);
            text-decoration: none;
            font-size: 15px;
            transition: background 0.2s, color 0.2s;
            border-left: 3px solid transparent;
        }
        .sidebar nav a:hover {
            background: rgba(255,255,255,0.06);
            color: #fff;
        }
        .sidebar nav a.active {
            background: rgba(15, 118, 110,0.18);
            color: #fff;
            border-left-color: #0f766e;
        }
        .sidebar nav a i { width: 20px; text-align: center; }
        .sidebar-footer {
            padding: 15px 22px;
            border-top: 1px solid rgba(255,255,255,0.08);
        }
        .sidebar-footer a:hover { color: #fff !important; }

        /* ===== MAIN CONTENT ===== */
        .main-content {
            margin-left: 250px;
            padding: 25px;
            min-height: 100vh;
        }

        /* ===== TOP BAR ===== */
        .top-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding-bottom: 18px;
            margin-bottom: 22px;
            border-bottom: 1px solid var(--th-border);
        }
        .top-bar .page-title h2 {
            font-size: 24px;
            color: var(--th-text);
            margin-bottom: 4px;
        }
        .top-bar .breadcrumb {
            display: block;      /* undo Bootstrap's .breadcrumb flex list styling */
            margin: 0;
            padding: 0;
            font-size: 13px;
            color: var(--th-muted);
        }
        .top-bar .user-info {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 14px;
            color: var(--th-text-2);
        }
        .top-bar .avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: #0f766e;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 600;
        }
        #menuToggle {
            background: transparent;
            border: 1px solid var(--th-border);
            padding: 6px 10px;
            border-radius: 6px;
            cursor: pointer;
        }

        /* ===== STAT CARDS ===== */
        .stat-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 18px;
            margin-bottom: 22px;
        }
        .stat-card {
            background: var(--th-surface);
            padding: 22px;
            border-radius: 6px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            border-left: 4px solid #0f766e;
        }
        .stat-card .number {
            font-size: 28px;
            font-weight: 700;
            color: #0f766e;
            margin-bottom: 6px;
        }
        .stat-card .label {
            font-size: 13px;
            color: var(--th-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        /* ===== CARDS / CHART ROWS ===== */
        .row {
            display: flex;
            flex-wrap: wrap;
            gap: 18px;
            margin-bottom: 18px;
        }
        .col-md-6 { flex: 1 1 calc(50% - 9px); min-width: 300px; }
        .card {
            background: var(--th-surface);
            padding: 20px;
            border-radius: 6px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        .card-title {
            font-size: 16px;
            font-weight: 600;
            color: var(--th-text);
            margin-bottom: 15px;
        }
        .chart-container {
            position: relative;
            height: 260px;
        }
        .chart-container.tall { height: 300px; }

        /* ===== RESPONSIVE ===== */
        @media (max-width: 768px) {
            .sidebar { transform: translateX(-100%); }
            .sidebar.open { transform: translateX(0); }
            .main-content { margin-left: 0; padding: 18px; }
            .col-md-6 { flex: 1 1 100%; }
        }
    </style>
    <!-- Additional page-specific CSS (if any) -->
    <?php if (isset($page_css)): ?>
        <style><?= $page_css ?></style>
    <?php endif; ?>
    <link rel="stylesheet" href="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/css/theme.css?v=8">
    <script src="<?= defined('BASE_URL') ? BASE_URL : '/trabahador/' ?>assets/js/theme.js?v=5"></script>
    <?php if (isset($page_head)) echo $page_head; /* extra <link>/<script> tags for one page */ ?>
</head>
<body>
    <!-- ===== SIDEBAR ===== -->
    <aside class="sidebar" id="sidebar">
        <div class="logo">
            <i class="fas fa-tools"></i> TrabaHanap<br>
            <span style="font-size:14px; font-weight:400; opacity:0.7;">Admin</span>
        </div>
        <nav>
            <a href="dashboard.php" class="<?= $current_page == 'dashboard.php' ? 'active' : '' ?>">
                <i class="fas fa-chart-pie"></i> Dashboard
            </a>
            <a href="manage_users.php" class="<?= $current_page == 'manage_users.php' ? 'active' : '' ?>">
                <i class="fas fa-users"></i> Users
            </a>
            <a href="categories.php" class="<?= $current_page == 'categories.php' ? 'active' : '' ?>">
                <i class="fas fa-tags"></i> Categories
            </a>
            <a href="verify_docs.php" class="<?= in_array($current_page, ['verify_docs.php', 'view_document.php'], true) ? 'active' : '' ?>">
                <i class="fas fa-file-alt"></i> Verify Docs
            </a>
            <a href="complaints.php" class="<?= $current_page == 'complaints.php' ? 'active' : '' ?>">
                <i class="fas fa-exclamation-triangle"></i> Complaints
            </a>
            <a href="reports.php" class="<?= $current_page == 'reports.php' ? 'active' : '' ?>">
                <i class="fas fa-chart-bar"></i> Reports
            </a>
            <a href="chatbot.php" class="<?= $current_page == 'chatbot.php' ? 'active' : '' ?>">
                <i class="fas fa-robot"></i> Chatbot
            </a>
            <a href="knowledge_base.php" class="<?= $current_page == 'knowledge_base.php' ? 'active' : '' ?>">
                <i class="fas fa-book"></i> Knowledge Base
            </a>
        </nav>
        <div class="sidebar-footer">
            <a href="../auth/logout.php" style="color: rgba(255,255,255,0.6); text-decoration: none; display:flex; align-items:center; gap:10px;">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </aside>

    <!-- ===== MAIN CONTENT ===== -->
    <div class="main-content">
        <!-- Top Bar -->
        <div class="top-bar">
            <div class="page-title">
                <h2><?= $page_title ?? 'Admin' ?></h2>
                <div class="breadcrumb"><?= $breadcrumb ?? 'Home / Dashboard' ?></div>
            </div>
            <div class="user-info">
                <span><?= htmlspecialchars($admin_name) ?></span>
                <div class="avatar"><?= $admin_initial ?></div>
                <button class="btn btn-sm btn-outline-secondary d-md-none" id="menuToggle">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
        </div>
        <!-- ===== PAGE CONTENT STARTS HERE ===== -->
        <!-- (the mobile sidebar toggle is wired up in footer.php) -->