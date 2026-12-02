<?php
declare(strict_types=1);
/** Public-side protection: maintenance mode and IP / country / link-word blocklists. Everything is controlled in Admin > Settings. */

/** One value per line (or comma separated). Lines starting with # are ignored. */
function guard_list(string $key): array {
  $out = [];
  foreach (preg_split('/[\r\n,]+/', setting($key, '')) ?: [] as $x) { $x = trim($x); if ($x !== '' && $x[0] !== '#') $out[] = $x; }
  return $out;
}
function guard_ip_blocked(string $ip): bool {
  foreach (guard_list('block_ips') as $r) { if (str_contains($r, '/') ? ip_in_cidr($ip, $r) : $ip === $r) return true; }
  return false;
}
function guard_country_blocked(): bool {
  $c = client_country(); if ($c === '') return false;
  foreach (guard_list('block_countries') as $x) if (strtoupper($x) === $c) return true;
  return false;
}
function guard_url_blocked(string $url): bool {
  $u = strtolower($url);
  foreach (guard_list('block_words') as $w) if ($w !== '' && str_contains($u, strtolower($w))) return true;
  return false;
}
function guard_maint_msg(): string {
  $m = trim(setting('maint_msg', ''));
  return $m !== '' ? $m : 'We are making the site better. Please come back in a little while.';
}
function guard_page(int $code, string $title, string $msg, int $retry = 0): void {
  http_response_code($code); header('Content-Type: text/html; charset=utf-8'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex, nofollow');
  if ($retry > 0) header('Retry-After: ' . $retry);
  header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self' data:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
  echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . e($title) . ' · ' . e(site_name()) . '</title>'
    . '<link rel="icon" href="/assets/img/fav.ico"><link rel="stylesheet" href="/assets/css/style.css?v=' . (int)@filemtime(__DIR__ . '/../assets/css/style.css') . '"></head>'
    . '<body class="maint"><main class="maint-card"><img src="/assets/img/logo.png" width="72" height="72" alt=""><h1>' . e($title) . '</h1><p>' . nl2br(e($msg)) . '</p><small>' . e(site_name()) . '</small></main></body></html>';
  exit;
}
/**
 * Call at the start of every public entry point. The admin panel is never blocked, and a logged-in admin always sees the live site
 * (so you can check it during maintenance). $api = true answers with JSON.
 */
function guard_public(string $route = '', bool $api = false): void {
  if (PHP_SAPI === 'cli' || in_array($route, ['robots.txt', 'ads.txt', 'app-ads.txt'], true) || !empty($_SESSION['a_id'])) return;
  $deny = function (int $code, string $err, string $title, string $msg, int $retry = 0) use ($api): void {
    if ($api) { http_response_code($code); if ($retry > 0) header('Retry-After: ' . $retry); echo json_encode(['success' => false, 'error' => $err, 'message' => $msg]); exit; }
    guard_page($code, $title, $msg, $retry);
  };
  if (guard_ip_blocked(client_ip()) || guard_country_blocked()) $deny(403, 'blocked', 'Access denied', 'Access from your network is not allowed.');
  if (setting('maint_on', '0') === '1') $deny(503, 'maintenance', 'Back soon', guard_maint_msg(), 600);
}
