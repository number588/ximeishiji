REM  ============================================================================
REM  版权所有 (c) amulet365
REM  联系邮箱：706306221@qq.com
REM  未经授权，不得复制、传播或用于商业用途。
REM  ============================================================================
@echo off
REM ============================================================
REM  Register the daily database backup scheduled task.
REM  Right-click this file and "Run as administrator".
REM  Task: run tools\backup.php every day at 03:30
REM  Backups are saved to storage\backups\ (keep latest 30).
REM  Remove task later with:
REM    schtasks /Delete /TN "XimeiDailyBackup" /F
REM ============================================================

schtasks /Create /F /TN "XimeiDailyBackup" /SC DAILY /ST 03:30 /TR "\"D:\MAMP\bin\php\php8.3.1\php.exe\" \"D:\MAMP\htdocs\ximei-self1.0\tools\backup.php\""

if %errorlevel%==0 (
    echo.
    echo [OK] Daily backup task created. It will run every day at 03:30.
    echo      Backup files: D:\MAMP\htdocs\ximei-self1.0\storage\backups\
    echo      Log file:     D:\MAMP\htdocs\ximei-self1.0\storage\backup.log
) else (
    echo.
    echo [FAIL] Could not create the task. Please right-click this file
    echo        and choose "Run as administrator", then try again.
)
echo.
pause
