@echo off
setlocal
pushd "%~dp0..\matching-ai" || exit /b 1
if exist ".venv\Scripts\python.exe" goto check_python

where py >nul 2>nul
if errorlevel 1 goto missing_python
py -3.12 -m venv .venv
if errorlevel 1 goto missing_python

:check_python
".venv\Scripts\python.exe" -c "import sys; sys.exit(sys.version_info[:2] != (3, 12))"
if errorlevel 1 (
    echo matching-ai\.venv needs Python 3.12. Move that environment aside and rerun setup. 1>&2
    goto failed
)
".venv\Scripts\python.exe" -m pip --disable-pip-version-check install --only-binary=:all: -r requirements-windows.lock
if errorlevel 1 goto failed
".venv\Scripts\python.exe" -m scripts.download_model
if errorlevel 1 goto failed
popd
exit /b 0

:missing_python
echo Install Python 3.12 with the Windows Python launcher, then rerun scripts\setup-ai.bat. 1>&2

:failed
popd
exit /b 1
