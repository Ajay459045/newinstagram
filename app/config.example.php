<?php
// Copy to app/config.php and edit. app/ must NOT be reachable from the web (see deploy/nginx-aapanel.conf).
return [
  'site_name'  => 'IGDown',
  'base_url'   => 'https://yourdomain.com',        // exact public URL, no trailing slash
  'contact_email' => '',                            // optional: also e-mail contact messages here (needs working mail on the VPS)
  'db' => ['host' => '127.0.0.1', 'name' => 'igdown', 'user' => 'igdown', 'pass' => 'CHANGE_ME'],
  'admin_path' => 'panel-CHANGE-THIS-RANDOM',       // admin lives at https://yourdomain.com/<admin_path>/ . Use a long random string.
  'admin_ips'  => [],                               // optional allowlist, e.g. ['203.0.113.7']. Empty = any IP (still password + lockout protected)
  // Public JSON API used by a separately hosted frontend and the Android app.
  // Keep this URL on HTTPS, e.g. https://api.yourdomain.com. No trailing slash.
  'api_base_url' => '',
  'mobile_api' => [
    'enabled' => true,
    'cors_origins' => [], // e.g. ['https://yourdomain.com']; Android apps do not need CORS.
  ],
  'rate_limit' => ['resolve' => [10, 60], 'mobile_resolve' => [10, 60], 'contact' => [3, 600]],   // [requests, seconds] per IP
  'free_methods' => ['reddit' => true, 'opengraph' => true],        // fallbacks used only when the resolver is off
  'allow_youtube' => false,                         // keep false: YouTube's terms forbid downloading. Turning on is your legal responsibility.
  // Local yt-dlp resolver (vps/resolver.py) running on the same server.
  'vps' => [
    'enabled'   => true,
    'endpoint'  => 'http://127.0.0.1:8787',          // loopback only
    'token'     => 'CHANGE_ME_SAME_AS_IGD_TOKEN',   // same value as IGD_TOKEN in the systemd service
    'platforms' => ['instagram','facebook','tiktok','twitter','pinterest','reddit','snapchat','threads','vimeo','dailymotion','tumblr','linkedin','twitch','telegram','likee','vk','imgur','ninegag','rumble','bluesky','streamable','soundcloud','bilibili','odysee'],
  ],
  'provider' => ['enabled' => false],               // optional external API mapping; see API-GUIDE.md (not needed on a VPS)
];
