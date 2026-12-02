# Turning on Instagram Story downloads (optional)

> Easiest way: paste the cookies.txt text in **Admin panel > Engine > Instagram Stories (cookies)**. No server command is needed (after running `server-setup.sh` once).


Instagram shows Stories only to logged-in users, even for public accounts. So Story downloads work only if
the **site owner** gives the resolver a login session of a **spare Instagram account**. Visitors are never asked
for a login. Reels, videos, audio (MP3) and photos do **not** need any of this.

## What you should know first
* Use a **new, spare account**. Never use your main account. Automated access is against Instagram's terms, and the
  account can be limited or disabled. Treat it as disposable.
* Only **public** accounts' Stories work, and only while they are live (24 hours). Private accounts never work.
* The cookies file is as sensitive as a password. Keep it only on the server, never share it or upload it anywhere.
* Cookies expire (when you log out, change the password, or Instagram decides so). Then export a fresh file.

## Steps
1. Create the spare account, log in on a computer with Chrome, and use it normally for a few days.
2. Install the Chrome extension **Get cookies.txt LOCALLY**. Open instagram.com while logged in, click the extension,
   choose **Export** (Netscape format) for `instagram.com`. You get a `cookies.txt` file.
3. Upload it to the server as `/opt/igdown/ig_cookies.txt` (aaPanel > Files), then in the Terminal run:
   ```
   chown root:igdres /opt/igdown/ig_cookies.txt
   chmod 640 /opt/igdown/ig_cookies.txt
   ```
4. Tell the resolver where the file is (only needed once, if you installed before this feature existed):
   ```
   mkdir -p /etc/systemd/system/igdown-resolver.service.d
   printf '[Service]\nEnvironment=IGD_IG_COOKIES=/opt/igdown/ig_cookies.txt\n' > /etc/systemd/system/igdown-resolver.service.d/cookies.conf
   systemctl daemon-reload && systemctl restart igdown-resolver
   ```
5. Open the admin panel > **System check**. You should see "Instagram session cookies found: Stories are enabled."
6. Admin > **Link tester**: paste a Story link such as `https://www.instagram.com/stories/USERNAME/` of a public account that has a live Story.

## If it stops working
Open Admin > Link tester with the failing Story link. If it says login required, the session expired: export a new
`cookies.txt` (step 2) and replace the file (step 3). Restart is not needed for a replaced file.
