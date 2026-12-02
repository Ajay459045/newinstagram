# IGDown: install on a VPS with aaPanel (about 10 minutes)

You need: Ubuntu 22.04 VPS with aaPanel (nginx + PHP 8.1 or newer + MySQL), and your domain pointed to the VPS IP.

## 1. Add the site
1. aaPanel > **Website > Add site**: domain `igdown.in`, PHP 8.1 or newer, no database needed (the installer makes it).
2. aaPanel > **Website > igdown.in > Settings > Config > PHP extensions**: make sure `pdo_mysql`, `curl`, `mbstring` are installed.
3. Open **Files > /www/wwwroot/igdown.in**, delete the default files, upload the zip, **Extract** it so that `index.php` and the folders `install`, `app`, `assets` sit directly inside `/www/wwwroot/igdown.in`.

## 2. Run the web installer
Open `https://igdown.in/install/` (or `http://` if SSL is not on yet).
- The page checks your server (green ticks).
- Fill website name, address, database (choose **Create it for me** and enter the MySQL root password from aaPanel > Database > Root password), and your admin username + password.
- Press **Install IGDown**.

## 3. Two server steps (the installer result page shows both, with copy buttons)
**A. Start the downloader engine.** aaPanel > **Terminal**, paste the one command shown (`bash /www/wwwroot/igdown.in/server-setup.sh`). Then press **Check engine** on the installer page: it should say the engine runs and ffmpeg is ready.

**B. Website settings.** aaPanel > Website > igdown.in > Settings > **Config file**. Paste the shown text inside the `server { }` block (remove any other `location /` rule), turn on **SSL (Let's Encrypt)** and save.

Then press **Finish and open admin**. The installer folder is removed.

## 4. Check
Admin panel > **System check**: every line should be OK. Then paste an Instagram Reel link on the homepage.

## Troubleshooting
- **"Folder can be written" is red:** Terminal > `chown -R www:www /www/wwwroot/igdown.in`, then Re-check.
- **Downloads fail:** Terminal > `systemctl restart igdown-resolver` and `journalctl -u igdown-resolver -n 40`.
- **Forgot admin password:** Terminal > `cd /www/wwwroot/igdown.in && /www/server/php/84/bin/php tools/create_admin.php newadminname` (change `84` to your PHP version folder).
- **Install again from scratch:** delete `app/config.php` and `storage/installed.lock`, and upload the `install` folder again.
- **Instagram Stories:** see INSTAGRAM-STORIES.md (optional).

yt-dlp is updated automatically every night by a cron job that `server-setup.sh` creates.

## Updating the site later (Admin > Update)
Admin panel > **Update**: choose the update `.zip` (files in the same folders as the site), press **Upload and check**. The page checks the zip, the PHP code, folder permissions and disk space, shows what will change, and only after you confirm with your password it updates. A backup is made first and any problem puts the old files back automatically. **Restore** brings back an older backup in one click. `app/config.php`, the `storage` folder and database data are never touched.
If the page says the file is too big, raise `upload_max_filesize` and `post_max_size` in php.ini (and `client_max_body_size` in nginx), then restart PHP.

## Admin panel map (version 1.2)
- **Analytics**: requests per day, success rate, platforms, failure reasons, countries, most requested and recently failed links.
- **Engine**: update yt-dlp with one click (or upload the file), go back to the previous version, nightly auto-update with an optional test link, Instagram cookies for Stories, restart. If it says the engine tools are not ready, run `bash /var/www/igdown/site/server-setup.sh` once on the server.
- **Backup**: one-click database backup, optional nightly backup, download, restore (asks for your password) and restore from a file.
- **Settings** tabs: General, Maintenance (visitors see a "Back soon" page while you keep working), Security (blocked IPs, countries and words, speed limit, admin password), SEO (sitemap, robots.txt, hide from search engines).
- **Update**: upload a zip of new files; checked, backed up and applied safely.
