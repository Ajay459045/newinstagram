# Backend-only hosting

The root `index.php` from the main project is a full PHP website frontend. If it is uploaded to an API domain, visiting the domain root will show the IGDown web UI. That does **not** mean the API is wrong; the mobile endpoint remains:

```text
POST https://api.yourdomain.com/api/v1/resolve.php
```

## Make the hosted backend API-only

On the **backend/API deployment only**, do this before uploading:

1. Do not use the project root `index.php`.
2. Copy `deploy/api-only-index.php` as the deployment's `index.php`.
3. Keep these folders: `api/`, `app/`, `storage/`, `database/`, `vps/`, and `tools/`.
4. Keep `.htaccess`, `server-setup.sh`, and `app/config.php` on the server.
5. Do not upload `assets/`, `frontend-web/`, `mobile-expo/`, or the original website `index.php` to the API-only server.

Visiting `https://api.yourdomain.com/` will then return a small JSON 404 response rather than the frontend. The correct API URL accepts a JSON POST body:

```json
{"url":"https://www.instagram.com/reel/example/"}
```

## Recommended domains

| Domain | Deploy | Purpose |
| --- | --- | --- |
| `yourdomain.com` | `frontend-web/` | Separate public web frontend |
| `api.yourdomain.com` | backend-only deployment | PHP API + private VPS resolver |

For an Android app, set `API_BASE_URL` in `mobile-expo/App.js` to `https://api.yourdomain.com`.
