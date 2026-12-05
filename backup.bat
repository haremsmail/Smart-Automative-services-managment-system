@echo off
REM ============================================================
REM  AutoMaster - make a backup now (database + inspection photos)
REM      .\backup.bat
REM  Saved in: storage\app\backups  (+ a copy in BACKUP_COPY_TO from .env)
REM  Docker (MySQL) must be running.
REM  NOTE: keep this file ASCII only (no Kurdish / emoji).
REM ============================================================
cd /d "%~dp0"
php artisan backup:run
php artisan backup:list
pause
