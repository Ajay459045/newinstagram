# Optional provider guide
IGDown works with no provider. Free built-in methods: **Reddit** (public JSON) and **best-effort public metadata** (Instagram, Facebook, Pinterest, TikTok). Instagram, Facebook and TikTok commonly hide files from servers, so expect many "unavailable" results. **X** and **Stories** need a provider. **YouTube** is blocked in code.

To add a provider later, copy `app/config.example.php` to `app/config.php` and set `provider`:
1. `enabled` => true, `endpoint` => the provider's https URL, `method` GET/POST, `url_param` (the name of the parameter that carries the link), `headers` => ['X-Api-Key: ...'].
2. Fill `map` with dot-paths from the provider's JSON, e.g. response `{"data":{"title":"T","medias":[{"url":"https://...","quality":"720p","extension":"mp4"}]}}` maps to `title=>data.title, variants=>data.medias, v_url=>url, v_label=>quality, v_format=>extension`.
3. Only variants with an https URL are shown. Nothing is invented.
4. Keep the key only in `app/config.php` (blocked from web access). Check the provider's terms yourself. Mapping works for JSON APIs only.
Status: the mapping code is implemented but untested against any real provider.
