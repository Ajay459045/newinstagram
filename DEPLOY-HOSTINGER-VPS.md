# Publish IGDown on a Hostinger VPS

This project needs a **Hostinger VPS**, not normal shared hosting, because the download resolver is a permanent Python/yt-dlp service on `127.0.0.1:8787`.

## 1. Required information

Keep these ready before publishing:

- Your Hostinger VPS IP and SSH root username/password (hPanel → VPS → Manage).
- A domain, for example `yourdomain.com`.
- A MySQL database name, user, and password.
- An AdMob publisher ID and real Android App/Banner/Interstitial IDs only after the app is created in AdMob.

## 2. Point the domain

In hPanel → Domains → DNS / Nameservers, create these records:

| Type | Name | Value |
| --- | --- | --- |
| A | `@` | Your VPS IP |
| A | `www` | Your VPS IP |
| A | `api` | Your VPS IP (only if using a separate API subdomain) |

DNS can take up to 24 hours to propagate. Hostinger's current VPS/domain instructions are [here](https://www.hostinger.com/support/1583227-how-to-point-a-domain-to-your-vps-at-hostinger/).

## 3. Connect and install server software

Connect using hPanel's Web Console or PowerShell:

```powershell
ssh root@YOUR_VPS_IP
```

On an Ubuntu VPS run:

```bash
apt update
apt install -y nginx mariadb-server php-fpm php-mysql php-curl php-mbstring php-xml php-zip python3 python3-venv python3-pip ffmpeg curl unzip certbot python3-certbot-nginx
```

Hostinger documents VPS SSH access [here](https://www.hostinger.com/support/5723772-how-to-connect-to-your-vps-via-ssh-at-hostinger/).

## 4. Upload the project

From this Windows project folder run:

```powershell
scp -r . root@YOUR_VPS_IP:/var/www/igdown
```

On the VPS, protect writable data and create the database:

```bash
mkdir -p /var/www/igdown/storage/ratelimit
chown -R www-data:www-data /var/www/igdown/storage
mysql -u root -p -e "CREATE DATABASE igdown CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p igdown < /var/www/igdown/database/schema.sql
cp /var/www/igdown/app/config.example.php /var/www/igdown/app/config.php
nano /var/www/igdown/app/config.php
```

In `app/config.php`, set your database credentials, a long random `vps.token`, and:

```php
'base_url' => 'https://yourdomain.com',
'api_base_url' => 'https://api.yourdomain.com', // or leave blank for same-domain API
'mobile_api' => ['enabled' => true, 'cors_origins' => ['https://yourdomain.com']],
```

## 5. Nginx and HTTPS

Create `/etc/nginx/sites-available/igdown` with this server block; replace domain and PHP socket version if required:

```nginx
server {
  listen 80;
  server_name yourdomain.com www.yourdomain.com;
  root /var/www/igdown;
  index index.php;
  client_max_body_size 64m;

  location / { try_files $uri $uri/ /index.php?$query_string; }
  location ~ ^/(app|storage|database|tools|tests|vps|deploy|mobile-expo)(/|$) { return 404; }
  location ~ \.(md|sql|log|lock|service|py|sh)$ { return 404; }
  location ~ /\. { return 404; }
  location /_r/dl { proxy_pass http://127.0.0.1:8787/dl; proxy_read_timeout 300s; proxy_buffering off; }
  location /_r/ { return 404; }
  location ~ \.php$ { include fastcgi_params; fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; fastcgi_pass unix:/run/php/php-fpm.sock; }
}
```

Enable it and issue HTTPS:

```bash
ln -s /etc/nginx/sites-available/igdown /etc/nginx/sites-enabled/igdown
rm -f /etc/nginx/sites-enabled/default
nginx -t && systemctl reload nginx
certbot --nginx -d yourdomain.com -d www.yourdomain.com
```

If you use `api.yourdomain.com`, create a second Nginx block for the same root that exposes only `/api/v1/resolve.php` (see `deploy/nginx-api-subdomain.conf`).

## 6. Start the resolver

On the VPS:

```bash
cd /var/www/igdown
bash server-setup.sh
systemctl status igdown-resolver
curl http://127.0.0.1:8787/health
```

The resolver must remain private on `127.0.0.1`; only `/_r/dl` is proxied by Nginx.

## 7. Configure AdMob files

1. Login to your website Admin → Settings.
2. Paste the website authorized seller line into **ads.txt**.
3. Paste AdMob's app seller line into **app-ads.txt**.
4. Confirm `https://yourdomain.com/app-ads.txt` opens as plain text.
5. In Google Play Console, set `https://yourdomain.com` as the Developer Website.

AdMob verifies app ownership through the store listing website and can take up to 24 hours to crawl `app-ads.txt`. See [Google's setup guide](https://support.google.com/admob/answer/9363762?hl=en).

## 8. Build and publish the Android app

Edit these before a release:

- `mobile-expo/App.js`: set `API_BASE_URL` to `https://api.yourdomain.com` or `https://yourdomain.com`.
- `mobile-expo/app.json`: replace test AdMob App IDs with your real IDs.
- `mobile-expo/admob.js`: replace test Banner unit ID with your real Banner unit ID.
- Set `usesCleartextTraffic` to `false` in `mobile-expo/app.json`.

Then run:

```powershell
cd mobile-expo
npx eas login
npx eas build:configure
npx eas build --platform android
```

Upload the generated `.aab` file to Google Play Console. Do not use real ads in Expo Go; AdMob needs the custom build created by EAS.

## 9. Final checks

```bash
curl -I https://yourdomain.com
curl -I https://yourdomain.com/app-ads.txt
curl -X POST https://yourdomain.com/api/v1/resolve.php -H 'Content-Type: application/json' -d '{"url":"https://example.com"}'
systemctl is-active igdown-resolver
```
