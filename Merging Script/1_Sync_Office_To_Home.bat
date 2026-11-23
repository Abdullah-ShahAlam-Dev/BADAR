@echo off
title Sync Office Backup to Home PC
echo ========================================================
echo   Antigravity Sync: Office Backup -^> Home PC
echo ========================================================
echo.
python "%~dp0sync_antigravity.py" --sync-office-to-home
echo.
pause
