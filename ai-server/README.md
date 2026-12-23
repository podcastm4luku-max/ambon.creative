# AmbonAI Self-Hosted AI Server (Python FastAPI — Lip-Sync & Video AI)

Server AI open-source mandiri yang terhubung langsung ke **AmbonAI Creative** tanpa biaya API eksternal (`fal.ai` / `aiport.id`).

## Fitur Model Open-Source
- **AI Lip-Sync & Presenter Bicara Asli:** `SadTalker` (ekspresi wajah + gerak kepala + bibir sinkron suara) & `Wav2Lip` (ringan, jalan di **GTX 1650 4GB VRAM**).
- **Suara Presenter Neural Indonesia:** `Microsoft Edge-TTS` (`id-ID-GadisNeural` & `id-ID-ArdiNeural`).
- **Text-to-Video & Gambar AI Open-Source:** `Wan2.1-T2V-1.3B` & `SDXL-Turbo` (untuk GPU ≥ 12 GB VRAM seperti **Google Colab T4 16GB gratis** atau **RunPod/Vast.ai**).

## Cara Jalankan — Pilih Salah Satu

### A. Di PC Windows Lokal Anda (NVIDIA GTX 1650 4GB — Cocok untuk Lip-Sync SadTalker/Wav2Lip)
1. Pastikan **Python 3.10 (64-bit)** dan **Git** sudah terpasang (`Add Python to PATH`).
2. Jalankan `install-windows.bat` (cukup sekali).
3. Jalankan `start-ai-server.bat` → server aktif di `http://127.0.0.1:8100`.
4. Di AmbonAI Creative (`/admin`), URL default `http://127.0.0.1:8100` & key `amboina-ai-secret-2026` sudah langsung terhubung!

### B. Di Google Colab GPU T4 16GB (GRATIS — Full Lip-Sync 512p + Video AI + Gambar AI!)
Jika ingin kualitas **Lip-Sync HD 512p + Video AI (Wan2.1) + Gambar AI** tanpa membebani GTX 1650 4GB lokal:
1. Buka Google Colab → pilih **Runtime → Change runtime type → T4 GPU**.
2. Upload folder `ai-server/` ke Colab lalu jalankan:
   ```bash
   !python ai-server/colab_launcher.py
   ```
3. Salin URL `https://xxxx.trycloudflare.com` yang muncul.
4. Buka `/admin` di AmbonAI Creative → tempel URL tersebut ke **Self-Hosted AI API URL** → klik **Simpan**.

### C. Di VPS GPU Linux / RunPod / Vast.ai
```bash
bash ai-server/install-linux-gpu.sh
ai-server/.venv/bin/uvicorn main:app --app-dir ai-server --host 0.0.0.0 --port 8100
```
