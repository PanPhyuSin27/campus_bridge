@echo off
setlocal
where node >nul 2>nul
if errorlevel 1 (
    echo Install Node.js 24.12 or newer before starting CampusBridge. 1>&2
    exit /b 1
)
node "%~dp0start-dev.mjs" %*
exit /b %errorlevel%
