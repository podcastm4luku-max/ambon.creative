#!/usr/bin/env bash
set -euo pipefail

# AmbonAI Self-Hosted AI Server Installer for Ubuntu GPU VPS / RunPod / Vast.ai (12GB-24GB VRAM)
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$SCRIPT_DIR"

echo "=== [1/5] Memasang sistem pendukung (FFmpeg, Git, Python3-venv) ==="
sudo apt-get update -y || true
sudo apt-get install -y python3 python3-venv python3-pip ffmpeg git wget || true

echo "=== [2/5] Membuat Virtual Environment ==="
python3 -m venv .venv
source .venv/bin/activate
pip install --upgrade pip

echo "=== [3/5] Memasang PyTorch CUDA + FastAPI + Diffusers + Edge-TTS ==="
pip install torch torchvision torchaudio --index-url https://download.pytorch.org/whl/cu121
pip install -r requirements.txt
pip install diffusers transformers accelerate safetensors imageio[ffmpeg]

echo "=== [4/5] Memasang SadTalker (AI Presenter Lip-Sync) ==="
mkdir -p models
if [ ! -d "models/SadTalker" ]; then
  git clone https://github.com/OpenTalker/SadTalker.git models/SadTalker
  pip install -r models/SadTalker/requirements.txt || true
  (cd models/SadTalker && bash scripts/download_models.sh)
fi

echo "=== [5/5] Siap dijalankan! ==="
echo "Jalankan server dengan:"
echo "  export SELF_HOSTED_API_KEY='amboina-ai-secret-2026'"
echo "  $SCRIPT_DIR/.venv/bin/uvicorn main:app --host 0.0.0.0 --port 8100"
