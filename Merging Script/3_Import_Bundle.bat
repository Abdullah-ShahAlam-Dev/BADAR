@echo off
title Import Sync Bundle to Antigravity
echo ========================================================
echo   Antigravity Sync: Import Bundle Zip
echo ========================================================
echo.
set /p BUNDLE_PATH="Drag and drop or enter path to Antigravity_Sync_Bundle.zip: "
set BUNDLE_PATH=%BUNDLE_PATH:"=%

if not exist "%BUNDLE_PATH%" (
    echo Error: File does not exist!
    pause
    exit /b
)

where python >nul 2>nul && (set PY_CMD=python) || (set PY_CMD=py)
%PY_CMD% "%~dp0sync_antigravity.py" --import-bundle "%BUNDLE_PATH%"
echo.
pause
