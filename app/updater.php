<?php
declare(strict_types=1);
/**
 * Admin > Update.  Upload a zip with new / changed site files -> every check runs first -> only if all pass it is applied,
 * with an automatic backup and an automatic rollback if anything goes wrong. A one-click restore keeps the last backups.
 * Pure PHP: no ZipArchive, no exec/shell functions (so it works with aaPanel / hardened PHP).
 * Never touched by an update: app/config.php, storage/, install/.
 *
 * Zip layout = the site folder layout (index.php, app/..., assets/...). Optional update.json in the zip:
 *   {"version":"1.2.0","notes":"What changed","min_php":"8.1","delete":["app/old-file.php"]}
 * Optional file VERSION (e.g. 1.2.0) is written to the site and shown on the Update page.
 */
const UPD_MAX_ZIP = 50 * 1048576;
const UPD_MAX_FILES = 3000;
const UPD_MAX_FILE = 30 * 1048576;
const UPD_MAX_TOTAL = 200 * 1048576;
const UPD_KEEP = 8;
const UPD_DIRS = ['app', 'api', 'assets', 'database', 'deploy', 'tools', 'vps'];
const UPD_EXT = ['php', 'css', 'js', 'json', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'svg', 'ico', 'woff', 'woff2', 'txt', 'md', 'sql', 'py', 'sh', 'service', 'conf', 'xml', 'webmanifest', 'htaccess', 'html'];
const UPD_CORE = ['index.php', 'app/bootstrap.php', 'app/layout.php', 'app/admin.php', 'app/db.php', 'app/security.php', 'app/updater.php'];

// ------------------------------------------------------------------ small helpers
function upd_h(int $b): string {
  if ($b >= 1048576) return number_format($b / 1048576, 1) . ' MB';
  if ($b >= 1024) return number_format($b / 1024, 1) . ' KB';
  return $b . ' B';
}
function upd_ini_bytes(string $v): int {
  $v = trim($v); if ($v === '') return 0; $n = (int)$v; $u = strtolower(substr($v, -1));
  return $u === 'g' ? $n * 1073741824 : ($u === 'm' ? $n * 1048576 : ($u === 'k' ? $n * 1024 : $n));
}
function upd_version(): string {
  $f = ROOT . '/VERSION'; $v = is_file($f) ? trim((string)@file_get_contents($f)) : '';
  return preg_match('/^\d+(\.\d+){1,3}$/', $v) ? $v : '1.0.0';
}
function upd_pending(): string { return ROOT . '/storage/update/pending.zip'; }
function upd_rm(string $d): void {
  if (!is_dir($d)) return;
  foreach (scandir($d) ?: [] as $x) { if ($x === '.' || $x === '..') continue; $p = $d . '/' . $x; if (is_dir($p) && !is_link($p)) upd_rm($p); else @unlink($p); }
  @rmdir($d);
}
function upd_reset_cache(): void { if (function_exists('opcache_reset')) @opcache_reset(); }
function upd_pw_ok(array $user, string $pw): string {   // '' = correct, otherwise the error text
  if (a_throttled((string)$user['username'])) return 'Too many wrong passwords. Try again in 15 minutes.';
  $row = dbrows('SELECT pass_hash FROM admin_users WHERE id = ?', [$user['id']])[0] ?? null;
  if ($row && strlen($pw) <= 1024 && password_verify($pw, $row['pass_hash'])) return '';
  dbexec('INSERT INTO login_attempts (ip_hash, username) VALUES (?, ?)', [hash('sha256', client_ip()), (string)$user['username']]);
  return 'Password is wrong.';
}

// ------------------------------------------------------------------ zip reader (no ZipArchive needed)
/** @return array{0: ?array, 1: string} [entries, error] */
function upd_zip_index(string $file): array {
  $size = (int)@filesize($file);
  if ($size < 22) return [null, 'The file is too small to be a zip.'];
  $fh = @fopen($file, 'rb'); if (!$fh) return [null, 'The uploaded file cannot be read.'];
  $tail = min($size, 65557); fseek($fh, $size - $tail); $buf = (string)fread($fh, $tail);
  $p = strrpos($buf, "PK\x05\x06");
  if ($p === false || strlen($buf) - $p < 22) { fclose($fh); return [null, 'This is not a valid zip file.']; }
  $e = unpack('vdisk/vcddisk/ventries/vtotal/Vcdsize/Vcdoff', substr($buf, $p + 4, 16));
  if ($e['total'] === 0xFFFF || $e['cdoff'] === 0xFFFFFFFF) { fclose($fh); return [null, 'Zip64 archives are not supported. Make a normal zip.']; }
  if ($e['total'] > UPD_MAX_FILES * 2 || $e['cdsize'] > 20 * 1048576 || $e['cdoff'] + $e['cdsize'] > $size) { fclose($fh); return [null, 'The zip index looks damaged or too large.']; }
  fseek($fh, $e['cdoff']); $cd = (string)fread($fh, $e['cdsize']); fclose($fh);
  $out = []; $o = 0; $len = strlen($cd);
  for ($i = 0; $i < $e['total']; $i++) {
    if ($o + 46 > $len || substr($cd, $o, 4) !== "PK\x01\x02") return [null, 'The zip index looks damaged.'];
    $h = unpack('Vsig/vmade/vneed/vflags/vmethod/vtime/vdate/Vcrc/Vcsize/Vsize/vnlen/velen/vclen/vdisk/vint/Vext/Voff', substr($cd, $o, 46));
    $name = substr($cd, $o + 46, $h['nlen']);
    $o += 46 + $h['nlen'] + $h['elen'] + $h['clen'];
    $out[] = ['name' => $name, 'flags' => $h['flags'], 'method' => $h['method'], 'crc' => $h['crc'], 'csize' => $h['csize'], 'size' => $h['size'], 'off' => $h['off']];
  }
  return [$out, ''];
}
/** @param resource $fh */
function upd_zip_read($fh, array $en): ?string {
  fseek($fh, $en['off']); $h = (string)fread($fh, 30);
  if (strlen($h) < 30 || substr($h, 0, 4) !== "PK\x03\x04") return null;
  $l = unpack('vnlen/velen', substr($h, 26, 4));
  fseek($fh, $en['off'] + 30 + $l['nlen'] + $l['elen']);
  $raw = $en['csize'] > 0 ? (string)fread($fh, $en['csize']) : '';
  if (strlen($raw) !== $en['csize']) return null;
  if ($en['method'] === 0) $out = $raw;
  else { $out = $en['size'] > 0 ? @gzinflate($raw, $en['size']) : ''; if ($out === false) return null; }
  if (strlen($out) !== $en['size'] || (crc32($out) & 0xFFFFFFFF) !== $en['crc']) return null;
  return $out;
}
/** Clean, safe relative path or null. */
function upd_clean_path(string $n): ?string {
  if ($n === '' || strlen($n) > 200 || strpbrk($n, "\\\0:") !== false || $n[0] === '/') return null;
  if (preg_match('/[\x00-\x1f\x7f]/', $n)) return null;
  $segs = explode('/', rtrim($n, '/')); $clean = [];
  foreach ($segs as $s) {
    if ($s === '' || $s === '.') continue;
    if ($s === '..') return null;
    if ($s[0] === '.' && $s !== '.htaccess') return null;
    $clean[] = $s;
  }
  return $clean ? implode('/', $clean) : null;
}
function upd_path_allowed(string $p): bool {
  $segs = explode('/', $p); $base = end($segs); $ext = strtolower((string)pathinfo($base, PATHINFO_EXTENSION));
  $extOk = in_array($ext, UPD_EXT, true) || $base === '.htaccess';
  if (count($segs) === 1) return $extOk || $base === 'VERSION';
  return in_array($segs[0], UPD_DIRS, true) && $extOk;
}
function upd_is_skipped(string $p): ?string {
  if ($p === 'app/config.php' || $p === 'app/config.php.tmp') return 'your settings file is never overwritten';
  if (str_starts_with($p, 'storage/')) return 'the storage folder is never touched';
  if (str_starts_with($p, 'install/')) return 'the installer is not part of updates';
  if ($p === 'update.json') return 'update notes (read, not installed)';
  return null;
}

// ------------------------------------------------------------------ analysis: every check, nothing is changed
function upd_analyze(string $zip): array {
  $R = ['ok' => false, 'checks' => [], 'plan' => [], 'delete' => [], 'skipped' => [], 'entries' => [], 'meta' => [], 'schema' => false, 'total' => 0, 'counts' => ['new' => 0, 'changed' => 0, 'same' => 0]];
  $fail = false;
  $add = function (string $st, string $tx) use (&$R, &$fail): void { $R['checks'][] = [$st, $tx]; if ($st === 'fail') $fail = true; };
  $done = function () use (&$R): array { $R['ok'] = false; return $R; };   // early exits are always failures

  $zsize = (int)@filesize($zip);
  if ($zsize > UPD_MAX_ZIP) { $add('fail', 'The zip is bigger than ' . upd_h(UPD_MAX_ZIP) . '.'); return $done(); }
  [$idx, $err] = upd_zip_index($zip);
  if ($idx === null) { $add('fail', $err); return $done(); }
  if (count($idx) === 0) { $add('fail', 'The zip is empty.'); return $done(); }
  if (count($idx) > UPD_MAX_FILES) { $add('fail', 'The zip has more than ' . UPD_MAX_FILES . ' files.'); return $done(); }

  // normalise names, drop folder entries, strip one common top folder (e.g. "igdown/")
  $files = []; $bad = [];
  foreach ($idx as $en) {
    if (str_ends_with($en['name'], '/')) continue;
    if (str_starts_with($en['name'], '__MACOSX/') || preg_match('~(^|/)(\.DS_Store|Thumbs\.db)$~', $en['name'])) continue;   // junk added by Mac/Windows zip tools
    if (($en['flags'] & 1) !== 0) { $add('fail', 'The zip is password protected. Make a zip without a password.'); return $done(); }
    if (!in_array($en['method'], [0, 8], true)) { $add('fail', 'Unsupported zip compression. Use a normal zip.'); return $done(); }
    $p = upd_clean_path($en['name']);
    if ($p === null) { $bad[] = $en['name']; continue; }
    $en['path'] = $p; $files[] = $en;
  }
  if ($bad) { $add('fail', 'Unsafe file path in the zip (e.g. "' . substr($bad[0], 0, 80) . '"). Nothing was changed.'); return $done(); }
  $hasRoot = false; foreach ($files as $f) if ($f['path'] === 'index.php' || $f['path'] === 'app/bootstrap.php') $hasRoot = true;
  if (!$hasRoot && $files) {
    $first = explode('/', $files[0]['path'])[0]; $same = true;
    foreach ($files as $f) if (explode('/', $f['path'])[0] !== $first || !str_contains($f['path'], '/')) { $same = false; break; }
    if ($same) foreach ($files as &$f) $f['path'] = substr($f['path'], strlen($first) + 1);
    unset($f);
  }
  $tot = 0; $big = false; foreach ($files as $f) { $tot += $f['size']; if ($f['size'] > UPD_MAX_FILE) $big = true; }
  $R['total'] = $tot;
  if ($big || $tot > UPD_MAX_TOTAL) { $add('fail', 'The files inside are too large (limit ' . upd_h(UPD_MAX_TOTAL) . ' unpacked).'); return $done(); }
  $add('ok', 'Zip file is valid: ' . count($files) . ' files, ' . upd_h($zsize) . '.');

  // classify
  $use = []; $unexpected = [];
  foreach ($files as $f) {
    if ($why = upd_is_skipped($f['path'])) { $R['skipped'][] = [$f['path'], $why]; if ($f['path'] === 'update.json') $R['meta_en'] = $f; continue; }
    if (!upd_path_allowed($f['path'])) { $unexpected[] = $f['path']; continue; }
    $use[$f['path']] = $f;
  }
  if ($unexpected) { $add('fail', 'File type or folder not allowed: ' . implode(', ', array_slice($unexpected, 0, 4)) . (count($unexpected) > 4 ? ' …' : '') . '. Only site files (php, css, js, images, sql…) in the site folders are accepted.'); return $done(); }
  $add('ok', 'All file paths are safe and all file types are allowed.');

  // read every file once: integrity (CRC), changed or not, PHP syntax
  $fh = @fopen($zip, 'rb'); if (!$fh) { $add('fail', 'Cannot reopen the uploaded zip.'); return $done(); }
  $meta = [];
  if (isset($R['meta_en'])) {
    $j = upd_zip_read($fh, $R['meta_en']); $d = $j !== null ? json_decode($j, true) : null;
    if (is_array($d)) $meta = $d; else $add('warn', 'update.json could not be read and was ignored.');
  }
  $syntaxOn = function_exists('token_get_all'); $syntaxN = 0; $syntaxBad = []; $corrupt = [];
  foreach ($use as $path => $f) {
    $data = upd_zip_read($fh, $f);
    if ($data === null) { $corrupt[] = $path; continue; }
    $cur = ROOT . '/' . $path; $status = 'new';
    if (is_file($cur)) $status = (filesize($cur) === strlen($data) && sha1_file($cur) === sha1($data)) ? 'same' : 'changed';
    if ($path === 'VERSION' && preg_match('/^\d+(\.\d+){1,3}$/', trim($data))) $meta['version'] = trim($data);
    if ($syntaxOn && $status !== 'same' && str_ends_with($path, '.php')) {
      $syntaxN++;
      try { token_get_all($data, TOKEN_PARSE); } catch (Throwable $e) { $syntaxBad[] = $path . ' (line ' . (int)$e->getLine() . ')'; }
    }
    if ($path === 'database/schema.sql' && $status !== 'same') $R['schema'] = true;
    $R['counts'][$status]++;
    $R['plan'][] = ['path' => $path, 'status' => $status, 'size' => strlen($data)];
    $R['entries'][$path] = $f;
  }
  fclose($fh);
  if ($corrupt) { $add('fail', 'The zip is damaged (bad checksum): ' . implode(', ', array_slice($corrupt, 0, 3)) . '. Upload again.'); return $done(); }
  $add('ok', 'Every file is complete and not damaged.');
  if ($syntaxBad) $add('fail', 'PHP code error, the update would break the site: ' . implode(', ', array_slice($syntaxBad, 0, 3)) . '.');
  elseif ($syntaxOn) $add('ok', 'PHP code check passed (' . $syntaxN . ' changed PHP file' . ($syntaxN === 1 ? '' : 's') . ').');
  else $add('warn', 'PHP code check skipped (the tokenizer extension is not installed).');

  // deletes requested by update.json
  foreach ((array)($meta['delete'] ?? []) as $d) {
    $p = is_string($d) ? upd_clean_path($d) : null;
    if ($p === null || !upd_path_allowed($p) || upd_is_skipped($p) || in_array($p, UPD_CORE, true)) { $add('warn', 'Ignored an unsafe delete entry in update.json.'); continue; }
    if (is_file(ROOT . '/' . $p)) $R['delete'][] = $p;
  }
  $R['meta'] = ['version' => (string)($meta['version'] ?? ''), 'notes' => mb_substr((string)($meta['notes'] ?? ''), 0, 600), 'min_php' => (string)($meta['min_php'] ?? '')];

  // server side
  if ($R['meta']['min_php'] !== '' && version_compare(PHP_VERSION, $R['meta']['min_php'], '<')) $add('fail', 'This update needs PHP ' . $R['meta']['min_php'] . ' or newer. The server has ' . PHP_VERSION . '.');
  else $add('ok', 'PHP version is fine (' . PHP_VERSION . ').');
  $badDirs = [];
  foreach (array_merge(array_column($R['plan'], 'path'), $R['delete']) as $p) {
    $d = dirname(ROOT . '/' . $p); while (!is_dir($d) && strlen($d) > strlen(ROOT)) $d = dirname($d);
    if (!is_writable($d)) $badDirs[$d] = true;
  }
  if ($badDirs) $add('fail', 'The server may not write to: ' . implode(', ', array_map(fn($x) => str_replace(ROOT, '', (string)$x) ?: '/', array_slice(array_keys($badDirs), 0, 3))) . '. In Terminal run: chown -R www-data:www-data ' . (realpath(ROOT) ?: ROOT));
  else $add('ok', 'All target folders can be written.');
  $free = @disk_free_space(ROOT);
  if ($free !== false && $free < $tot * 2 + 10 * 1048576) $add('fail', 'Not enough free disk space (' . upd_h((int)$free) . ' free).');
  else $add('ok', 'Enough free disk space.');
  if (!is_dir(ROOT . '/storage') || !is_writable(ROOT . '/storage')) $add('fail', 'The storage folder is not writable, so a backup cannot be made.');
  else $add('ok', 'Backup folder is ready. A backup is taken automatically before the update.');
  if ($R['schema']) $add('ok', 'Database file included: new tables will be added (existing data is never deleted).');
  if (!$R['plan'] && !$R['delete']) $add('warn', 'Nothing to update.');
  elseif ($R['counts']['new'] + $R['counts']['changed'] === 0 && !$R['delete']) $add('warn', 'All files in this zip are already installed. Nothing to update.');
  $R['ok'] = !$fail && ($R['counts']['new'] + $R['counts']['changed'] + count($R['delete']) > 0);
  return $R;
}

// ------------------------------------------------------------------ apply (backup first, rollback on any error)
function upd_restore_data(string $bdir, array $m): int {
  $n = 0;
  foreach (array_merge((array)($m['replaced'] ?? []), (array)($m['deleted'] ?? [])) as $p) {
    $src = $bdir . '/files/' . $p; $dst = ROOT . '/' . $p; if (!is_file($src)) continue;
    @mkdir(dirname($dst), 0755, true);
    if (@copy($src, $dst . '.igd-old') && @rename($dst . '.igd-old', $dst)) $n++; else @unlink($dst . '.igd-old');
  }
  foreach ((array)($m['added'] ?? []) as $p) { if (@unlink(ROOT . '/' . $p)) $n++; }
  upd_reset_cache();
  return $n;
}
function upd_sql_run(string $sql): void {
  $d = db(); if (!$d) throw new RuntimeException('Database is not connected.');
  $sql = (string)preg_replace('/--[^\r\n]*/', '', $sql);
  foreach (preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [] as $st) { $st = trim($st); if ($st !== '') $d->exec($st); }
}
/** @return array{0: bool, 1: string} */
function upd_apply(string $zip): array {
  if (function_exists('set_time_limit')) @set_time_limit(180);
  $A = upd_analyze($zip);
  if (!$A['ok']) return [false, 'The checks did not pass, so nothing was changed.'];
  $ts = date('Ymd-His'); $bdir = ROOT . '/storage/backups/' . $ts;
  if (!@mkdir($bdir . '/files', 0755, true) && !is_dir($bdir . '/files')) return [false, 'Could not create the backup folder, so nothing was changed.'];
  $fh = @fopen($zip, 'rb'); if (!$fh) return [false, 'Cannot reopen the uploaded zip. Nothing was changed.'];
  $m = ['created' => gmdate('c'), 'from' => upd_version(), 'to' => $A['meta']['version'] ?: '', 'notes' => $A['meta']['notes'], 'replaced' => [], 'added' => [], 'deleted' => []];
  $err = '';
  foreach ($A['plan'] as $p) {
    if ($p['status'] === 'same') continue;
    $path = $p['path']; $dst = ROOT . '/' . $path;
    $data = upd_zip_read($fh, $A['entries'][$path]);
    if ($data === null) { $err = 'A file in the zip could not be read: ' . $path; break; }
    if (is_file($dst)) {
      @mkdir(dirname($bdir . '/files/' . $path), 0755, true);
      if (!@copy($dst, $bdir . '/files/' . $path)) { $err = 'Could not back up ' . $path; break; }
      $m['replaced'][] = $path;
    } else $m['added'][] = $path;
    if (!is_dir(dirname($dst)) && !@mkdir(dirname($dst), 0755, true)) { $err = 'Could not create the folder for ' . $path; break; }
    $tmp = $dst . '.igd-new';
    if (@file_put_contents($tmp, $data, LOCK_EX) !== strlen($data) || !@rename($tmp, $dst)) { @unlink($tmp); $err = 'Could not write ' . $path; break; }
    @chmod($dst, 0644);
  }
  fclose($fh);
  if ($err === '') foreach ($A['delete'] as $p) {
    $dst = ROOT . '/' . $p; @mkdir(dirname($bdir . '/files/' . $p), 0755, true);
    if (!@copy($dst, $bdir . '/files/' . $p) || !@unlink($dst)) { $err = 'Could not remove ' . $p; break; }
    $m['deleted'][] = $p;
  }
  @file_put_contents($bdir . '/manifest.json', json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
  if ($err === '' && $A['schema']) {
    try { upd_sql_run((string)file_get_contents(ROOT . '/database/schema.sql')); } catch (Throwable $e) { $err = 'Database step failed: ' . substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 140); }
  }
  if ($err !== '') {
    $n = upd_restore_data($bdir, $m);
    return [false, 'Update stopped: ' . $err . '. Your old files were put back (' . $n . ' restored). The site is as before.'];
  }
  upd_reset_cache();
  $dirs = glob(ROOT . '/storage/backups/*', GLOB_ONLYDIR) ?: []; rsort($dirs);
  foreach (array_slice($dirs, UPD_KEEP) as $old) upd_rm($old);
  $cnt = count($m['replaced']) + count($m['added']) + count($m['deleted']);
  $v = $m['to'] !== '' ? ' to version ' . $m['to'] : '';
  return [true, 'Update done' . $v . ': ' . $cnt . ' file' . ($cnt === 1 ? '' : 's') . ' changed. Backup saved as ' . $ts . ' (you can restore it below).'];
}
/** @return array{0: bool, 1: string} */
function upd_restore(string $id): array {
  if (!preg_match('/^\d{8}-\d{6}$/', $id)) return [false, 'Bad backup name.'];
  $bdir = ROOT . '/storage/backups/' . $id; $m = is_file($bdir . '/manifest.json') ? json_decode((string)file_get_contents($bdir . '/manifest.json'), true) : null;
  if (!is_array($m)) return [false, 'That backup was not found.'];
  $n = upd_restore_data($bdir, $m);
  return [true, 'Restored the backup from ' . $id . ' (' . $n . ' file' . ($n === 1 ? '' : 's') . ').'];
}
function upd_backups(): array {
  $out = []; $dirs = glob(ROOT . '/storage/backups/*', GLOB_ONLYDIR) ?: []; rsort($dirs);
  foreach ($dirs as $d) {
    $m = is_file($d . '/manifest.json') ? json_decode((string)file_get_contents($d . '/manifest.json'), true) : null;
    if (is_array($m)) $out[] = ['id' => basename($d), 'm' => $m];
  }
  return array_slice($out, 0, UPD_KEEP);
}

// ------------------------------------------------------------------ the admin pages
function upd_steps(int $n): string {
  $s = '<ol class="upd-steps">'; foreach ([1 => 'Upload', 2 => 'Check', 3 => 'Update'] as $i => $t) $s .= '<li class="' . ($i < $n ? 'done' : ($i === $n ? 'on' : '')) . '"><b>' . $i . '</b><span>' . $t . '</span></li>';
  return $s . '</ol>';
}
function upd_page(string $sub, array $user): void {
  $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; $b = e(a_base());

  if ($sub === 'update/apply') {
    if (!$post || !a_post_ok()) a_go('update');
    $zip = upd_pending(); $cur = is_file($zip) ? (string)@hash_file('sha256', $zip) : '';
    if ($cur === '' || !hash_equals((string)($_SESSION['upd_token'] ?? ''), $cur) || !hash_equals((string)($_POST['token'] ?? ''), $cur)) { a_flash('Please upload the update file again.'); a_go('update'); }
    if (empty($_POST['ok'])) { a_flash('Tick the confirmation box first.'); a_go('update/review'); }
    if (($e = upd_pw_ok($user, (string)($_POST['pw'] ?? ''))) !== '') { a_flash($e); a_go('update/review'); }
    [$ok, $msg] = upd_apply($zip);
    @unlink($zip); unset($_SESSION['upd_token']);
    a_flash(($ok ? '' : 'Not updated. ') . $msg); a_go('update');
  }

  if ($sub === 'update/restore') {
    if (!$post || !a_post_ok()) a_go('update');
    if (($e = upd_pw_ok($user, (string)($_POST['pw'] ?? ''))) !== '') { a_flash($e); a_go('update'); }
    [$ok, $msg] = upd_restore((string)($_POST['id'] ?? ''));
    a_flash($msg); a_go('update');
  }

  if ($sub === 'update/review') {
    $zip = upd_pending(); $tok = is_file($zip) ? (string)@hash_file('sha256', $zip) : '';
    if ($tok === '' || !hash_equals((string)($_SESSION['upd_token'] ?? ''), $tok)) { a_flash('Upload the update file first.'); a_go('update'); }
    $A = upd_analyze($zip); $c = $A['counts']; $mt = $A['meta'];
    a_open('Update', $user);
    echo a_hd('Update: check results', 'Nothing has been changed yet. Read the result, then confirm.') . upd_steps(2);
    echo '<div class="upd-sum"><div><b>' . $c['new'] . '</b><small>New files</small></div><div><b>' . $c['changed'] . '</b><small>Changed files</small></div><div><b>' . $c['same'] . '</b><small>Already same</small></div><div><b>' . count($A['delete']) . '</b><small>To remove</small></div></div>';
    if ($mt && ($mt['version'] !== '' || $mt['notes'] !== '')) echo '<div class="adm-card"><h3>This update' . ($mt['version'] !== '' ? ': version ' . e($mt['version']) . ' <small>(now ' . e(upd_version()) . ')</small>' : '') . '</h3>' . ($mt['notes'] !== '' ? '<p>' . nl2br(e($mt['notes'])) . '</p>' : '') . '</div>';
    echo '<h2 class="adm-h2">Checks</h2><div class="checks">';
    foreach ($A['checks'] as [$st, $tx]) echo '<div class="chk-i chk-' . e($st) . '"><b>' . strtoupper(e($st)) . '</b><span>' . e($tx) . '</span></div>';
    echo '</div>';
    if ($A['plan'] || $A['skipped']) {
      echo '<details class="upd-files"><summary>Show the file list (' . count($A['plan']) . ')</summary><div class="tbl-w"><table class="tbl"><thead><tr><th>File</th><th>What happens</th><th>Size</th></tr></thead><tbody>';
      foreach (array_slice($A['plan'], 0, 400) as $p) echo '<tr><td>' . e($p['path']) . '</td><td><span class="pill' . ($p['status'] === 'new' ? ' on' : ($p['status'] === 'changed' ? ' warn' : '')) . '">' . ($p['status'] === 'same' ? 'unchanged' : e($p['status'])) . '</span></td><td>' . e(upd_h((int)$p['size'])) . '</td></tr>';
      foreach ($A['delete'] as $p) echo '<tr><td>' . e($p) . '</td><td><span class="pill bad">remove</span></td><td></td></tr>';
      foreach ($A['skipped'] as [$p, $why]) echo '<tr><td>' . e($p) . '</td><td><span class="pill">skipped</span> <small>' . e($why) . '</small></td><td></td></tr>';
      echo '</tbody></table></div></details>';
    }
    if ($A['ok']) {
      echo '<h2 class="adm-h2">Confirm and update</h2><div class="adm-card"><form method="post" action="' . $b . '/update/apply" class="cform" autocomplete="off">' . a_csrf()
        . '<input type="hidden" name="token" value="' . e($tok) . '"><label>Your admin password<input name="pw" type="password" required autocomplete="current-password"></label>'
        . '<label class="upd-ck"><input type="checkbox" name="ok" value="1" required><span>I understand a backup is taken first and the site files will be replaced.</span></label>'
        . '<button class="btn go sv">' . ui('up', 'ai') . '<span>Update now</span></button></form></div>';
    } else echo '<p class="msg err" role="alert">Fix the red items, then upload the zip again. The site was not changed.</p>';
    echo '<form method="post" action="' . $b . '/update" class="inl">' . a_csrf() . '<input type="hidden" name="action" value="cancel"><button class="btn ghost">Cancel and delete the uploaded file</button></form>';
    a_close(); return;
  }

  // ---- main page + upload
  $err = '';
  if ($post) {
    if (!a_post_ok()) {
      $err = (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0)
        ? 'The file is bigger than the server upload limit (' . ini_get('post_max_size') . '). Raise upload_max_filesize and post_max_size in php.ini, restart PHP, and try again.'
        : 'Session expired. Reload the page and try again.';
    } elseif (($_POST['action'] ?? '') === 'cancel') {
      @unlink(upd_pending()); unset($_SESSION['upd_token']); a_flash('Cancelled. The uploaded file was deleted.'); a_go('update');
    } else {
      $f = $_FILES['zipfile'] ?? null; $code = (int)($f['error'] ?? 4);
      if (!$f || $code !== UPLOAD_ERR_OK) {
        $err = $code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE ? 'The file is bigger than the server upload limit (' . ini_get('upload_max_filesize') . '). Raise upload_max_filesize and post_max_size in php.ini, restart PHP, and try again.' : ($code === UPLOAD_ERR_NO_FILE ? 'Choose a zip file first.' : 'The upload failed (code ' . $code . '). Try again.');
      } elseif (!is_uploaded_file((string)$f['tmp_name']) || strtolower((string)pathinfo((string)$f['name'], PATHINFO_EXTENSION)) !== 'zip') {
        $err = 'Please choose a .zip file.';
      } elseif ((int)$f['size'] > UPD_MAX_ZIP) {
        $err = 'The zip is bigger than ' . upd_h(UPD_MAX_ZIP) . '.';
      } else {
        $head = (string)@file_get_contents((string)$f['tmp_name'], false, null, 0, 4);
        if ($head !== "PK\x03\x04" && $head !== "PK\x05\x06") $err = 'This is not a zip file.';
        elseif (!is_dir(ROOT . '/storage/update') && !@mkdir(ROOT . '/storage/update', 0755, true)) $err = 'The storage folder is not writable. In Terminal run: chown -R www-data:www-data ' . (realpath(ROOT) ?: ROOT);
        elseif (!@move_uploaded_file((string)$f['tmp_name'], upd_pending())) $err = 'Could not save the uploaded file into storage/update.';
        else { $_SESSION['upd_token'] = (string)hash_file('sha256', upd_pending()); a_go('update/review'); }
      }
    }
  }
  a_open('Update', $user);
  echo a_hd('Update', 'Upload a zip with new or changed files. Everything is checked first, a backup is taken, and only then the site is updated.') . upd_steps(1);
  if ($err !== '') echo '<p class="msg err" role="alert">' . e($err) . '</p>';
  $lim = min(upd_ini_bytes((string)ini_get('upload_max_filesize')) ?: UPD_MAX_ZIP, upd_ini_bytes((string)ini_get('post_max_size')) ?: UPD_MAX_ZIP, UPD_MAX_ZIP);
  echo '<div class="adm-card"><h3>Current version: <span class="pill on">' . e(upd_version()) . '</span></h3>'
    . '<form method="post" enctype="multipart/form-data" class="cform">' . a_csrf()
    . '<label class="upd-drop"><span>' . ui('up', 'ai') . ' Choose the update .zip file</span><input type="file" name="zipfile" accept=".zip,application/zip" required></label>'
    . '<button class="btn go sv">' . ui('check', 'ai') . '<span>Upload and check</span></button></form>'
    . '<p class="adm-note">Largest file you can upload now: <b>' . e(upd_h($lim)) . '</b>. Your settings file (<code>app/config.php</code>), the <code>storage</code> folder and your database data are never touched.</p></div>';
  $bk = upd_backups();
  echo '<h2 class="adm-h2">Backups <small>(the last ' . UPD_KEEP . ' are kept)</small></h2>';
  if (!$bk) echo '<div class="adm-card empty">No backups yet. One is created automatically at every update.</div>';
  foreach ($bk as $x) {
    $m = $x['m']; $n = count((array)($m['replaced'] ?? [])) + count((array)($m['added'] ?? [])) + count((array)($m['deleted'] ?? []));
    $d = DateTime::createFromFormat('Ymd-His', $x['id']);
    echo '<div class="adm-card bk"><div><b>' . e($d ? $d->format('d M Y, H:i') : $x['id']) . '</b> <span class="pill">' . e((string)($m['from'] ?? '?')) . ' &rarr; ' . e((string)(($m['to'] ?? '') !== '' ? $m['to'] : '?')) . '</span> <small>' . $n . ' file' . ($n === 1 ? '' : 's') . '</small>'
      . (!empty($m['notes']) ? '<p>' . e((string)$m['notes']) . '</p>' : '') . '</div>'
      . '<form method="post" action="' . $b . '/update/restore" class="bk-f" autocomplete="off">' . a_csrf() . '<input type="hidden" name="id" value="' . e($x['id']) . '"><input name="pw" type="password" required placeholder="Admin password" autocomplete="current-password"><button class="btn ghost">Restore this backup</button></form></div>';
  }
  echo '<p class="adm-note">Restore puts the old files back (and removes files that update added). Database tables are never removed.</p>';
  a_close();
}
