@echo off
setlocal
call "%~dp0start-dev.bat" --stop %*
exit /b %errorlevel%
