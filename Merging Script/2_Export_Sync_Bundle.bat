@echo off
title Export Home Conversations for Office
echo ========================================================
echo   Antigravity Sync: Export Home Chats for Office
echo ========================================================
echo.
set OUTPUT_PATH=%USERPROFILE%\Desktop\Antigravity_Sync_Bundle.zip
python "%~dp0sync_antigravity.py" --export-bundle --output-zip "%OUTPUT_PATH%"
echo.
echo ========================================================
echo Bundle created successfully at:
echo %OUTPUT_PATH%
echo.
echo Copy this zip file to your USB drive or Google Drive
echo and take it to your Office PC!
echo ========================================================
echo.
pause
