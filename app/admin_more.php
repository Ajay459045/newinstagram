<?php
declare(strict_types=1);
/** Admin pages: Analytics, Engine, Backup and the tabbed Settings (General, Maintenance, Security, SEO). Loaded by admin.php. */
require_once __DIR__ . '/dbbackup.php';

function adm_sw(string $name, bool $on, string $label): string {
  return '<label class="chk"><input type="checkbox" name="' . e($name) . '" value="1"' . ($on ? ' checked' : '') . '><span class="sw" aria-hidden="true"></span> ' . e($label) . '</label>';
}
function adm_chip(bool $ok, string $label): string { return '<span class="chip2 ' . ($ok ? 'on' : 'off') . '">' . ($ok ? '&#10003; ' : '&#10005; ') . e($label) . '</span>'; }
function adm_when(int $t): string { return $t > 0 ? date('d M Y, H:i', $t) : '-'; }
function adm_site_dir(): string { return realpath(ROOT) ?: ROOT; }
function adm_err_label(string $c): string {
  static $m = ['invalid_url' => 'Invalid link', 'unsupported_platform' => 'Platform off / unsupported', 'needs_provider' => 'Needs a provider', 'youtube_blocked' => 'YouTube (not offered)',
    'unavailable' => 'Private or removed', 'provider_error' => 'Engine could not read it', 'network' => 'Network problem', 'blocked' => 'Unsafe link', 'login_required' => 'Login required',
    'story_setup' => 'Stories need cookies', 'rate_limited' => 'Instagram limit', 'blocked_link' => 'Blocked by you', 'maintenance' => 'Maintenance'];
  return $m[$c] ?? $c;
}

// =================================================================== ANALYTICS
function adm_chart(array $days): string {
  $n = max(1, count($days)); $max = 1; foreach ($days as $v) $max = max($max, $v[0]);
  $H = 150; $bw = 640 / $n; $i = 0;
  $s = '<svg class="an-chart" viewBox="0 0 640 186" role="img" aria-label="Requests per day"><line class="an-base" x1="0" y1="' . $H . '" x2="640" y2="' . $H . '"/>';
  foreach ($days as $d => $v) {
    [$tot, $ok] = $v; $h = (int)round($tot / $max * $H); $hok = $tot > 0 ? (int)round($ok / $tot * $h) : 0;
    $x = round($i * $bw + $bw * 0.14, 1); $w = round($bw * 0.72, 1);
    $s .= '<g><title>' . e($d . ': ' . $tot . ' requests, ' . $ok . ' successful') . '</title>'
      . ($h > 0 ? '<rect class="bar-bad" x="' . $x . '" y="' . ($H - $h) . '" width="' . $w . '" height="' . $h . '" rx="2"/>' : '')
      . ($hok > 0 ? '<rect class="bar-ok" x="' . $x . '" y="' . ($H - $hok) . '" width="' . $w . '" height="' . $hok . '" rx="2"/>' : '') . '</g>';
    $i++;
  }
  $keys = array_keys($days);
  return $s . '<text class="an-axis" x="0" y="172">' . e(date('d M', strtotime((string)reset($keys)))) . '</text><text class="an-axis" x="640" y="172" text-anchor="end">' . e(date('d M', strtotime((string)end($keys)))) . '</text>'
    . '<text class="an-axis" x="640" y="12" text-anchor="end">max ' . $max . '</text></svg>';
}
function adm_analytics(array $user): void {
  $days = in_array((int)($_GET['d'] ?? 7), [7, 30, 90], true) ? (int)$_GET['d'] : 7; $b = e(a_base());
  $sum = stats_summary($days); $by = stats_by_day($days); $rate = $sum['n'] > 0 ? (int)round($sum['ok'] / $sum['n'] * 100) : 0;
  $eng = Resolver::admin('GET', '/admin/status', null, 'application/json', 4); $dl = null;
  if (!empty($eng['ok']) && isset($eng['downloads'])) { $dl = 0; $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' day')); foreach ((array)$eng['downloads'] as $k => $v) if ($k >= $from) $dl += (int)$v; }
  a_open('Analytics', $user);
  echo a_hd('Analytics', 'How the site is used. Visitors are counted from an anonymous daily code, no names and no full IP addresses are stored. Data older than 90 days is removed automatically.');
  echo '<div class="an-range">';
  foreach ([7, 30, 90] as $d) echo '<a href="' . $b . '/analytics?d=' . $d . '"' . ($d === $days ? ' class="on"' : '') . '>Last ' . $d . ' days</a>';
  echo '</div><div class="upd-sum an-sum"><div><b>' . $sum['n'] . '</b><small>Link requests</small></div><div><b>' . $sum['ok'] . '</b><small>Successful</small></div><div><b>' . $rate . '%</b><small>Success rate</small></div><div><b>' . $sum['v'] . '</b><small>Visitors (approx.)</small></div></div>';
  if ($dl !== null) echo '<p class="adm-note">Downloads started in this period (counted by the engine): <b>' . $dl . '</b></p>';
  echo '<div class="adm-card"><h3>Requests per day <small class="lg"><i class="lg-ok"></i> successful <i class="lg-bad"></i> failed</small></h3>' . adm_chart($by) . '</div>';
  echo '<div class="an-cols"><div class="adm-card"><h3>By platform</h3>';
  $pf = stats_group('platform', $days, 12); if (!$pf) echo '<p class="muted">No data yet.</p>';
  foreach ($pf as $r) { $lab = $r['k'] !== '' ? $r['k'] : '(unknown)'; echo '<div class="an-row"><span>' . e($lab) . '</span><progress class="pg" value="' . (int)$r['n'] . '" max="' . max(1, (int)$pf[0]['n']) . '"></progress><b>' . (int)$r['n'] . '</b></div>'; }
  echo '</div><div class="adm-card"><h3>Why requests failed</h3>';
  $er = stats_group('err', $days, 12); if (!$er) echo '<p class="muted">No failures. 🎉</p>';
  foreach ($er as $r) echo '<div class="an-row"><span>' . e(adm_err_label((string)$r['k'])) . '</span><progress class="pg bad" value="' . (int)$r['n'] . '" max="' . max(1, (int)$er[0]['n']) . '"></progress><b>' . (int)$r['n'] . '</b></div>';
  echo '</div></div><div class="an-cols"><div class="adm-card"><h3>Countries</h3>';
  $co = stats_group('country', $days, 12); if (!$co) echo '<p class="muted">Not available. Country is detected when the site is behind Cloudflare.</p>';
  foreach ($co as $r) echo '<div class="an-row"><span>' . e((string)$r['k']) . '</span><progress class="pg" value="' . (int)$r['n'] . '" max="' . max(1, (int)$co[0]['n']) . '"></progress><b>' . (int)$r['n'] . '</b></div>';
  echo '</div><div class="adm-card"><h3>Most requested links</h3>';
  $tl = stats_top_links($days, 10); if (!$tl) echo '<p class="muted">No data yet.</p>';
  foreach ($tl as $r) echo '<div class="an-link"><span>' . e((string)$r['link']) . '</span><b>' . (int)$r['n'] . '</b></div>';
  echo '</div></div><h2 class="adm-h2">Recent failed links</h2><div class="adm-card"><div class="tbl-w"><table class="tbl"><thead><tr><th>When</th><th>Platform</th><th>Reason</th><th>Link</th></tr></thead><tbody>';
  $rf = stats_recent_failures(15); if (!$rf) echo '<tr><td colspan="4" class="muted">Nothing failed recently.</td></tr>';
  foreach ($rf as $r) echo '<tr><td>' . e(date('d M, H:i', (int)strtotime((string)$r['ts']))) . '</td><td>' . e((string)$r['platform']) . '</td><td><span class="pill bad">' . e(adm_err_label((string)$r['err'])) . '</span></td><td class="brk">' . e((string)$r['link']) . '</td></tr>';
  echo '</tbody></table></div><p class="adm-note">If many links fail with "Engine could not read it", open <a href="' . $b . '/engine">Engine</a> and update yt-dlp.</p></div>';
  a_close();
}

// =================================================================== ENGINE
function adm_engine(array $user): void {
  $b = e(a_base()); $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
  if ($post) {
    if (!a_post_ok()) { a_flash('Session expired. Try again.'); a_go('engine'); }
    $do = (string)($_POST['do'] ?? ''); $res = null;
    if (function_exists('set_time_limit')) @set_time_limit(150);
    switch ($do) {
      case 'update': $res = Resolver::admin('POST', '/admin/ytdlp/update', '{}', 'application/json', 15); break;
      case 'rollback': $res = Resolver::admin('POST', '/admin/ytdlp/rollback', '{}', 'application/json', 30); break;
      case 'restart': $res = Resolver::admin('POST', '/admin/restart', '{}', 'application/json', 10); break;
      case 'cookies_del': $res = Resolver::admin('POST', '/admin/cookies/delete', '{}'); break;
      case 'auto': $res = Resolver::admin('POST', '/admin/auto', json_encode(['enabled' => isset($_POST['auto']), 'test_url' => trim((string)($_POST['test_url'] ?? ''))]) ?: '{}'); break;
      case 'cookies': $res = Resolver::admin('POST', '/admin/cookies', (string)($_POST['cookies'] ?? ''), 'text/plain'); break;
      case 'upload':
        if (($e = upd_pw_ok($user, (string)($_POST['pw'] ?? ''))) !== '') { a_flash($e); a_go('engine'); }
        $f = $_FILES['ytfile'] ?? null;
        if (!$f || (int)($f['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name'])) { a_flash('The file was not uploaded. Server upload limit: ' . ini_get('upload_max_filesize') . '. Choose the file and try again.'); a_go('engine'); }
        $res = Resolver::admin('POST', '/admin/ytdlp/upload', (string)file_get_contents((string)$f['tmp_name']), 'application/octet-stream', 120); break;
    }
    if ($res !== null) {
      $m = (string)($res['message'] ?? ''); $er = (string)($res['error'] ?? '');
      if ($er === 'old_engine') $m = 'The engine is the old version. Run server-setup.sh once (shown below).';
      elseif ($er === 'unreachable') $m = 'The engine is not running. In Terminal: systemctl restart igdown-resolver';
      elseif ($er === 'unauthorized') $m = 'The engine token does not match. Run server-setup.sh again.';
      elseif ($er === 'not_configured') $m = 'The engine is switched off in app/config.php.';
      a_flash($m !== '' ? $m : (!empty($res['ok']) ? 'Done.' : 'Something went wrong.'));
    }
    a_go('engine');
  }
  $s = Resolver::admin('GET', '/admin/status', null, 'application/json', 6);
  a_open('Engine', $user);
  echo a_hd('Engine', 'The part that finds the real download links (yt-dlp). Instagram changes often: if many links suddenly fail, update yt-dlp here.');
  if (empty($s['ok'])) {
    $er = (string)($s['error'] ?? ''); $cmd = 'bash ' . adm_site_dir() . '/server-setup.sh';
    $msg = ['old_engine' => 'Your engine is the older version without these tools. Run the one command below in the server Terminal (about 2 minutes). Nothing is lost.',
      'unreachable' => 'The engine is not running right now. In the server Terminal run: systemctl restart igdown-resolver  (or the command below).',
      'unauthorized' => 'The engine does not accept this site\'s token. Run the command below to repair it.',
      'not_configured' => 'The engine is switched off in app/config.php (vps &rarr; enabled).'][$er] ?? 'The engine did not answer. Run the command below.';
    echo '<div class="adm-card"><h3>' . adm_chip(false, 'Engine tools not ready') . '</h3><p>' . $msg . '</p><pre class="cmd">' . e($cmd) . '</pre></div>'; a_close(); return;
  }
  $last = is_array($s['last'] ?? null) ? $s['last'] : null;
  echo '<div class="adm-card"><h3>Status</h3><div class="chips">' . adm_chip(true, 'Engine running') . adm_chip(true, 'yt-dlp ' . $s['yt_dlp'] . ($s['source'] === 'custom' ? ' (updated copy)' : ' (installed with server)'))
    . adm_chip(!empty($s['ffmpeg']), 'ffmpeg (MP3 + HD)') . adm_chip(!empty($s['cookies']), 'Instagram cookies (Stories)') . adm_chip(!empty($s['data_dir']), 'Update folder writable') . '</div>'
    . '<p class="muted">Engine running for ' . max(1, (int)floor(((int)$s['uptime']) / 60)) . ' minutes.</p>'
    . ($last ? '<p class="' . (!empty($last['ok']) ? 'okmsg' : 'badmsg') . '">Last update (' . e(adm_when((int)($last['at'] ?? 0))) . (!empty($last['auto']) ? ', automatic' : '') . '): ' . e((string)($last['message'] ?? '')) . '</p>' : '') . '</div>';
  if (!empty($s['busy'])) echo '<p class="msg warn">An update is running right now. Reload this page in a minute to see the result.</p>';
  if (empty($s['data_dir'])) echo '<p class="msg err">The update folder is not writable, so updates are switched off. Run the command <code>' . e('bash ' . adm_site_dir() . '/server-setup.sh') . '</code> once.</p>';
  // update from the internet
  echo '<div class="adm-card"><h3>Update yt-dlp now</h3><p>Downloads the newest official yt-dlp, checks that it runs, and installs it. Your current copy is kept, so you can go back.</p>'
    . '<div class="btn-row"><form method="post">' . a_csrf() . '<input type="hidden" name="do" value="update"><button class="btn go sv"' . (empty($s['data_dir']) || !empty($s['busy']) ? ' disabled' : '') . '>' . ui('up', 'ai') . '<span>Update now</span></button></form>'
    . '<form method="post">' . a_csrf() . '<input type="hidden" name="do" value="rollback"><button class="btn ghost"' . (empty($s['data_dir']) || ($s['source'] !== 'custom') ? ' disabled' : '') . '>Go back to the previous version</button></form></div></div>';
  // upload a file
  echo '<div class="adm-card"><h3>Upload a yt-dlp file</h3><p>Download the file named <b>yt-dlp</b> from the yt-dlp releases page on GitHub (not the .exe, not the source code), then choose it here. It is checked and test-run before it is installed. Largest upload allowed now: <b>' . e(upd_h(min(upd_ini_bytes((string)ini_get('upload_max_filesize')) ?: 2097152, upd_ini_bytes((string)ini_get('post_max_size')) ?: 2097152))) . '</b>.</p>'
    . '<form method="post" enctype="multipart/form-data" class="cform" autocomplete="off">' . a_csrf() . '<input type="hidden" name="do" value="upload"><label class="upd-drop"><span>' . ui('up', 'ai') . ' Choose the yt-dlp file</span><input type="file" name="ytfile" required></label>'
    . '<label>Your admin password<input name="pw" type="password" required autocomplete="current-password"></label><button class="btn ghost"' . (empty($s['data_dir']) ? ' disabled' : '') . '>Upload and install</button></form>'
    . '<p class="adm-note">Only upload a file you downloaded yourself from the official yt-dlp GitHub page. The engine runs it.</p></div>';
  // auto update
  echo '<div class="adm-card"><h3>Automatic update</h3><p>Every night (between 2 and 6 AM server time) the engine looks for a newer yt-dlp. Optionally give a test link (a public Instagram Reel): the new version is installed only if it can read that link.</p>'
    . '<form method="post" class="cform">' . a_csrf() . '<input type="hidden" name="do" value="auto">' . adm_sw('auto', !empty($s['auto']), 'Update yt-dlp automatically every night')
    . '<label>Test link (optional, must start with https://)<input name="test_url" maxlength="300" value="' . e((string)($s['test_url'] ?? '')) . '" placeholder="https://www.instagram.com/reel/..."></label><button class="btn go sv">Save</button></form></div>';
  // cookies
  echo '<div class="adm-card"><h3>Instagram Stories (cookies)</h3><p>Stories need a logged-in session. Paste the <b>cookies.txt</b> of a spare Instagram account here (never your main account). The steps are in <code>INSTAGRAM-STORIES.md</code>. Cookies are stored on the server only and are never shown again.</p>'
    . '<p>' . adm_chip(!empty($s['cookies']), !empty($s['cookies']) ? 'Cookies are saved' : 'No cookies saved') . '</p>'
    . '<form method="post" class="cform" autocomplete="off">' . a_csrf() . '<input type="hidden" name="do" value="cookies"><label>cookies.txt content<textarea class="code" name="cookies" rows="5" maxlength="400000" placeholder="# Netscape HTTP Cookie File&#10;.instagram.com&#9;TRUE&#9;/&#9;TRUE&#9;..."></textarea></label><button class="btn go sv"' . (empty($s['data_dir']) ? ' disabled' : '') . '>Save cookies</button></form>'
    . (!empty($s['cookies']) ? '<form method="post" class="inl">' . a_csrf() . '<input type="hidden" name="do" value="cookies_del"><button class="btn ghost">Remove saved cookies</button></form>' : '') . '</div>';
  echo '<div class="adm-card"><h3>Restart the engine</h3><p>Use this if downloads hang. It is back within a few seconds.</p><form method="post">' . a_csrf() . '<input type="hidden" name="do" value="restart"><button class="btn ghost">Restart engine</button></form></div>';
  a_close();
}

// =================================================================== BACKUP
function adm_backup(string $sub, array $user): void {
  $b = e(a_base()); $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
  if ($sub === 'backup/download') {
    $n = (string)($_GET['f'] ?? ''); $p = dbb_dir() . '/' . $n;
    if (!dbb_name_ok($n) || !is_file($p)) { http_response_code(404); echo 'Not found.'; return; }
    header('Content-Type: application/octet-stream'); header('Content-Length: ' . filesize($p)); header('Content-Disposition: attachment; filename="' . $n . '"'); header('Cache-Control: no-store');
    readfile($p); return;
  }
  if ($post) {
    if (!a_post_ok()) { a_flash('Session expired. Try again.'); a_go('backup'); }
    $do = (string)($_POST['do'] ?? '');
    if ($do === 'now') { [$ok, $m] = dbb_create('manual'); a_flash($m); }
    elseif ($do === 'auto') {
      a_save_setting('backup_auto', isset($_POST['auto']) ? '1' : '0'); $k = (int)($_POST['keep'] ?? 7); a_save_setting('backup_keep', (string)(in_array($k, [3, 7, 14, 30], true) ? $k : 7)); a_flash('Backup settings saved.');
    } elseif (in_array($do, ['delete', 'restore'], true)) {
      $n = (string)($_POST['f'] ?? '');
      if ($do === 'delete') { if (dbb_name_ok($n) && @unlink(dbb_dir() . '/' . $n)) a_flash('Backup deleted.'); else a_flash('Could not delete that backup.'); }
      else { if (($e = upd_pw_ok($user, (string)($_POST['pw'] ?? ''))) !== '') a_flash($e); else { [$ok, $m] = dbb_restore($n); a_flash($m); } }
    } elseif ($do === 'upload') {
      if (($e = upd_pw_ok($user, (string)($_POST['pw'] ?? ''))) !== '') { a_flash($e); a_go('backup'); }
      $f = $_FILES['bfile'] ?? null; $nm = (string)($f['name'] ?? ''); $gz = str_ends_with(strtolower($nm), '.gz');
      if (!$f || (int)($f['error'] ?? 4) !== UPLOAD_ERR_OK || !is_uploaded_file((string)$f['tmp_name']) || !preg_match('/\.sql(\.gz)?$/i', $nm)) { a_flash('Choose a .sql or .sql.gz backup file made by this panel. Server upload limit: ' . ini_get('upload_max_filesize') . '.'); a_go('backup'); }
      if (!is_dir(dbb_dir()) && !@mkdir(dbb_dir(), 0750, true)) { a_flash('Cannot create storage/db-backups.'); a_go('backup'); }
      $dest = 'igdown-' . date('Ymd-His') . '-uploaded.sql' . ($gz ? '.gz' : '');
      if (!@move_uploaded_file((string)$f['tmp_name'], dbb_dir() . '/' . $dest)) { a_flash('Could not save the uploaded file.'); a_go('backup'); }
      [$ok, $m] = dbb_restore($dest); a_flash($ok ? $m : $m . ' (The uploaded file was kept in the list.)');
    }
    a_go('backup');
  }
  $list = dbb_list(); $keep = dbb_keep();
  a_open('Backup', $user);
  echo a_hd('Database backup', 'Saves everything you set in this panel: edited pages, ad codes, platforms, settings, messages and the admin login. File backups of the site code are made automatically on the <a href="' . $b . '/update">Update</a> page.');
  echo '<div class="adm-card"><h3>Back up now</h3><form method="post">' . a_csrf() . '<input type="hidden" name="do" value="now"><button class="btn go sv">' . ui('db', 'ai') . '<span>Create a backup now</span></button></form></div>';
  echo '<div class="adm-card"><h3>Automatic daily backup</h3><form method="post" class="cform">' . a_csrf() . '<input type="hidden" name="do" value="auto">' . adm_sw('auto', setting('backup_auto', '0') === '1', 'Make a backup every night at 3:30 AM (server time)')
    . '<label>How many backups to keep<select name="keep">';
  foreach ([3, 7, 14, 30] as $k) echo '<option value="' . $k . '"' . ($k === $keep ? ' selected' : '') . '>' . $k . '</option>';
  echo '</select></label><button class="btn go sv">Save</button></form><p class="adm-note">The nightly job is installed by <code>server-setup.sh</code> (run once). Backups stay on this server, so also download one now and then and keep it on your computer.</p></div>';
  echo '<h2 class="adm-h2">Saved backups</h2>';
  if (!$list) echo '<div class="adm-card empty">No backups yet.</div>';
  foreach ($list as $x) {
    echo '<div class="adm-card bk"><div><b>' . e(adm_when($x['time'])) . '</b> <span class="pill">' . e(upd_h($x['size'])) . '</span>'
      . (str_contains($x['name'], '-auto') ? ' <span class="pill on">automatic</span>' : (str_contains($x['name'], '-before') ? ' <span class="pill warn">before a restore</span>' : '')) . '<p class="brk">' . e($x['name']) . '</p></div>'
      . '<div class="bk-acts"><a class="btn ghost" href="' . $b . '/backup/download?f=' . e(rawurlencode($x['name'])) . '">Download</a>'
      . '<form method="post" class="bk-f" autocomplete="off">' . a_csrf() . '<input type="hidden" name="f" value="' . e($x['name']) . '"><input name="pw" type="password" placeholder="Admin password" autocomplete="current-password"><button class="btn ghost" name="do" value="restore">Restore</button><button class="btn ghost danger" name="do" value="delete">Delete</button></form></div></div>';
  }
  echo '<p class="adm-note">Restore replaces the current data with the backup (a safety copy of the current data is made first, and asks for your password). Download is a plain file you can keep anywhere.</p>';
  echo '<div class="adm-card"><h3>Restore from a file</h3><p>Moving to a new server or got a backup from before? Choose the file (.sql or .sql.gz) made by this panel.</p><form method="post" enctype="multipart/form-data" class="cform" autocomplete="off">' . a_csrf() . '<input type="hidden" name="do" value="upload">'
    . '<label class="upd-drop"><span>' . ui('up', 'ai') . ' Choose the backup file</span><input type="file" name="bfile" required></label><label>Your admin password<input name="pw" type="password" required autocomplete="current-password"></label><button class="btn ghost">Upload and restore</button></form></div>';
  a_close();
}

// =================================================================== SETTINGS (tabs)
function adm_tabs(string $cur): string {
  $b = e(a_base()); $s = '<nav class="adm-tabs" aria-label="Settings">';
  foreach (['' => 'General', 'maintenance' => 'Maintenance', 'security' => 'Security', 'seo' => 'SEO'] as $k => $l) $s .= '<a href="' . $b . '/settings' . ($k !== '' ? '/' . $k : '') . '"' . ($cur === $k ? ' class="on" aria-current="page"' : '') . '>' . e($l) . '</a>';
  return $s . '</nav>';
}
function adm_ip_lines_ok(string $t, ?string &$bad): bool {
  foreach (preg_split('/[\r\n]+/', $t) ?: [] as $l) {
    $l = trim($l); if ($l === '' || $l[0] === '#') continue; $ip = explode('/', $l, 2);
    $ok = filter_var($ip[0], FILTER_VALIDATE_IP) !== false && (!isset($ip[1]) || (ctype_digit($ip[1]) && (int)$ip[1] <= (str_contains($ip[0], ':') ? 128 : 32)));
    if (!$ok) { $bad = $l; return false; }
  }
  return true;
}
function adm_settings(string $sub, array $user): void {
  $tab = substr($sub, strlen('settings') + 1) ?: ''; if (!in_array($tab, ['', 'maintenance', 'security', 'seo'], true)) { a_go('settings'); }
  $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; $err = ''; $go = 'settings' . ($tab !== '' ? '/' . $tab : '');
  if ($post && a_post_ok()) {
    if ($tab === '') {
      a_save_setting('site_name', a_clip('site_name', 60)); a_save_setting('footer_text', a_clip('footer_text', 300)); a_save_setting('ads_txt', a_clip('ads_txt', 5000)); a_save_setting('app_ads_txt', a_clip('app_ads_txt', 5000)); a_save_setting('admob_android_app_id', a_clip('admob_android_app_id', 100)); a_save_setting('admob_android_banner_id', a_clip('admob_android_banner_id', 100)); a_save_setting('admob_android_interstitial_id', a_clip('admob_android_interstitial_id', 100)); a_flash('Settings saved.'); a_go($go);
    } elseif ($tab === 'maintenance') {
      a_save_setting('maint_on', isset($_POST['maint_on']) ? '1' : '0'); a_save_setting('maint_msg', a_clip('maint_msg', 400)); a_flash(isset($_POST['maint_on']) ? 'Maintenance mode is ON. Visitors see the maintenance page.' : 'Maintenance mode is off.'); a_go($go);
    } elseif ($tab === 'seo') {
      a_save_setting('seo_hide', isset($_POST['seo_hide']) ? '1' : '0'); a_save_setting('seo_sitemap', isset($_POST['seo_sitemap']) ? '1' : '0'); a_save_setting('robots_extra', a_clip('robots_extra', 2000)); a_flash('SEO settings saved.'); a_go($go);
    } elseif ($tab === 'security') {
      $ips = a_clip('block_ips', 5000); $bad = null; $cc = strtoupper(preg_replace('/[^A-Za-z,\s]/', '', a_clip('block_countries', 400)));
      $codes = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $cc) ?: []))); $okc = true; foreach ($codes as $c) if (!preg_match('/^[A-Z]{2}$/', $c)) $okc = false;
      if (!adm_ip_lines_ok($ips, $bad)) $err = 'Not a valid IP address or range: ' . $bad;
      elseif (!$okc) $err = 'Countries must be 2-letter codes like PK, US, RU.';
      else {
        a_save_setting('block_ips', $ips); a_save_setting('block_countries', implode(',', $codes)); a_save_setting('block_words', a_clip('block_words', 5000));
        a_save_setting('rl_max', (string)max(0, min(1000, (int)($_POST['rl_max'] ?? 0)))); $w = (int)($_POST['rl_win'] ?? 60); a_save_setting('rl_win', (string)(in_array($w, [30, 60, 120, 300, 600, 3600], true) ? $w : 60));
        a_flash('Security settings saved.'); a_go($go);
      }
    }
  }
  a_open('Settings', $user); echo a_hd('Settings', 'Everything about how the site behaves. Your own login and password are under Profile (top right).') . adm_tabs($tab);
  if ($err !== '') echo '<p class="msg err" role="alert">' . e($err) . '</p>';
  if ($tab === '') {
    echo '<div class="adm-card"><form method="post" class="cform">' . a_csrf()
      . '<label>Site name<input name="site_name" maxlength="60" value="' . e(site_name()) . '"></label>'
      . '<label>Footer text<input name="footer_text" maxlength="300" value="' . e(setting('footer_text', 'An independent link-based media lookup tool. Not affiliated with any social platform.')) . '"></label>'
      . '<label>ads.txt content (served at /ads.txt, for example <code>google.com, pub-0000000000000000, DIRECT, f08c47fec0942fa0</code>)<textarea name="ads_txt" rows="5" maxlength="5000">' . e(setting('ads_txt', '')) . '</textarea></label>'
      . '<label>app-ads.txt content (served at <code>/app-ads.txt</code>)<textarea name="app_ads_txt" rows="5" maxlength="5000">' . e(setting('app_ads_txt', '')) . '</textarea></label>'
      . '<h3>Android AdMob IDs</h3><p class="muted">Keep your IDs here for release handoff. Copy them into the Expo app config, then build a new APK; installed apps cannot receive AdMob IDs remotely.</p>'
      . '<label>Android App ID<input name="admob_android_app_id" maxlength="100" value="' . e(setting('admob_android_app_id', '')) . '"></label>'
      . '<label>Android Banner unit ID<input name="admob_android_banner_id" maxlength="100" value="' . e(setting('admob_android_banner_id', '')) . '"></label>'
      . '<label>Android Interstitial unit ID (optional)<input name="admob_android_interstitial_id" maxlength="100" value="' . e(setting('admob_android_interstitial_id', '')) . '"></label>'
      . '<button class="btn go sv">Save settings</button></form></div><p class="adm-note">Database, engine token and domain live in <code>app/config.php</code> on the server.</p>';
  } elseif ($tab === 'maintenance') {
    echo '<div class="adm-card"><h3>Maintenance mode</h3><p>When on, visitors see a "Back soon" page (and the download box answers with the same message). You stay logged in and see the live site, so you can keep working. Search engines are told to come back later.</p>'
      . '<form method="post" class="cform">' . a_csrf() . adm_sw('maint_on', setting('maint_on', '0') === '1', 'Maintenance mode is ON')
      . '<label>Message shown to visitors<textarea name="maint_msg" rows="3" maxlength="400" placeholder="' . e(guard_maint_msg()) . '">' . e(setting('maint_msg', '')) . '</textarea></label><button class="btn go sv">Save</button></form></div>';
  } elseif ($tab === 'security') {
    $ip = client_ip(); $cc = client_country();
    echo '<div class="adm-card"><h3>Blocklists and speed limit</h3><p class="muted">Your connection now: IP <b>' . e($ip) . '</b>' . ($cc !== '' ? ', country <b>' . e($cc) . '</b>' : ', country not detected (needs Cloudflare)') . '. The admin panel is never blocked.</p>'
      . '<form method="post" class="cform">' . a_csrf()
      . '<label>Blocked IP addresses (one per line, ranges like 203.0.113.0/24 work)<textarea name="block_ips" rows="4" maxlength="5000">' . e(setting('block_ips', '')) . '</textarea></label>'
      . '<label>Blocked countries (2-letter codes separated by commas, e.g. RU, CN). Works when the site is behind Cloudflare<input name="block_countries" maxlength="400" value="' . e(setting('block_countries', '')) . '"></label>'
      . '<label>Blocked words or domains inside links (one per line). A link containing any of them is refused<textarea name="block_words" rows="3" maxlength="5000">' . e(setting('block_words', '')) . '</textarea></label>'
      . '<label>Link requests allowed per visitor (0 = use the default of 10)<input name="rl_max" type="number" min="0" max="1000" value="' . e(setting('rl_max', '0')) . '"></label>'
      . '<label>&hellip; in this time<select name="rl_win">';
    foreach ([30 => '30 seconds', 60 => '1 minute', 120 => '2 minutes', 300 => '5 minutes', 600 => '10 minutes', 3600 => '1 hour'] as $v => $l) echo '<option value="' . $v . '"' . ((int)setting('rl_win', '60') === $v ? ' selected' : '') . '>' . $l . '</option>';
    echo '</select></label><button class="btn go sv">Save security settings</button></form></div>'
      ;
  } else {
    echo '<div class="adm-card"><h3>Search engines</h3><form method="post" class="cform">' . a_csrf()
      . adm_sw('seo_sitemap', setting('seo_sitemap', '1') !== '0', 'Publish the sitemap (/sitemap.xml)')
      . adm_sw('seo_hide', setting('seo_hide', '0') === '1', 'Hide the whole site from search engines (use only while building)')
      . '<label>Extra lines for robots.txt (optional, for example <code>Disallow: /private/</code>)<textarea name="robots_extra" rows="3" maxlength="2000">' . e(setting('robots_extra', '')) . '</textarea></label><button class="btn go sv">Save</button></form></div>'
      . '<p class="adm-note">The title, description and text of each page are edited in <a href="' . e(a_base()) . '/pages">Pages</a>. Site verification tags and the AdSense script go into the Head code slot in <a href="' . e(a_base()) . '/ads">Ads</a>.</p>';
  }
  a_close();
}

// =================================================================== PROFILE (change password)
function adm_profile(array $user): void {
  $err = '';
  if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && a_post_ok()) {
    $cur = (string)($_POST['cur'] ?? ''); $n1 = (string)($_POST['n1'] ?? ''); $n2 = (string)($_POST['n2'] ?? '');
    if (($e = upd_pw_ok($user, $cur)) !== '') $err = $e === 'Password is wrong.' ? 'Current password is wrong.' : $e;
    elseif (strlen($n1) < 12 || strlen($n1) > 1024) $err = 'New password must be at least 12 characters.';
    elseif ($n1 !== $n2) $err = 'New passwords do not match.';
    else { dbexec('UPDATE admin_users SET pass_hash = ? WHERE id = ?', [password_hash($n1, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT), $user['id']]); session_regenerate_id(true); a_flash('Password changed.'); a_go('profile'); }
  }
  a_open('Profile', $user);
  echo a_hd('Profile', 'Signed in as <b>' . e((string)$user['username']) . '</b>. Change your password here, or log out from the Profile menu at the top right.') . ($err !== '' ? '<p class="msg err" role="alert">' . e($err) . '</p>' : '')
    . '<div class="adm-card"><h3>Change password</h3><p>Use at least 12 characters. A long phrase is the strongest choice.</p><form method="post" class="cform" autocomplete="off">' . a_csrf()
    . '<label>Current password<input name="cur" type="password" required autocomplete="current-password"></label><label>New password (12+ characters)<input name="n1" type="password" required minlength="12" autocomplete="new-password"></label>'
    . '<label>Repeat new password<input name="n2" type="password" required minlength="12" autocomplete="new-password"></label><button class="btn go sv">Change password</button></form></div>';
  a_close();
}
