<?php
declare(strict_types=1);
/** Lazy PDO connection. If the DB is missing/unreachable the public site still works with built-in defaults. */
function db(): ?PDO {
  static $pdo = false;
  if ($pdo !== false) return $pdo;
  // The local Windows preview uses the resolver directly and normally has no
  // MySQL service running. Avoid a connection timeout on every page request;
  // production installations keep their normal database behaviour.
  if (getenv('IGD_LOCAL_DEV') === '1') return $pdo = null;
  $c = cfg('db', []);
  if (empty($c['name'])) return $pdo = null;
  try {
    $pdo = new PDO('mysql:host=' . ($c['host'] ?? '127.0.0.1') . ';dbname=' . $c['name'] . ';charset=utf8mb4', $c['user'] ?? '', $c['pass'] ?? '', [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_TIMEOUT => 3]);
  } catch (Throwable $e) { log_line('db connect failed'); $pdo = null; }
  return $pdo;
}
function dbrows(string $sql, array $p = []): array {
  $d = db(); if (!$d) return [];
  try { $s = $d->prepare($sql); $s->execute($p); return $s->fetchAll(); } catch (Throwable $e) { log_line('db query failed'); return []; }
}
function dbexec(string $sql, array $p = []): bool {
  $d = db(); if (!$d) return false;
  try { return $d->prepare($sql)->execute($p); } catch (Throwable $e) { log_line('db exec failed'); return false; }
}
function setting(string $k, string $d = ''): string {
  static $all = null;
  if ($all === null) { $all = []; foreach (dbrows('SELECT k, v FROM settings') as $r) $all[$r['k']] = (string)$r['v']; }
  return $all[$k] ?? $d;
}
function site_name(): string { return setting('site_name', (string)cfg('site_name', 'IGDown')); }
function page_row(string $slug): ?array {
  static $all = null;
  if ($all === null) { $all = []; foreach (dbrows('SELECT * FROM pages') as $r) $all[$r['slug']] = $r; }
  return $all[$slug] ?? null;
}
function platform_on(string $key): bool {
  static $off = null;
  if ($off === null) { $off = []; foreach (dbrows('SELECT pkey FROM platforms WHERE enabled = 0') as $r) $off[$r['pkey']] = true; }
  return !isset($off[$key]);
}
function ad_rows(): array {
  static $a = null;
  if ($a === null) { $a = []; if (setting('ads_enabled', '0') === '1') foreach (dbrows('SELECT slot, code FROM ad_slots WHERE enabled = 1') as $r) if (trim((string)$r['code']) !== '') $a[$r['slot']] = (string)$r['code']; }
  return $a;
}
/** Print an ad slot (admin-controlled raw HTML/JS from the ad network). */
function ad(string $slot): void { $a = ad_rows(); if (isset($a[$slot])) echo '<div class="ad" aria-label="Advertisement">' . $a[$slot] . '</div>'; }
/** Head code (AdSense auto-ads script, site verification meta...). Printed raw inside <head>: only head-safe tags are kept, ad units (<ins>, <div>) are removed. */
function ad_head(): void {
  $c = ad_rows()['head_code'] ?? ''; if ($c === '') return;
  $c = (string)preg_replace(['~<(ins|div|iframe|img)\b.*?</\1>~is', '~<script\b(?![^>]*\bsrc=)[^>]*>[^<]*adsbygoogle\s*=[^<]*</script>~is'], '', $c);
  echo $c;
}
function render_body(string $t): string {
  $out = '';
  foreach (preg_split('/\R{2,}/', trim($t)) ?: [] as $b) {
    $b = trim($b); if ($b === '') continue;
    $lines = preg_split('/\R/', $b) ?: [];
    if (str_starts_with($lines[0], '## ')) { $out .= '<h2>' . e(substr(array_shift($lines), 3)) . '</h2>'; if (!$lines) continue; $b = trim(implode("\n", $lines)); if ($b === '') continue; $lines = preg_split('/\R/', $b) ?: []; }
    if (str_starts_with($lines[0], '- ')) { $out .= '<ul class="ticks">'; foreach ($lines as $l) $out .= '<li>' . e(ltrim(substr($l, 2))) . '</li>'; $out .= '</ul>'; }
    else $out .= '<p>' . nl2br(e($b)) . '</p>';
  }
  return $out;
}
