<?php
// Use Philippine time so PHP dates match MySQL's NOW() (otherwise OTP expiry times are 8 hours off)
date_default_timezone_set('Asia/Manila');

// Start session only once
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Database connection
$host = 'localhost';
$dbname = 'trabahanap';
$user = 'root';
$pass = '';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8", $user, $pass);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Database connection failed: " . $e->getMessage());
}

// Base URL – change to your project folder name
define('BASE_URL', '/trabahador/');

// SMS (textbee) – texts are sent from your Android phone running the textbee app.
// Get the API key from your dashboard at https://textbee.dev (API Keys).
// Leave TEXTBEE_API_KEY empty to turn SMS off (messages are skipped and noted in sms_log.txt).
// TEXTBEE_DEVICE_ID is optional: leave it empty to send from your default phone.
define('TEXTBEE_API_KEY', 'txb_B3b5rEZgXDsHL1oJI4ptizh3tIQUMhCD');
define('TEXTBEE_DEVICE_ID', '');

// Login two-factor verification: after the password, a 6-digit code is texted (via textbee).
// Accounts without a valid PH mobile number skip the code. Set to false to turn it off.
define('SMS_2FA_ENABLED', true);

// DEMO BACKUP: when true, registration and login codes are ALSO shown on screen, so nobody gets
// stuck if the SMS phone has no load, signal or internet. Turn OFF (false) for real use.
define('SMS_DEMO_SHOW_CODE', false);
// Load all helper functions automatically
require_once __DIR__ . '/functions.php';
?>