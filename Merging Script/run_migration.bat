@echo off
title Antigravity Office Chat Migrator
echo ===================================================
echo     Antigravity Office to Home Chat Migrator
echo ===================================================
echo.
"C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe" "%~dp0migrate_office_chats.php"
echo.
pause
