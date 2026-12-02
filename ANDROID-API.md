# VPS API + Android setup

The public endpoint is `POST https://api.yourdomain.com/api/v1/resolve.php` with JSON body `{"url":"https://..."}`. The Android app is branded **YTDown** and supports public YouTube and Instagram links when the VPS resolver is enabled.

## Separate deployment

- Host the backend release containing `app/`, `api/`, `storage/`, `database/`, and `vps/` on the VPS.
- Keep the Python resolver bound to `127.0.0.1:8787`; only PHP calls it using the VPS token.
- The resolver service must include `Environment=IGD_ALLOW_YOUTUBE=1`; then run `systemctl daemon-reload && systemctl restart igdown-resolver`. `server-setup.sh` now writes this automatically.
- Point `api.yourdomain.com` at the backend release and allow only `/api/v1/resolve.php` publicly. Deny `app/`, `storage/`, `database/`, `tools/`, and `vps/` in Nginx/Apache.
- On the web frontend deployment, set `api_base_url` in `app/config.php` to `https://api.yourdomain.com` and add the web domain to `mobile_api.cors_origins` on the API deployment.

Example API configuration in `app/config.php`:

```php
'api_base_url' => 'https://api.yourdomain.com',
'mobile_api' => ['enabled' => true, 'cors_origins' => ['https://yourdomain.com']],
```

Android does not need a CORS setting. Update `android-app/app/build.gradle` with the same API URL before building in Android Studio. Download buttons use Android's Download Manager and save to the user's Downloads folder.

## AdMob and app-ads.txt

Admin > Settings now has separate `ads.txt` and `app-ads.txt` fields. Add AdMob's personalized seller line to app-ads.txt; it is published at `https://YOURDOMAIN/app-ads.txt`. Put the same site domain as the Developer Website in Google Play Console. Copy real Android App and Banner unit IDs into the Expo app before making a new build.
