<?php
/**
 * Check textbee for workers' SMS replies without anyone having the site open.
 *
 *   php cron/sms_inbox.php          run once
 *   php cron/sms_inbox.php --loop   keep running, checking every SMS_INBOX_POLL_SECONDS
 *
 * On Windows/XAMPP you can double-click cron/sms_inbox_loop.bat, or add
 * "C:\xampp\php\php.exe C:\xampp\htdocs\trabahador\cron\sms_inbox.php" to Task Scheduler.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/config.php';

$loop = in_array('--loop', $argv, true);
do {
    $n = smsInboxSync($pdo, true);
    echo date('H:i:s') . ' ' . ($n === null ? 'skipped (SMS not set up, or another check is running)' : "$n new SMS processed") . PHP_EOL;
    if ($loop) sleep(SMS_INBOX_POLL_SECONDS);
} while ($loop);
