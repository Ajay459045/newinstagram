# YTDown Android

1. Open this folder in Android Studio.
2. `API_BASE_URL` is set to `https://igdown.in`. Change it only if the API is hosted on another HTTPS domain.
3. Sync Gradle, then build an APK from **Build > Build APK(s)**.

The app sends public YouTube and Instagram URLs to `/api/v1/resolve.php` and saves selected files using Android's Download Manager. Do not add your VPS resolver token, database password, cookies, or any private key to this app.
