<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();
requireRole('admin');

$total_users = $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
$total_workers = $pdo->query("SELECT COUNT(*) FROM users WHERE role='worker'")->fetchColumn();
$total_clients = $pdo->query("SELECT COUNT(*) FROM users WHERE role='client'")->fetchColumn();
$total_bookings = $pdo->query("SELECT COUNT(*) FROM bookings")->fetchColumn();
$avg_rating = $pdo->query("SELECT AVG(rating) FROM ratings")->fetchColumn();
$total_complaints = $pdo->query("SELECT COUNT(*) FROM complaints")->fetchColumn();
$open_complaints = $pdo->query("SELECT COUNT(*) FROM complaints WHERE status='open'")->fetchColumn();

$page_title = 'Summary';
$breadcrumb = 'Home / Summary';
include 'header.php';
?>

<div class="stat-grid">
    <div class="stat-card"><div class="number"><?= $total_users ?></div><div class="label">Total Users</div></div>
    <div class="stat-card"><div class="number"><?= $total_workers ?></div><div class="label">Workers</div></div>
    <div class="stat-card"><div class="number"><?= $total_clients ?></div><div class="label">Clients</div></div>
    <div class="stat-card"><div class="number"><?= $total_bookings ?></div><div class="label">Bookings</div></div>
</div>
<div class="stat-grid">
    <div class="stat-card"><div class="number"><?= number_format($avg_rating ?: 0,2) ?></div><div class="label">Average Rating</div></div>
    <div class="stat-card"><div class="number"><?= $total_complaints ?></div><div class="label">Total Complaints</div></div>
    <div class="stat-card"><div class="number"><?= $open_complaints ?></div><div class="label">Open Complaints</div></div>
</div>

<?php include 'footer.php'; ?>