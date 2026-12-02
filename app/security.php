<?php
declare(strict_types=1);
const PLATFORM_HOSTS = [
  'instagram' => ['instagram.com', 'instagr.am'], 'youtube' => ['youtube.com', 'youtu.be'], 'facebook' => ['facebook.com', 'fb.watch', 'fb.com'],
  'tiktok' => ['tiktok.com'], 'twitter' => ['twitter.com', 'x.com', 't.co'], 'pinterest' => ['pinterest.com', 'pin.it'], 'reddit' => ['reddit.com', 'redd.it'],
  'snapchat' => ['snapchat.com'], 'threads' => ['threads.net', 'threads.com'], 'vimeo' => ['vimeo.com'], 'dailymotion' => ['dailymotion.com', 'dai.ly'],
  'tumblr' => ['tumblr.com'], 'linkedin' => ['linkedin.com', 'lnkd.in'], 'twitch' => ['twitch.tv'], 'telegram' => ['t.me', 'telegram.me'],
  'likee' => ['likee.video', 'likee.com'], 'vk' => ['vk.com', 'vk.ru', 'vkvideo.ru'], 'imgur' => ['imgur.com'], 'ninegag' => ['9gag.com'],
  'rumble' => ['rumble.com'], 'bluesky' => ['bsky.app'], 'streamable' => ['streamable.com'], 'soundcloud' => ['soundcloud.com'],
  'bilibili' => ['bilibili.com', 'b23.tv'], 'odysee' => ['odysee.com'],
];
function host_platform(string $host): ?string {
  foreach (PLATFORM_HOSTS as $p => $list) foreach ($list as $d)
    if ($host === $d || str_ends_with($host, '.' . $d)) return $p;
  return null;
}
/** Validate a user URL. Returns ['platform'=>..,'url'=>normalized https URL] or ['error'=>code]. */
function parse_media_url(string $raw): array {
  $raw = trim($raw);
  if ($raw === '' || strlen($raw) > 2048 || preg_match('/[\x00-\x20\x7f]/', $raw)) return ['error' => 'invalid_url'];
  $p = parse_url($raw);
  if (!$p || empty($p['scheme']) || empty($p['host'])) return ['error' => 'invalid_url'];
  if (!in_array(strtolower($p['scheme']), ['http', 'https'], true)) return ['error' => 'invalid_url'];
  if (isset($p['user']) || isset($p['pass'])) return ['error' => 'invalid_url'];
  if (isset($p['port']) && !in_array((int)$p['port'], [80, 443], true)) return ['error' => 'invalid_url'];
  $host = strtolower(rtrim($p['host'], '.'));
  if (filter_var($host, FILTER_VALIDATE_IP) || str_contains($host, '[')) return ['error' => 'invalid_url'];
  $platform = host_platform($host);
  if (!$platform) return ['error' => 'unsupported_platform'];
  $url = 'https://' . $host . ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
  return ['platform' => $platform, 'url' => $url];
}
/** Resolve host to a public IPv4, or null if missing/private/reserved. */
function public_ip(string $host): ?string {
  $ips = @gethostbynamel($host) ?: [];
  if (!$ips) return null;
  foreach ($ips as $ip)
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return null;
  return $ips[0];
}
/**
 * SSRF-safe GET: https only, allowlisted hosts (initial + every redirect hop),
 * connection pinned to the validated IP (anti DNS-rebinding), size/time limits.
 * Returns ['code'=>int,'body'=>string,'final'=>string] or ['err'=>string].
 */
function safe_fetch(string $url, array $headers = [], int $max = 1500000): array {
  for ($hop = 0; $hop < 4; $hop++) {
    $v = parse_media_url($url);
    if (isset($v['error'])) return ['err' => 'blocked'];
    $url = $v['url'];
    $host = parse_url($url, PHP_URL_HOST);
    $ip = public_ip($host);
    if (!$ip) return ['err' => 'blocked'];
    $body = ''; $loc = null;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
      CURLOPT_RESOLVE => ["$host:443:$ip"], CURLOPT_FOLLOWLOCATION => false,
      CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4,
      CURLOPT_HTTPHEADER => array_merge(['Accept: text/html,application/json'], $headers),
      CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; IGDownBot/1.0)',
      CURLOPT_HEADERFUNCTION => function ($c, $h) use (&$loc) {
        if (stripos($h, 'location:') === 0) $loc = trim(substr($h, 9));
        return strlen($h);
      },
      CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$body, $max) {
        $body .= $d; return strlen($body) > $max ? 0 : strlen($d);
      },
    ]);
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_errno($ch);
    curl_close($ch);
    if (in_array($code, [301, 302, 303, 307, 308], true) && $loc) {
      $url = preg_match('#^https?://#i', $loc) ? $loc : 'https://' . $host . '/' . ltrim($loc, '/');
      continue;
    }
    if ($cerr && $code === 0) return ['err' => 'network'];
    return ['code' => $code, 'body' => $body, 'final' => $url];
  }
  return ['err' => 'too_many_redirects'];
}
function only_https(?string $u): ?string {
  if (!is_string($u)) return null;
  $p = parse_url(trim($u));
  return ($p && ($p['scheme'] ?? '') === 'https' && !empty($p['host']) && !isset($p['user'])) ? trim($u) : null;
}
function dig($arr, string $path) {
  if ($path === '') return $arr;
  foreach (explode('.', $path) as $k) { if (!is_array($arr) || !array_key_exists($k, $arr)) return null; $arr = $arr[$k]; }
  return $arr;
}
