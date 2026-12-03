<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once '../../includes/config.php';
?>
<!DOCTYPE html>
<html>
<head>
    <title>Privacy Notice – TrabaHanap</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>assets/css/theme.css?v=7">
    <script src="<?= BASE_URL ?>assets/js/theme.js?v=2"></script>
</head>
<body class="bg-light">
<div class="container my-5" style="max-width: 760px;">
    <div class="card p-4 shadow-sm">
        <h3 class="mb-1">Privacy Notice</h3>
        <p class="text-muted small mb-4">TrabaHanap follows the Data Privacy Act of 2012 (Republic Act No. 10173).</p>

        <h5>What we collect</h5>
        <ul>
            <li>Your name, mobile number, email address, home address, gender and preferred language.</li>
            <li>Your password, stored only in scrambled (hashed) form.</li>
            <li>Identification documents you upload for verification.</li>
            <li>For workers: skills, service category, years of experience, service area and availability.</li>
            <li>Job requests, applications, bookings, messages, ratings, reviews and reports you create on the platform.</li>
        </ul>

        <h5>Why we collect it</h5>
        <ul>
            <li>To create and secure your account, including one-time codes sent by SMS or email.</li>
            <li>To verify your identity.</li>
            <li>To match job requests with suitable workers and notify them in the app and by SMS.</li>
            <li>To let clients and workers book, message, and rate each other.</li>
            <li>To review reports and keep the platform safe.</li>
        </ul>

        <h5>Who can see it</h5>
        <ul>
            <li><strong>Other users</strong> see only what is needed to hire or work: your name, profile details, ratings, and, for booked jobs, the job details and messages you exchange.</li>
            <li><strong>Administrators</strong> can see account details and your verification documents in order to review them.</li>
            <li><strong>Service providers</strong> deliver messages for us: an SMS provider receives your mobile number and the text of SMS alerts and codes, and Supabase receives your email address to send login codes. They do not receive your ID documents.</li>
        </ul>

        <h5>How long we keep it</h5>
        <p>We keep your data while your account is active. When an account is deleted, its profile, jobs, bookings, messages, ratings and reports are removed.</p>

        <h5>Your rights</h5>
        <p>You may view and correct your information on your profile page, and you may ask an administrator to delete your account. You may also file a complaint with the National Privacy Commission.</p>

        <p class="small text-muted mt-3 mb-0">This notice is part of an academic project of Iloilo Science and Technology University.</p>

        <div class="mt-4">
            <a href="register.php" class="btn btn-outline-secondary" id="backBtn">Back</a>
        </div>
    </div>
</div>
<script>
    // Opened in a new tab from the sign-up form: close this tab to return to the form (nothing typed is lost).
    // Opened in the same tab: go back. Otherwise the link itself goes to the sign-up page.
    document.getElementById('backBtn').addEventListener('click', function (e) {
        if (history.length > 1) { e.preventDefault(); history.back(); return; }
        if (window.opener || document.referrer.includes('register.php')) {
            e.preventDefault();
            window.close();
            // If the browser refuses to close the tab, fall back to the sign-up page
            setTimeout(function () { location.href = 'register.php'; }, 200);
        }
    });
</script>
</body>
</html>
