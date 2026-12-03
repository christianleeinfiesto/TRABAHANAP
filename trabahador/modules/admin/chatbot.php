<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
require_once '../../includes/chatbot.php';
requireLogin();
requireRole('admin');

// Answers come from modules/shared/chatbot_api.php (includes/chatbot.php → chatbotAdmin)
$me = getUser($pdo, $_SESSION['user_id']);

$page_title = 'Chatbot';
$breadcrumb = 'Home / Chatbot';
include 'header.php';
?>

<div id="adminChat"></div>
<?php chatbotWidget($me, '#adminChat'); ?>

<?php include 'footer.php'; ?>
