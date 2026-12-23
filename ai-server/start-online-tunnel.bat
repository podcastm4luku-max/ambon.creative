@echo off
title Ambon Creative — GPU AI Server + Cloudflare Online Tunnel
cd /d "%~dp0"

echo ============================================================
echo   AMBON CREATIVE — SERVER AI GPU + TUNNEL ONLINE HTTPS
echo ============================================================
echo [1/2] Menyalakan FastAPI AI Server (GTX 1650) di port 8100...
start "AmbonAI FastAPI GPU" cmd /k "cd /d "%~dp0" && ".venv\Scripts\uvicorn.exe" main:app --host 127.0.0.1 --port 8100"

timeout /t 4 /nobreak >nul
echo [2/2] Membuka Cloudflare HTTPS Tunnel agar bisa diakses hosting...
echo       Salin URL https://xxxx.trycloudflare.com yang muncul di bawah
echo       lalu tempel di https://ambon.creative.detikambon.com/admin
echo ============================================================
"bin\cloudflared.exe" tunnel --url http://127.0.0.1:8100 --no-autoupdate
pause
