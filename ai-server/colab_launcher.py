"""
Google Colab GPU T4 (16 GB VRAM Gratis!) One-Click Launcher untuk AmbonAI Creative.
Cara pakai di Google Colab (Runtime -> Change runtime type -> T4 GPU):
  1. Upload folder `ai-server` ke Colab (atau clone repo Anda).
  2. Jalankan: !python ai-server/colab_launcher.py
  3. Salin URL publik `https://xxxx.trycloudflare.com` yang muncul.
  4. Tempel ke Panel Admin AmbonAI Creative -> Pengaturan API AI Self-Hosted!
"""

import os
import re
import subprocess
import sys
import time
from pathlib import Path

BASE = Path(__file__).resolve().parent
API_KEY = os.getenv("SELF_HOSTED_API_KEY", "amboina-ai-secret-2026")


def run(cmd: str) -> None:
    print(f">>> {cmd}", flush=True)
    subprocess.run(cmd, shell=True, check=True)


def main() -> None:
    os.chdir(BASE)
    run("pip install -q -r requirements.txt diffusers transformers accelerate safetensors imageio[ffmpeg]")

    models_dir = BASE / "models"
    models_dir.mkdir(exist_ok=True)
    sadtalker_dir = models_dir / "SadTalker"
    if not sadtalker_dir.exists():
        run(f"git clone -q https://github.com/OpenTalker/SadTalker.git {sadtalker_dir}")
        run(f"pip install -q -r {sadtalker_dir}/requirements.txt || true")
        run(f"cd {sadtalker_dir} && bash scripts/download_models.sh")

    # Install cloudflared for instant free HTTPS tunnel (no account needed)
    if not Path("/usr/local/bin/cloudflared").exists():
        run("wget -q -O /usr/local/bin/cloudflared https://github.com/cloudflare/cloudflared/releases/latest/download/cloudflared-linux-amd64")
        run("chmod +x /usr/local/bin/cloudflared")

    env = os.environ.copy()
    env["SELF_HOSTED_API_KEY"] = API_KEY

    server = subprocess.Popen(
        [sys.executable, "-m", "uvicorn", "main:app", "--host", "127.0.0.1", "--port", "8100"],
        cwd=str(BASE),
        env=env,
    )
    time.sleep(3)

    tunnel = subprocess.Popen(
        ["cloudflared", "tunnel", "--url", "http://127.0.0.1:8100", "--no-autoupdate"],
        stdout=subprocess.PIPE,
        stderr=subprocess.STDOUT,
        text=True,
    )

    public_url = None
    assert tunnel.stdout is not None
    for line in tunnel.stdout:
        m = re.search(r"https://[a-zA-Z0-9\-]+\.trycloudflare\.com", line)
        if m:
            public_url = m.group(0)
            print("\n" + "=" * 68)
            print("  AMBONAI SELF-HOSTED AI SERVER AKTIF (GPU T4 16GB)")
            print(f"  Tempel URL ini ke Panel Admin : {public_url}")
            print(f"  API Key                       : {API_KEY}")
            print("=" * 68 + "\n", flush=True)
            break

    try:
        server.wait()
    except KeyboardInterrupt:
        server.terminate()
        tunnel.terminate()


if __name__ == "__main__":
    main()
