<?php
declare(strict_types=1);
/** Usage statistics for Admin > Analytics. One small row per lookup (no names, no full IPs). Rows older than 90 days are removed automatically. */

function stats_sql(): string {
  return "CREATE TABLE IF NOT EXISTS events (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, ts DATETIME NOT NULL, platform VARCHAR(30) NOT NULL DEFAULT '', ok TINYINT(1) NOT NULL DEFAULT 0, err VARCHAR(30) NOT NULL DEFAULT '', country CHAR(2) NOT NULL DEFAULT '', link VARCHAR(190) NOT NULL DEFAULT '', vid CHAR(12) NOT NULL DEFAULT '', KEY k_ts (ts), KEY k_pf (platform, ts)) DEFAULT CHARSET=utf8mb4";
}
function stats_link(string $url): string {
  $p = parse_url($url); if (!$p || empty($p['host'])) return '';
  return mb_substr(strtolower((string)$p['host']) . rtrim((string)($p['path'] ?? ''), '/'), 0, 190);
}
/** Record one lookup. Never throws: statistics must never break a download. */
function stats_record(array $r, string $rawUrl = ''): void {
  try {
    $d = db(); if (!$d) return;
    $v = parse_media_url($rawUrl);
    $vid = substr(hash('sha256', client_ip() . '|' . gmdate('Y-m-d') . '|' . (string)((cfg('vps', []))['token'] ?? 'igd')), 0, 12);
    $p = [!empty($r['success']) ? 1 : 0, mb_substr((string)($r['error'] ?? ''), 0, 30), client_country(), isset($v['url']) ? stats_link((string)$v['url']) : '', $vid, mb_substr((string)($r['platform'] ?? ($v['platform'] ?? '')), 0, 30)];
    $sql = 'INSERT INTO events (ts, ok, err, country, link, vid, platform) VALUES (NOW(), ?, ?, ?, ?, ?, ?)';
    try { $d->prepare($sql)->execute($p); }
    catch (PDOException $e) { if (($e->errorInfo[0] ?? '') === '42S02') { $d->exec(stats_sql()); $d->prepare($sql)->execute($p); } else throw $e; }
    if (mt_rand(1, 300) === 1) $d->exec('DELETE FROM events WHERE ts < (NOW() - INTERVAL 90 DAY)');
  } catch (Throwable $e) { log_line('stats failed: ' . get_class($e)); }
}
function stats_where(int $days): string { return 'ts >= (NOW() - INTERVAL ' . max(1, min(90, $days)) . ' DAY)'; }
function stats_summary(int $days): array {
  $r = dbrows('SELECT COUNT(*) AS n, COALESCE(SUM(ok), 0) AS ok, COUNT(DISTINCT vid) AS v FROM events WHERE ' . stats_where($days))[0] ?? [];
  return ['n' => (int)($r['n'] ?? 0), 'ok' => (int)($r['ok'] ?? 0), 'v' => (int)($r['v'] ?? 0)];
}
/** @return array<string, array{0:int,1:int}> day => [requests, successful], every day of the range present */
function stats_by_day(int $days): array {
  $days = max(1, min(90, $days)); $out = [];
  for ($i = $days - 1; $i >= 0; $i--) $out[date('Y-m-d', strtotime('-' . $i . ' day'))] = [0, 0];
  foreach (dbrows('SELECT DATE(ts) AS d, COUNT(*) AS n, COALESCE(SUM(ok), 0) AS ok FROM events WHERE ' . stats_where($days) . ' GROUP BY DATE(ts)') as $r)
    if (isset($out[$r['d']])) $out[$r['d']] = [(int)$r['n'], (int)$r['ok']];
  return $out;
}
function stats_group(string $col, int $days, int $limit = 10): array {
  if (!in_array($col, ['platform', 'country', 'err'], true)) return [];
  $extra = $col === 'country' ? " AND country <> ''" : ($col === 'err' ? " AND err <> ''" : '');
  return dbrows('SELECT ' . $col . ' AS k, COUNT(*) AS n, COALESCE(SUM(ok), 0) AS ok FROM events WHERE ' . stats_where($days) . $extra . ' GROUP BY ' . $col . ' ORDER BY n DESC LIMIT ' . max(1, min(50, $limit)));
}
function stats_top_links(int $days, int $limit = 15): array {
  return dbrows("SELECT link, COUNT(*) AS n, COALESCE(SUM(ok), 0) AS ok FROM events WHERE " . stats_where($days) . " AND link <> '' GROUP BY link ORDER BY n DESC LIMIT " . max(1, min(50, $limit)));
}
function stats_recent_failures(int $limit = 20): array {
  return dbrows("SELECT ts, platform, err, link, country FROM events WHERE ok = 0 AND link <> '' ORDER BY id DESC LIMIT " . max(1, min(100, $limit)));
}
