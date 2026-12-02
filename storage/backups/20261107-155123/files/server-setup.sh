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
Environment=IGD_IG_COOKIES=/opt/igdown/ig_cookies.txt
ExecStart=/opt/igdown/venv/bin/python /opt/igdown/resolver.py
Restart=on-failure
NoNewPrivileges=true
ProtectSystem=strict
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
