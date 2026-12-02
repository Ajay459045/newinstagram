<?php
declare(strict_types=1);
const ROOT = __DIR__ . '/..';
$cfgFile = __DIR__ . '/config.php';
// Not installed yet: send visitors to the web installer (only while the installer folder still exists).
if (!is_file($cfgFile) && PHP_SAPI !== 'cli' && !defined('IGD_INSTALLER') && is_file(__DIR__ . '/../install/index.php')) {
  header('Location: /install/', true, 302); exit;
}
$GLOBALS['CFG'] = is_file($cfgFile) ? require $cfgFile : require __DIR__ . '/config.example.php';
function cfg(string $k, $d = null) { return $GLOBALS['CFG'][$k] ?? $d; }
function e(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function base_url(): string {
  $b = rtrim((string)cfg('base_url', ''), '/');
  if ($b !== '') return $b;
  $h = $_SERVER['HTTP_HOST'] ?? 'localhost';
  return 'https://' . (preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $h) ? $h : 'localhost');
}
function log_line(string $m): void {
  $f = ROOT . '/storage/app.log';
  if (is_file($f) && filesize($f) > 500000) @unlink($f);
  @file_put_contents($f, gmdate('c') . ' ' . substr(preg_replace('/[\r\n]+/', ' ', $m), 0, 300) . "\n", FILE_APPEND | LOCK_EX);
}
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
  session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
  @session_start();
}
function csrf_token(): string {
  if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
  return $_SESSION['csrf'];
}
function csrf_ok(?string $t): bool { return is_string($t) && !empty($_SESSION['csrf']) && hash_equals($_SESSION['csrf'], $t); }
/** Cloudflare's published proxy ranges. Their CF-Connecting-IP / CF-IPCountry headers are trusted ONLY when the request really comes from one of them. */
const CF_RANGES = ['173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
  '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
  '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32'];
function ip_in_cidr(string $ip, string $cidr): bool {
  $parts = explode('/', $cidr, 2); $a = @inet_pton($ip); $b = @inet_pton($parts[0]);
  if ($a === false || $b === false || strlen($a) !== strlen($b)) return false;
  $bits = isset($parts[1]) ? (int)$parts[1] : strlen($a) * 8; $full = intdiv($bits, 8); $rem = $bits % 8;
  if ($full > 0 && substr($a, 0, $full) !== substr($b, 0, $full)) return false;
  if ($rem > 0 && $full < strlen($a)) { $mask = (0xFF << (8 - $rem)) & 0xFF; if ((ord($a[$full]) & $mask) !== (ord($b[$full]) & $mask)) return false; }
  return true;
}
function from_cloudflare(): bool {
  static $r = null; if ($r !== null) return $r;
  $ra = $_SERVER['REMOTE_ADDR'] ?? ''; $r = false;
  foreach (CF_RANGES as $c) if (ip_in_cidr($ra, $c)) { $r = true; break; }
  return $r;
}
/** The visitor's real IP (behind Cloudflare too). */
function client_ip(): string {
  static $ip = null; if ($ip !== null) return $ip;
  $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
  $h = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? '';
  if (PHP_SAPI !== 'cli' && $h !== '' && filter_var($h, FILTER_VALIDATE_IP) && from_cloudflare()) $ip = $h;
  return $ip;
}
/** Two-letter country from Cloudflare, or ''. */
function client_country(): string {
  $c = strtoupper((string)($_SERVER['HTTP_CF_IPCOUNTRY'] ?? ''));
  return (PHP_SAPI !== 'cli' && preg_match('/^[A-Z]{2}$/', $c) && from_cloudflare()) ? $c : '';
}
/** File-based fixed-window limiter. Returns true if allowed. */
function rate_limit(string $bucket, ?string $ip = null, ?string $dir = null): bool {
  [$max, $win] = (cfg('rate_limit', []))[$bucket] ?? [10, 60];
  if ($bucket === 'resolve') { $m = (int)setting('rl_max', '0'); $w = (int)setting('rl_win', '0'); if ($m > 0) $max = $m; if ($w > 0) $win = $w; }   // Admin > Settings > Security
  $dir = $dir ?? ROOT . '/storage/ratelimit';
  if (!is_dir($dir)) return true;
  $f = $dir . '/' . $bucket . '_' . hash('sha256', $ip ?? client_ip()) . '.json';
  $fh = @fopen($f, 'c+'); if (!$fh) return true;
  flock($fh, LOCK_EX);
  $d = json_decode((string)stream_get_contents($fh), true) ?: ['t' => time(), 'n' => 0];
  if (time() - $d['t'] >= $win) $d = ['t' => time(), 'n' => 0];
  $d['n']++;
  ftruncate($fh, 0); rewind($fh); fwrite($fh, json_encode($d));
  flock($fh, LOCK_UN); fclose($fh);
  if (mt_rand(1, 200) === 1) foreach (glob($dir . '/*.json') ?: [] as $o) if (filemtime($o) < time() - 3600) @unlink($o);
  return $d['n'] <= $max;
}
require __DIR__ . '/security.php';
require __DIR__ . '/db.php';
require __DIR__ . '/i18n.php';
require __DIR__ . '/Resolver.php';
require __DIR__ . '/guard.php';
require __DIR__ . '/stats.php';
