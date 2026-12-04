@echo off
title TrabaHanap - SMS replies
echo Checking textbee for workers' SMS replies (YES / NO). Close this window to stop.
"C:\xampp\php\php.exe" "%~dp0sms_inbox.php" --loop
pause
