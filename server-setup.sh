#!/usr/bin/env bash
# IGDown server setup - run ONCE as root, after the web installer (https://YOURDOMAIN/install/) has finished.
#   bash /www/wwwroot/YOURDOMAIN/server-setup.sh
# Installs ffmpeg + yt-dlp and starts the downloader engine (a small service on 127.0.0.1:8787). Safe to run again.
set -euo pipefail
[ "$(id -u)" -eq 0 ] || { echo "Run as root (aaPanel > Terminal is already root)."; exit 1; }
SITE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
CONF="$SITE/app/config.php"
say() { printf '\n\033[1;35m== %s\033[0m\n' "$*"; }
[ -f "$CONF" ] || { echo "app/config.php not found. First open https://YOURDOMAIN/install/ in your browser and finish the installer."; exit 1; }
TOKEN="$(grep -oP "'token'\s*=>\s*'\K[^']+" "$CONF" | head -1)"
URL="$(grep -oP "'base_url'\s*=>\s*'\K[^']+" "$CONF" | head -1)"
[ -n "$TOKEN" ] && [ -n "$URL" ] || { echo "Could not read token/base_url from app/config.php. Run the web installer again."; exit 1; }

say "1/4 Installing Python, ffmpeg and yt-dlp"
export DEBIAN_FRONTEND=noninteractive
apt-get update -y >/dev/null
apt-get install -y python3 python3-venv python3-pip curl ca-certificates openssl ffmpeg >/dev/null
mkdir -p /opt/igdown
[ -d /opt/igdown/venv ] || python3 -m venv /opt/igdown/venv
/opt/igdown/venv/bin/pip install -q --upgrade pip yt-dlp
install -m 0644 "$SITE/vps/resolver.py" /opt/igdown/resolver.py
id igdres >/dev/null 2>&1 || useradd --system --no-create-home --shell /usr/sbin/nologin igdres
# writable folder for Admin > Engine (updated yt-dlp copy, Instagram cookies, engine state)
mkdir -p /opt/igdown/data
if [ -f /opt/igdown/ig_cookies.txt ] && [ ! -f /opt/igdown/data/ig_cookies.txt ]; then cp /opt/igdown/ig_cookies.txt /opt/igdown/data/ig_cookies.txt; fi
chown -R igdres:igdres /opt/igdown/data; chmod 750 /opt/igdown/data

say "2/4 Creating the service"
cat > /etc/systemd/system/igdown-resolver.service <<UNIT
[Unit]
Description=IGDown resolver (yt-dlp)
After=network-online.target

[Service]
User=igdres
Environment=IGD_TOKEN=$TOKEN
Environment=IGD_PUBLIC_BASE=$URL/_r
Environment=YTDLP=/opt/igdown/venv/bin/yt-dlp
Environment=IGD_DATA_DIR=/opt/igdown/data
Environment=IGD_IG_COOKIES=/opt/igdown/data/ig_cookies.txt
Environment=IGD_ALLOW_YOUTUBE=1
ExecStart=/opt/igdown/venv/bin/python /opt/igdown/resolver.py
Restart=always
RestartSec=2
NoNewPrivileges=true
ProtectSystem=strict
ReadWritePaths=/opt/igdown/data
ProtectHome=true
PrivateTmp=true

[Install]
WantedBy=multi-user.target
UNIT
systemctl daemon-reload
systemctl enable igdown-resolver >/dev/null 2>&1
systemctl restart igdown-resolver
cat > /etc/cron.d/igdown-ytdlp <<CRON
17 4 * * * root /opt/igdown/venv/bin/pip install -q -U yt-dlp && systemctl restart igdown-resolver
CRON

say "3/4 Folder permissions"
if id -u www >/dev/null 2>&1; then WEBUSER=www; else WEBUSER=www-data; fi
mkdir -p "$SITE/storage/ratelimit"
chown -R "$WEBUSER":"$WEBUSER" "$SITE/storage" 2>/dev/null || true
chgrp "$WEBUSER" "$CONF" 2>/dev/null || true
# nightly database backup (only runs when "Automatic daily backup" is switched on in Admin > Backup)
PHPCLI="$(command -v php || true)"
if [ -n "$PHPCLI" ]; then
  echo "30 3 * * * $WEBUSER $PHPCLI $SITE/tools/backup.php >/dev/null 2>&1" > /etc/cron.d/igdown-backup
  echo "Nightly backup job installed (3:30 AM)."
else
  echo "PHP command line not found: automatic backups are not scheduled (manual backups still work)."
fi
# allow bigger uploads for Admin > Update / Engine / Backup (only if this site has its own PHP pool and nginx file, as set up by our guide)
for POOL in /etc/php/*/fpm/pool.d/igdown.conf; do
  [ -f "$POOL" ] || continue
  grep -q upload_max_filesize "$POOL" || printf 'php_admin_value[upload_max_filesize] = 64M\nphp_admin_value[post_max_size] = 64M\n' >> "$POOL"
  V="$(echo "$POOL" | sed -E 's#/etc/php/([0-9.]+)/.*#\1#')"; systemctl reload "php$V-fpm" 2>/dev/null || true
done
if [ -f /etc/nginx/sites-available/igdown-main ] && grep -q 'client_max_body_size 10m' /etc/nginx/sites-available/igdown-main; then
  sed -i 's/client_max_body_size 10m/client_max_body_size 64m/' /etc/nginx/sites-available/igdown-main
  nginx -t >/dev/null 2>&1 && systemctl reload nginx || echo "nginx test failed, left unchanged"
fi

say "4/4 Checking the engine"
OK=0; for i in 1 2 3 4 5 6 7 8; do sleep 1; if curl -fsS http://127.0.0.1:8787/health >/dev/null 2>&1; then OK=1; break; fi; done
if [ "$OK" -eq 1 ]; then
  H="$(curl -fsS http://127.0.0.1:8787/health)"
  echo "Engine is running: $H"
  echo "$H" | grep -q '"ffmpeg": true' && echo "ffmpeg: OK (MP3 audio + HD enabled)" || echo "ffmpeg: NOT found - run this script again."
else
  echo "Engine is not answering yet. See:  journalctl -u igdown-resolver -n 50"
fi

cat <<DONE

==================== SERVER SETUP FINISHED ====================
Now go back to the installer page and press "Check engine", then do step B
(paste the nginx text in aaPanel > Website > your site > Settings > Config file).
Logs:  journalctl -u igdown-resolver -f
===============================================================
DONE
