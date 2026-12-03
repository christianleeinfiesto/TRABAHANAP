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
// Load all helper functions automatically
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/supabase.php';
?>