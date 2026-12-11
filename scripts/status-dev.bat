@echo off
setlocal
call "%~dp0start-dev.bat" --status %*
exit /b %errorlevel%
