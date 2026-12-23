#!/usr/bin/env bash
set -euo pipefail

# ==============================================================================
# AmbonAI Creative — Installer Otomatis VPS Ubuntu 22.04 / 24.04 (Tahunan)
# Pemakaian: sudo bash deploy/install-vps-ubuntu.sh domainanda.com
# ==============================================================================

DOMAIN="${1:-}"
if [ -z "$DOMAIN" ]; then
  echo "Pemakaian: sudo bash deploy/install-vps-ubuntu.sh domainanda.com"
  exit 1
fi

APP_DIR="/var/www/ambonai-creative"
SCRIPT_DIR="$(cd "$(dirname "$0")/.." && pwd)"

echo "[1/6] Memasang Nginx, PHP 8.2/8.3-FPM, SQLite, cURL, FFmpeg, Certbot..."
apt-get update -y
apt-get install -y nginx php-fpm php-cli php-sqlite3 php-mysql php-curl php-mbstring php-xml php-zip ffmpeg certbot python3-certbot-nginx unzip

PHP_SOCK=$(ls /run/php/php*-fpm.sock | head -n 1)

echo "[2/6] Menyalin proyek ke ${APP_DIR}..."
mkdir -p "${APP_DIR}"
cp -R "${SCRIPT_DIR}/." "${APP_DIR}/"
[ -f "${APP_DIR}/.env" ] || cp "${APP_DIR}/.env.example" "${APP_DIR}/.env"
sed -i "s|^APP_URL=.*|APP_URL=https://${DOMAIN}|g" "${APP_DIR}/.env"

echo "[3/6] Mengatur izin folder storage & uploads..."
mkdir -p "${APP_DIR}/storage" "${APP_DIR}/public/uploads/media" "${APP_DIR}/public/uploads/results" "${APP_DIR}/public/uploads/proofs" "${APP_DIR}/public/uploads/qris"
chown -R www-data:www-data "${APP_DIR}/storage" "${APP_DIR}/public/uploads"
chmod -R 775 "${APP_DIR}/storage" "${APP_DIR}/public/uploads"

echo "[4/6] Mengonfigurasi Nginx untuk ${DOMAIN}..."
cat > "/etc/nginx/sites-available/ambonai-creative" <<EOF
server {
    listen 80;
    server_name ${DOMAIN} www.${DOMAIN};
    root ${APP_DIR}/public;
    index index.php;
    client_max_body_size 100M;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:${PHP_SOCK};
        fastcgi_read_timeout 180;
    }

    location ~ /\. {
        deny all;
    }
}
EOF

ln -sf /etc/nginx/sites-available/ambonai-creative /etc/nginx/sites-enabled/ambonai-creative
rm -f /etc/nginx/sites-enabled/default
nginx -t
systemctl reload nginx

echo "[5/6] Mengaktifkan SSL HTTPS otomatis (Let's Encrypt)..."
certbot --nginx -d "${DOMAIN}" --non-interactive --agree-tos --register-unsafely-without-email --redirect || echo "Lewati SSL dulu (pastikan DNS A record ${DOMAIN} sudah diarahkan ke IP VPS ini)."

echo "[6/6] Selesai!"
echo "=========================================================="
echo " AmbonAI Creative AKTIF di: https://${DOMAIN}"
echo " Login Admin : https://${DOMAIN}/login"
echo " Email Admin : admin@ambonai.id"
echo " Pass Awal   : AmbonAI2026! (segera ganti!)"
echo " FFmpeg      : $(which ffmpeg)"
echo "=========================================================="
