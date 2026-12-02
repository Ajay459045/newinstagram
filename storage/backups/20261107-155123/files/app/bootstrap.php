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
function client_ip(): string { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }
/** File-based fixed-window limiter. Returns true if allowed. */
function rate_limit(string $bucket, ?string $ip = null, ?string $dir = null): bool {
  [$max, $win] = (cfg('rate_limit', []))[$bucket] ?? [10, 60];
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
