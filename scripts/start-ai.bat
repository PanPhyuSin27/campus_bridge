@echo off
setlocal
pushd "%~dp0..\matching-ai" || exit /b 1
if not exist ".venv\Scripts\python.exe" (
    echo Run scripts\setup-ai.bat to prepare the AI service. 1>&2
    popd
    exit /b 1
)
".venv\Scripts\python.exe" -m app
set "MATCHING_AI_EXIT=%errorlevel%"
popd
exit /b %MATCHING_AI_EXIT%
