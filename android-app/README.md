# IGDown Android

1. Open this folder in Android Studio.
2. Edit `app/build.gradle` and replace `https://api.yourdomain.com` in `API_BASE_URL` with your real HTTPS API domain.
3. Sync Gradle, then build an APK from **Build > Build APK(s)**.

The app only sends public URLs to `/api/v1/resolve.php`. Do not add your VPS resolver token, database password, or any private key to this app.