@echo off
title AmbonAI Creative — Local Studio Server
cd /d "%~dp0"
echo ======================================================
echo   AmbonAI Creative — Studio AI Multi-Engine
echo   Buka di browser: http://127.0.0.1:8090
echo   Admin Default : admin@ambonai.id / AmbonAI2026!
echo ======================================================
php -S 127.0.0.1:8090 -t public public/index.php
pause
