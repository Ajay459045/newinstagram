<?php
declare(strict_types=1);
/**
 * Database backup / restore in plain PHP (no mysqldump, no shell functions). Files live in storage/db-backups (never public).
 * The statistics table (events) and the login-attempt log are not included: they are large and not worth restoring.
 */
const DBB_SKIP = ['events', 'login_attempts'];
const DBB_MARK = '-- IGDown database backup';
function dbb_version(): string { $v = is_file(ROOT . '/VERSION') ? trim((string)@file_get_contents(ROOT . '/VERSION')) : ''; return preg_match('/^\d+(\.\d+){1,3}$/', $v) ? $v : '1.0.0'; }
function dbb_h(int $b): string { return $b >= 1048576 ? number_format($b / 1048576, 1) . ' MB' : ($b >= 1024 ? number_format($b / 1024, 1) . ' KB' : $b . ' B'); }
function dbb_dir(): string { return ROOT . '/storage/db-backups'; }
function dbb_name_ok(string $n): bool { return (bool)preg_match('/^igdown-\d{8}-\d{6}(-[a-z]{3,14})?\.sql(\.gz)?$/', $n); }
function dbb_keep(): int { $k = (int)setting('backup_keep', '7'); return in_array($k, [3, 7, 14, 30], true) ? $k : 7; }

/** @return array{0:bool,1:string,2:string} [ok, message, file name] */
function dbb_create(string $label = 'manual'): array {
  if (function_exists('set_time_limit')) @set_time_limit(300);
  $pdo = db(); if (!$pdo) return [false, 'The database is not connected.', ''];
  $dir = dbb_dir();
  if (!is_dir($dir) && !@mkdir($dir, 0750, true)) return [false, 'Cannot create storage/db-backups. In Terminal run: chown -R www-data:www-data ' . (realpath(ROOT) ?: ROOT), ''];
  $label = preg_replace('/[^a-z]/', '', strtolower($label)) ?: 'manual';
  $gz = function_exists('gzopen'); $name = 'igdown-' . date('Ymd-His') . '-' . substr($label, 0, 14) . '.sql' . ($gz ? '.gz' : '');
  $path = $dir . '/' . $name; $tmp = $path . '.part';
  $fh = $gz ? @gzopen($tmp, 'wb6') : @fopen($tmp, 'wb');
  if (!$fh) return [false, 'Cannot write the backup file.', ''];
  $w = function (string $s) use ($fh, $gz): void { $gz ? gzwrite($fh, $s) : fwrite($fh, $s); };
  try {
    $w(DBB_MARK . "\n-- created " . gmdate('c') . " UTC\n-- version " . dbb_version() . "\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
    $tables = [];
    foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM) as $r) $tables[] = (string)$r[0];
    $rows = 0;
    foreach ($tables as $t) {
      if (in_array($t, DBB_SKIP, true)) continue;
      $q = '`' . str_replace('`', '``', $t) . '`';
      $c = $pdo->query('SHOW CREATE TABLE ' . $q)->fetch(PDO::FETCH_NUM);
      $w("DROP TABLE IF EXISTS $q;\n" . preg_replace('/\s+/', ' ', (string)$c[1]) . ";\n");
      $st = $pdo->query('SELECT * FROM ' . $q); $batch = [];
      while (($r = $st->fetch(PDO::FETCH_NUM)) !== false) {
        $batch[] = '(' . implode(',', array_map(fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v), $r)) . ')'; $rows++;
        if (count($batch) >= 50) { $w("INSERT INTO $q VALUES " . implode(',', $batch) . ";\n"); $batch = []; }
      }
      if ($batch) $w("INSERT INTO $q VALUES " . implode(',', $batch) . ";\n");
    }
    $w("SET FOREIGN_KEY_CHECKS=1;\n-- end\n");
  } catch (Throwable $e) {
    $gz ? @gzclose($fh) : @fclose($fh); @unlink($tmp); log_line('db backup failed: ' . get_class($e));
    return [false, 'Backup failed: ' . substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 140), ''];
  }
  $gz ? gzclose($fh) : fclose($fh);
  if (!@rename($tmp, $path)) { @unlink($tmp); return [false, 'Cannot save the backup file.', '']; }
  @chmod($path, 0640);
  dbb_prune();
  return [true, 'Backup saved: ' . $name . ' (' . $rows . ' rows, ' . dbb_h((int)@filesize($path)) . ').', $name];
}
/** @return array<int, array{name:string,size:int,time:int}> newest first */
function dbb_list(): array {
  $out = [];
  foreach (glob(dbb_dir() . '/igdown-*.sql*') ?: [] as $f) { $n = basename($f); if (dbb_name_ok($n)) $out[] = ['name' => $n, 'size' => (int)filesize($f), 'time' => (int)filemtime($f)]; }
  usort($out, fn($a, $b) => $b['time'] <=> $a['time'] ?: strcmp($b['name'], $a['name']));
  return $out;
}
function dbb_prune(): void {
  $all = array_values(array_filter(dbb_list(), fn($x) => !str_contains($x['name'], '-before')));   // pre-restore safety copies are kept separately
  foreach (array_slice($all, dbb_keep()) as $x) @unlink(dbb_dir() . '/' . $x['name']);
  $safe = array_values(array_filter(dbb_list(), fn($x) => str_contains($x['name'], '-before')));
  foreach (array_slice($safe, 3) as $x) @unlink(dbb_dir() . '/' . $x['name']);
}
/** @return array{0:bool,1:string} */
function dbb_restore(string $name): array {
  if (function_exists('set_time_limit')) @set_time_limit(600);
  if (!dbb_name_ok($name) || !is_file(dbb_dir() . '/' . $name)) return [false, 'Backup file not found.'];
  $pdo = db(); if (!$pdo) return [false, 'The database is not connected.'];
  $path = dbb_dir() . '/' . $name; $gz = str_ends_with($name, '.gz');
  if ($gz && !function_exists('gzopen')) return [false, 'This server cannot read .gz files (zlib missing).'];
  $fh = $gz ? @gzopen($path, 'rb') : @fopen($path, 'rb'); if (!$fh) return [false, 'Cannot read the backup file.'];
  $first = trim((string)($gz ? gzgets($fh) : fgets($fh)));
  if ($first !== DBB_MARK) { $gz ? gzclose($fh) : fclose($fh); return [false, 'This is not an IGDown backup file.'];}
  [$ok, $m] = dbb_create('before');            // safety copy of the current data first
  if (!$ok) { $gz ? gzclose($fh) : fclose($fh); return [false, 'Restore cancelled, a safety backup could not be made: ' . $m]; }
  $n = 0;
  try {
    while (($line = $gz ? gzgets($fh) : fgets($fh)) !== false) {
      $line = trim((string)$line); if ($line === '' || str_starts_with($line, '--')) continue;
      $pdo->exec($line); $n++;
    }
  } catch (Throwable $e) {
    $gz ? gzclose($fh) : fclose($fh); log_line('db restore failed: ' . get_class($e));
    return [false, 'Restore stopped: ' . substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 140) . '. A safety copy of your data from before is in the list.'];
  }
  $gz ? gzclose($fh) : fclose($fh);
  return [true, 'Restored from ' . $name . ' (' . $n . ' statements). A safety copy of the previous data was kept.'];
}
