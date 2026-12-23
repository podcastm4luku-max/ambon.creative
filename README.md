# AmbonAI Creative — Platform Studio AI Multi-Engine (SaaS)

Website AI mandiri yang **100% terpisah** dari TV Digital Detik Ambon, siap dipasang di **VPS Tahunan Linux (Ubuntu)** maupun cPanel.

## Fitur Utama
- **Multi-Engine Video AI:** Kling AI Avatar v2 Pro, Kling Video v2.6 Pro, ByteDance OmniHuman, Dreamina / Seedance 2.0 Fast, Minimax H3 Enhanced, Gemini Omni 1.2 Flash.
- **10 Alat Studio Video AI:** Text-to-Video, Image-to-Video, Video-to-Video, Video Extension, AI Lip Sync, AI Avatar, AI Voice, Motion Control, Camera Movement, Background Replacement.
- **Studio Gambar AI (Gaya Raphael & FLUX 4K):** Text-to-Image & Image-to-Image (GPT Image 2, GPT Image 2.5 Flare, FLUX 1.1 Pro, FLUX.1 Dev, Muse Image) + 1-klik kirim gambar hasil ke Video AI.
- **Sistem SaaS Jualan Kredit:** Register/Login, bonus kredit pengguna baru, margin keuntungan (%) otomatis, Top-Up QRIS / OVO / Virtual Account (**Manual QRIS**, **Tripay**, atau **Midtrans**), Galeri per user, dan Panel Admin lengkap.
- **FFmpeg Server Ready:** Siap gabung video 30–60 detik & muxing audio di VPS Linux.

## Cara Jalankan di Komputer Lokal Sekarang
Klik dua kali `start-local.bat` atau jalankan:
```bash
cd "d:\TV Digital Detik Ambon\ambonai-creative"
php -S 127.0.0.1:8090 -t public public/index.php
```
Buka `http://127.0.0.1:8090`
- **Admin Awal:** diatur lewat `.env` (`ADMIN_EMAIL` / `ADMIN_PASSWORD`), lalu segera ganti password lewat `/admin#keamanan` atau jalankan `php deploy/rotate-admin-password.php --random`.
- Masuk ke `/admin` untuk mengisi **API Key fal.ai**, **API Key AIport**, **Notifikasi Keamanan (Email/Telegram/Webhook)**, **Margin Keuntungan (%)**, serta pengaturan **QRIS / OVO / Tripay / Midtrans**.

## Cara Pasang di VPS Ubuntu Tahunan (1 Perintah)
1. Upload folder `ambonai-creative` ke VPS Ubuntu Anda (misal `/root/ambonai-creative`).
2. Arahkan DNS A Record domain Anda ke IP VPS.
3. Jalankan 1 perintah:
```bash
sudo bash /root/ambonai-creative/deploy/install-vps-ubuntu.sh domainanda.com
```
Otomatis terpasang: **Nginx + PHP-FPM + SQLite + FFmpeg + HTTPS SSL Gratis**.
