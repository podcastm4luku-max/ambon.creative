@echo off
title AmbonAI Self-Hosted AI Server — Installer Windows (NVIDIA GTX/RTX)
cd /d "%~dp0"

echo ====================================================================
echo   AmbonAI Self-Hosted AI API Installer (Python FastAPI + Lip-Sync)
echo   Cocok untuk NVIDIA GTX 1650 (4GB VRAM) / RTX Series
echo ====================================================================
echo.

where python >nul 2>&1
if errorlevel 1 (
    echo [!] Python 3.10/3.11 belum terpasang di Windows.
    echo     Silakan unduh Python 3.10.11 (64-bit) dari:
    echo     https://www.python.org/downloads/release/python-31011/
    echo     PASTIKAN centang "Add Python to PATH" saat instalasi!
    pause
    exit /b 1
)

if not exist ".venv" (
    echo [1/4] Membuat Python Virtual Environment (.venv)...
    python -m venv .venv
)

call .venv\Scripts\activate.bat

echo [2/4] Memasang PyTorch CUDA (NVIDIA GPU) + FastAPI + Edge-TTS...
pip install --upgrade pip
pip install torch torchvision torchaudio --index-url https://download.pytorch.org/whl/cu121
pip install -r requirements.txt

echo [3/4] Menyiapkan folder models...
if not exist "models" mkdir models

where git >nul 2>&1
if errorlevel 1 (
    echo [!] Git belum terpasang. Pasang Git dari https://git-scm.com untuk mengunduh SadTalker/Wav2Lip otomatis.
    goto :done
)

if not exist "models\SadTalker" (
    echo [4/4] Mengunduh SadTalker (Open-Source Presenter Lip-Sync AI)...
    git clone https://github.com/OpenTalker/SadTalker.git models\SadTalker
    pip install -r models\SadTalker\requirements.txt
    echo.
    echo [INFO] Unduh bobot model SadTalker sesuai panduan di models\SadTalker\scripts\download_models.sh
)

:done
echo.
echo ====================================================================
echo   Selesai! Jalankan start-ai-server.bat untuk menyalakan API di :8100
echo ====================================================================
pause
