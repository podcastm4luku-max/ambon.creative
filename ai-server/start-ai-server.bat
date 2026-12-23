@echo off
title AmbonAI Self-Hosted AI API Server (:8100)
cd /d "%~dp0"

if not exist ".venv\Scripts\uvicorn.exe" (
    echo [!] Environment belum dipasang. Jalankan install-windows.bat terlebih dahulu!
    pause
    exit /b 1
)

set SELF_HOSTED_API_KEY=amboina-ai-secret-2026
echo ====================================================================
echo   AmbonAI Self-Hosted AI API (FastAPI + Lip-Sync + Video AI)
echo   Endpoint Lokal : http://127.0.0.1:8100
echo   API Key Default: %SELF_HOSTED_API_KEY%
echo ====================================================================
.venv\Scripts\uvicorn.exe main:app --host 127.0.0.1 --port 8100
pause
