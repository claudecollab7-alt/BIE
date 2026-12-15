@echo off
REM MD approvals app - push job. Windows Task Scheduler: run every 5 minutes.
REM Change the paths if XAMPP or the site is in another folder.
if not exist "%~dp0logs" mkdir "%~dp0logs"
"C:\xampp\php\php.exe" "%~dp0cron_push.php" >> "%~dp0logs\cron_push.log" 2>&1
