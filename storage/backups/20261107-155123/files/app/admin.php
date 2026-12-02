<?php
declare(strict_types=1);
/** Admin panel. Reached only via /<admin_path>/ ; every action needs a valid session, CSRF token and same-origin POST. */
require_once __DIR__ . '/icons.php';
require_once __DIR__ . '/updater.php';
const A_IDLE = 1800, A_MAX = 28800;

function a_base(): string { return '/' . trim((string)cfg('admin_path'), '/'); }
function a_go(string $sub = ''): void { header('Location: ' . a_base() . ($sub !== '' ? '/' . $sub : '/'), true, 303); exit; }
function a_csrf(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function a_flash(?string $m = null): ?string {
  if ($m !== null) { $_SESSION['flash'] = $m; return null; }
  $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f;
}
function a_hd(string $title, string $sub = ''): string { return '<div class="adm-head"><h1>' . e($title) . '</h1>' . ($sub !== '' ? '<p>' . $sub . '</p>' : '') . '</div>'; }
function a_open(string $title, ?array $user = null): void {
  header("Content-Security-Policy: default-src 'none'; style-src 'self'; img-src 'self' data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
  header('X-Frame-Options: DENY');
  $b = a_base(); $GLOBALS['A_SHELL'] = (bool)$user; $cur = explode('/', (string)($GLOBALS['A_SUB'] ?? ''))[0];
  echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . e($title) . ' &ndash; Admin</title><link rel="stylesheet" href="/assets/css/style.css?v=' . (int)@filemtime(__DIR__ . '/../assets/css/style.css') . '"></head><body class="adm">' . icon_sprite();
  if (!$user) { echo '<div class="adm-login">'; return; }
  $unread = (int)(dbrows('SELECT COUNT(*) AS c FROM contact_messages WHERE is_read = 0')[0]['c'] ?? 0);
  echo '<div class="adm-shell"><aside class="adm-side"><a class="adm-brand" href="' . e($b) . '/"><svg class="logo-m" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="#i-logo"/></svg><span>' . e(site_name()) . '<small>Admin panel</small></span></a><nav class="adm-nav" aria-label="Admin">';
  foreach ([['', 'Dashboard', 'dash'], ['pages', 'Pages', 'pages'], ['ads', 'Ads', 'ads'], ['platforms', 'Platforms', 'layers'], ['tester', 'Link tester', 'flask'], ['system', 'System check', 'check'], ['settings', 'Settings', 'gear'], ['messages', 'Messages', 'mail'], ['update', 'Update', 'up'], ['password', 'Password', 'key']] as [$sub, $lb, $ic])
    echo '<a href="' . e($b) . '/' . $sub . '"' . ($cur === $sub ? ' class="on"' : '') . '>' . ui($ic, 'ai') . '<span>' . e($lb) . '</span>' . ($sub === 'messages' && $unread ? '<em>' . $unread . '</em>' : '') . '</a>';
  echo '</nav><form method="post" action="' . e($b) . '/logout" class="adm-out">' . a_csrf() . '<button class="btn ghost">' . ui('logout', 'ai') . '<span>Log out (' . e($user['username']) . ')</span></button></form></aside><div class="adm-main"><div class="adm-top"><span>Hello, <b>' . e($user['username']) . '</b></span><a href="/" target="_blank" rel="noopener">View site</a></div><main class="adm-body">';
  if ($f = a_flash()) echo '<p class="adm-flash" role="status">' . e($f) . '</p>';
}
function a_close(): void { echo !empty($GLOBALS['A_SHELL']) ? '</main></div></div>' : '</div>'; echo '</body></html>'; }
function a_post_ok(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && csrf_ok($_POST['csrf'] ?? null); }
function a_clip(string $k, int $max): string { return mb_substr(trim((string)($_POST[$k] ?? '')), 0, $max); }
function a_save_setting(string $k, string $v): void { dbexec('INSERT INTO settings (k, v) VALUES (?, ?) ON DUPLICATE KEY UPDATE v = VALUES(v)', [$k, $v]); }

function a_throttled(string $username): bool {
  $r = dbrows('SELECT COALESCE(SUM(ip_hash = ?), 0) AS a, COALESCE(SUM(username = ?), 0) AS b FROM login_attempts WHERE created_at > (NOW() - INTERVAL 15 MINUTE)', [hash('sha256', client_ip()), $username]);
  return $r && ((int)$r[0]['a'] >= 10 || (int)$r[0]['b'] >= 5);
}
function a_user(): ?array {
  if (empty($_SESSION['a_id'])) return null;
  $ua = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
  if (time() - (int)($_SESSION['a_seen'] ?? 0) > A_IDLE || time() - (int)($_SESSION['a_start'] ?? 0) > A_MAX || !hash_equals((string)($_SESSION['a_ua'] ?? ''), $ua)) { a_end(); return null; }
  $_SESSION['a_seen'] = time();
  $r = dbrows('SELECT id, username FROM admin_users WHERE id = ?', [(int)$_SESSION['a_id']]);
  if (!$r) { a_end(); return null; }
  return $r[0];
}
function a_end(): void { unset($_SESSION['a_id'], $_SESSION['a_seen'], $_SESSION['a_start'], $_SESSION['a_ua'], $_SESSION['csrf']); session_regenerate_id(true); }

function a_login(): void {
  $err = '';
  if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $u = mb_substr(trim((string)($_POST['username'] ?? '')), 0, 60); $p = (string)($_POST['password'] ?? '');
    if (!csrf_ok($_POST['csrf'] ?? null)) $err = 'Session expired. Reload and try again.';
    elseif (a_throttled($u)) $err = 'Too many attempts. Try again in 15 minutes.';
    else {
      $row = dbrows('SELECT id, pass_hash FROM admin_users WHERE username = ?', [$u])[0] ?? null;
      $hash = $row['pass_hash'] ?? password_hash('dummy-' . bin2hex(random_bytes(4)), PASSWORD_BCRYPT, ['cost' => 12]);   // equalise timing for unknown users
      if ($row && strlen($p) <= 1024 && password_verify($p, $hash)) {
        session_regenerate_id(true);
        $_SESSION['a_id'] = (int)$row['id']; $_SESSION['a_start'] = $_SESSION['a_seen'] = time(); $_SESSION['a_ua'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        unset($_SESSION['csrf']);
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT;
        if (password_needs_rehash($row['pass_hash'], $algo)) dbexec('UPDATE admin_users SET pass_hash = ? WHERE id = ?', [password_hash($p, $algo), $row['id']]);
        dbexec('UPDATE admin_users SET last_login = NOW() WHERE id = ?', [$row['id']]);
        dbexec('DELETE FROM login_attempts WHERE username = ? OR created_at < (NOW() - INTERVAL 1 DAY)', [$u]);
        a_go();
      }
      dbexec('INSERT INTO login_attempts (ip_hash, username) VALUES (?, ?)', [hash('sha256', client_ip()), $u]);
      usleep(random_int(300000, 700000));
      $err = 'Invalid username or password.';
    }
  }
  a_open('Login');
  echo '<div class="login-card"><svg class="logo-m" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="#i-logo"/></svg><h1>Admin login</h1><p>Sign in to manage your site.</p>' . ($err ? '<p class="msg err" role="alert">' . e($err) . '</p>' : '')
    . '<form method="post" class="cform" autocomplete="off">' . a_csrf() . '<label>Username<input name="username" required maxlength="60" autocomplete="username"></label><label>Password<input name="password" type="password" required maxlength="1024" autocomplete="current-password"></label><button class="btn go">Log in</button></form></div>';
  a_close();
}

function a_slugs(): array {
  $s = ['home' => 'Homepage'];
  foreach (all_pages() as $k => $p) $s[$k] = $p[1] . ' page';
  foreach (STATIC_PAGES as $k => $p) $s[$k] = $p[1];
  return $s;
}
function a_defaults(string $slug): array {
  if ($slug === 'home') return ['title' => site_name() . ' – Free Social Media Link Downloader', 'desc' => '', 'h1' => 'Download public media from any link', 'intro' => '', 'body' => ''];
  $all = all_pages();
  if (isset($all[$slug])) { $p = $all[$slug]; $b = ''; foreach ($p[7] as [$h, $t]) $b .= "## $h\n$t\n\n"; return ['title' => $p[2], 'desc' => $p[3], 'h1' => $p[4], 'intro' => $p[5], 'body' => trim($b)]; }
  [$t, $h1, $body] = STATIC_PAGES[$slug];
  return ['title' => $t, 'desc' => $h1 . ' for ' . site_name() . '.', 'h1' => $h1, 'intro' => '', 'body' => $body];
}

function admin_main(string $sub): void {
  $GLOBALS['A_SUB'] = $sub;
  header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: no-store'); header('Referrer-Policy: same-origin');
  $ips = cfg('admin_ips', []);
  if ($ips && !in_array(client_ip(), $ips, true)) { http_response_code(404); echo 'Not found'; return; }
  $post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
  if ($post) {   // same-origin check on top of CSRF token
    $o = $_SERVER['HTTP_ORIGIN'] ?? ''; $h = preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
    if ($o !== '' && parse_url($o, PHP_URL_HOST) !== $h) { http_response_code(403); echo 'Forbidden'; return; }
  }
  if (!db()) { a_open('Error'); echo '<p class="msg err">Database is not connected. Check app/config.php.</p>'; a_close(); return; }
  if ($sub === 'login') { a_login(); return; }
  $user = a_user();
  if (!$user) a_go('login');
  if ($sub === 'logout') { if (a_post_ok()) a_end(); a_go('login'); }

  switch ($sub) {
    case '': {
      $unread = (int)(dbrows('SELECT COUNT(*) AS c FROM contact_messages WHERE is_read = 0')[0]['c'] ?? 0);
      $off = (int)(dbrows('SELECT COUNT(*) AS c FROM platforms WHERE enabled = 0')[0]['c'] ?? 0);
      $edited = (int)(dbrows('SELECT COUNT(*) AS c FROM pages')[0]['c'] ?? 0); $msgs = (int)(dbrows('SELECT COUNT(*) AS c FROM contact_messages')[0]['c'] ?? 0);
      $ads = setting('ads_enabled', '0') === '1'; $res = (bool)((cfg('vps', [])['enabled'] ?? false)); $b = e(a_base());
      a_open('Dashboard', $user);
      echo a_hd('Dashboard', 'Your site at a glance.') . '<div class="stats">'
        . '<a class="stat s1" href="' . $b . '/messages"><span class="stat-i">' . ui('mail', 'ai') . '</span><b>' . $unread . '</b><small>Unread messages</small></a>'
        . '<a class="stat s2" href="' . $b . '/ads"><span class="stat-i">' . ui('ads', 'ai') . '</span><b>' . ($ads ? 'ON' : 'OFF') . '</b><small>Ads</small></a>'
        . '<a class="stat s3" href="' . $b . '/platforms"><span class="stat-i">' . ui('layers', 'ai') . '</span><b>' . $off . '</b><small>Platforms switched off</small></a>'
        . '<a class="stat s4" href="' . $b . '/system"><span class="stat-i">' . ui('bolt', 'ai') . '</span><b>' . ($res ? 'Enabled' : 'Disabled') . '</b><small>Download resolver</small></a></div>'
        . '<h2 class="adm-h2">Quick actions</h2><div class="qa">'
        . '<a href="' . $b . '/pages/edit?slug=home">' . ui('pages', 'ai') . '<span>Edit homepage text</span></a>'
        . '<a href="' . $b . '/tester">' . ui('flask', 'ai') . '<span>Test a link that fails</span></a>'
        . '<a href="' . $b . '/system">' . ui('check', 'ai') . '<span>Check the system</span></a>'
        . '<a href="' . $b . '/password">' . ui('key', 'ai') . '<span>Change password</span></a></div>'
        . '<div class="adm-card"><h3>Content</h3><p>' . $edited . ' page(s) have custom text. ' . $msgs . ' message(s) received in total.</p></div>';
      a_close(); return;
    }
    case 'pages': {
      a_open('Pages', $user); echo a_hd('Pages', 'Edit the text of any page. Pages you have not edited use the built-in text.') . '<div class="plist2">';
      foreach (a_slugs() as $s => $label) { $ed = page_row($s); echo '<a class="prow" href="' . e(a_base()) . '/pages/edit?slug=' . e(urlencode($s)) . '"><span class="pn">' . ui('pages', 'ai') . e($label) . '</span><span class="pill' . ($ed ? ' on' : '') . '">' . ($ed ? 'Edited' : 'Default') . '</span></a>'; }
      echo '</div>'; a_close(); return;
    }
    case 'pages/edit': {
      $slug = (string)($_GET['slug'] ?? $_POST['slug'] ?? ''); $slugs = a_slugs();
      if (!isset($slugs[$slug])) a_go('pages');
      if ($post && a_post_ok()) {
        if (isset($_POST['reset'])) { dbexec('DELETE FROM pages WHERE slug = ?', [$slug]); a_flash('Reset to default.'); }
        else { dbexec('INSERT INTO pages (slug, title, meta_desc, h1, intro, body) VALUES (?,?,?,?,?,?) ON DUPLICATE KEY UPDATE title = VALUES(title), meta_desc = VALUES(meta_desc), h1 = VALUES(h1), intro = VALUES(intro), body = VALUES(body)',
          [$slug, a_clip('title', 200), a_clip('meta_desc', 300), a_clip('h1', 200), a_clip('intro', 1000), a_clip('body', 30000)]); a_flash('Saved.'); }
        a_go('pages/edit?slug=' . urlencode($slug));
      }
      $d = a_defaults($slug); $r = page_row($slug);
      $v = fn(string $col, string $key) => $r && trim((string)$r[$col]) !== '' ? (string)$r[$col] : $d[$key];
      a_open('Edit page', $user);
      echo a_hd($slugs[$slug], 'Body format: a blank line between paragraphs, <code>## Heading</code> for headings, lines starting with <code>- </code> for bullet lists. HTML is shown as plain text for safety.')
        . '<div class="adm-card"><form method="post" class="cform">' . a_csrf() . '<input type="hidden" name="slug" value="' . e($slug) . '">'
        . '<label>Page title (browser tab / Google)<input name="title" maxlength="200" value="' . e($v('title', 'title')) . '"></label>'
        . '<label>Meta description<input name="meta_desc" maxlength="300" value="' . e($v('meta_desc', 'desc')) . '"></label>'
        . '<label>Main heading (H1)<input name="h1" maxlength="200" value="' . e($v('h1', 'h1')) . '"></label>'
        . '<label>Intro text<textarea name="intro" rows="3" maxlength="1000">' . e($v('intro', 'intro')) . '</textarea></label>'
        . '<label>Body<textarea name="body" rows="16" maxlength="30000">' . e($v('body', 'body')) . '</textarea></label>'
        . '<div class="btn-row"><button class="btn go sv">Save</button><button class="btn ghost" name="reset" value="1">Reset to default (no confirmation)</button></div></form></div>';
      a_close(); return;
    }
    case 'ads': {
      if ($post && a_post_ok()) {
        a_save_setting('ads_enabled', isset($_POST['ads_enabled']) ? '1' : '0');
        foreach (dbrows('SELECT slot FROM ad_slots') as $r) { $s = $r['slot'];
          dbexec('UPDATE ad_slots SET enabled = ?, network = ?, code = ? WHERE slot = ?', [isset($_POST['en'][$s]) ? 1 : 0, mb_substr(trim((string)($_POST['net'][$s] ?? '')), 0, 40), mb_substr(trim((string)($_POST['code'][$s] ?? '')), 0, 20000), $s]); }
        a_flash('Ads saved.'); a_go('ads');
      }
      a_open('Ads', $user);
      echo a_hd('Ads manager', 'Paste the ad code from Google AdSense or any other network. A slot shows only when the master switch and its own switch are on and it has code. Ad code runs on your public pages, so paste only code you trust. When ads are on, the site relaxes its security policy so ad scripts can load.')
        . '<form method="post">' . a_csrf() . '<div class="adm-card"><label class="chk"><input type="checkbox" name="ads_enabled" value="1"' . (setting('ads_enabled', '0') === '1' ? ' checked' : '') . '><span class="sw" aria-hidden="true"></span> Master switch: show ads on the site</label></div>';
      foreach (dbrows("SELECT slot, label, network, code, enabled FROM ad_slots ORDER BY FIELD(slot, 'head_code', 'header_below', 'result_below', 'content_mid', 'footer_above')") as $r) {
        $s = e($r['slot']);
        echo '<fieldset class="slot adm-card"><legend>' . e($r['label']) . '</legend><label class="chk"><input type="checkbox" name="en[' . $s . ']" value="1"' . ($r['enabled'] ? ' checked' : '') . '><span class="sw" aria-hidden="true"></span> Enabled</label>'
          . '<div class="cform"><label>Network name (for your reference)<input name="net[' . $s . ']" maxlength="40" value="' . e($r['network']) . '"></label>'
          . '<label>Ad code<textarea class="code" name="code[' . $s . ']" rows="5" maxlength="20000">' . e((string)$r['code']) . '</textarea></label></div></fieldset>';
      }
      echo '<button class="btn go sv">Save ads</button></form><p class="adm-note">Also set your <a href="' . e(a_base()) . '/settings">ads.txt</a> lines in Settings.</p>'; a_close(); return;
    }
    case 'platforms': {
      if ($post && a_post_ok()) { foreach (dbrows('SELECT pkey FROM platforms') as $r) dbexec('UPDATE platforms SET enabled = ? WHERE pkey = ?', [isset($_POST['en'][$r['pkey']]) ? 1 : 0, $r['pkey']]); a_flash('Platforms saved.'); a_go('platforms'); }
      a_open('Platforms', $user);
      echo a_hd('Platforms', 'Switched-off platforms disappear from the site, their pages return 404, and the resolver refuses their links.') . '<form method="post">' . a_csrf() . '<div class="ptogs">';
      foreach (dbrows('SELECT pkey, name, enabled FROM platforms ORDER BY sort_order') as $r) echo '<label class="ptog">' . pico((string)$r['pkey'], 'sm') . '<span class="pt-n">' . e($r['name']) . '</span><input type="checkbox" name="en[' . e($r['pkey']) . ']" value="1"' . ($r['enabled'] ? ' checked' : '') . '><span class="sw" aria-hidden="true"></span></label>';
      echo '</div><button class="btn go sv">Save platforms</button></form>'; a_close(); return;
    }
    case 'settings': {
      if ($post && a_post_ok()) {
        a_save_setting('site_name', a_clip('site_name', 60)); a_save_setting('footer_text', a_clip('footer_text', 300)); a_save_setting('ads_txt', a_clip('ads_txt', 5000));
        a_flash('Settings saved.'); a_go('settings');
      }
      a_open('Settings', $user); echo a_hd('Settings', 'Your site name, footer text and ads.txt.')
        . '<div class="adm-card"><form method="post" class="cform">' . a_csrf()
        . '<label>Site name<input name="site_name" maxlength="60" value="' . e(site_name()) . '"></label>'
        . '<label>Footer text<input name="footer_text" maxlength="300" value="' . e(setting('footer_text', 'An independent link-based media lookup tool. Not affiliated with any social platform.')) . '"></label>'
        . '<label>ads.txt content (served at /ads.txt, for example <code>google.com, pub-0000000000000000, DIRECT, f08c47fec0942fa0</code>)<textarea name="ads_txt" rows="5" maxlength="5000">' . e(setting('ads_txt', '')) . '</textarea></label>'
        . '<button class="btn go">Save settings</button></form></div><p class="adm-note">Database, resolver token, domain and rate limits live in <code>app/config.php</code> on the server.</p>'; a_close(); return;
    }
    case 'messages': {
      if ($post && a_post_ok()) {
        $id = (int)($_POST['id'] ?? 0);
        if (isset($_POST['del'])) dbexec('DELETE FROM contact_messages WHERE id = ?', [$id]); else dbexec('UPDATE contact_messages SET is_read = 1 WHERE id = ?', [$id]);
        a_go('messages');
      }
      a_open('Messages', $user); echo a_hd('Contact messages', 'Messages sent from your contact page. The newest are first.'); $any = false;
      foreach (dbrows('SELECT id, name, email, subject, message, is_read, created_at FROM contact_messages ORDER BY id DESC LIMIT 100') as $m) { $any = true;
        echo '<article class="msgbox' . ($m['is_read'] ? '' : ' unread') . '"><div class="mb-h"><b>' . e($m['subject']) . '</b>' . ($m['is_read'] ? '' : '<span class="pill on">New</span>') . '</div><small>' . e($m['name']) . ' &lt;' . e($m['email']) . '&gt; &middot; ' . e($m['created_at']) . '</small><p>' . nl2br(e($m['message'])) . '</p>'
          . '<form method="post" class="inl">' . a_csrf() . '<input type="hidden" name="id" value="' . (int)$m['id'] . '"><button class="btn ghost">Mark read</button><button class="btn ghost" name="del" value="1">Delete</button></form></article>'; }
      if (!$any) echo '<div class="adm-card empty">No messages yet.</div>';
      a_close(); return;
    }
    case 'system': {
      a_open('System check', $user); echo a_hd('System check', 'Tests the download resolver and shows exactly what to fix.') . '<div class="checks">';
      foreach (Resolver::diagnose() as [$st, $tx]) echo '<div class="chk-i chk-' . e($st) . '"><b>' . strtoupper(e($st)) . '</b><span>' . e($tx) . '</span></div>';
      echo '</div><h2 class="adm-h2">Recent errors <small>(storage/app.log)</small></h2>';
      $f = ROOT . '/storage/app.log'; $lines = is_file($f) ? array_slice(file($f, FILE_IGNORE_NEW_LINES) ?: [], -25) : [];
      echo '<pre class="logbox">' . e($lines ? implode("\n", $lines) : 'No errors logged.') . '</pre>'; a_close(); return;
    }
    case 'tester': {
      @set_time_limit(100);
      $url = ''; $rep = null;
      if ($post && a_post_ok()) { $url = a_clip('url', 2048); $rep = Resolver::debug($url); }
      a_open('Link tester', $user);
      echo a_hd('Link tester', 'Paste a link that does not download. You will see exactly what the platform returned and why each file was kept or skipped.')
        . '<div class="adm-card"><form method="post" class="cform">' . a_csrf() . '<label>Link to test<input name="url" type="url" required maxlength="2048" placeholder="https://www.instagram.com/reel/..." value="' . e($url) . '"></label><button class="btn go">' . ui('flask', 'ai') . '<span>Test this link</span></button></form></div>';
      if ($rep !== null) {
        if (isset($rep['error']) && !array_key_exists('success', $rep)) { echo '<p class="msg err" role="alert">' . e((string)$rep['error']) . '</p>'; }
        else {
          $okr = !empty($rep['success']);
          echo '<div class="adm-card"><div class="rep-top"><span class="pill ' . ($okr ? 'on' : 'bad') . '">' . ($okr ? 'WORKS' : 'FAILED') . '</span><span class="pill">' . e((string)($rep['platform'] ?? '?')) . '</span><span class="pill">via ' . e((string)($rep['via'] ?? 'yt-dlp')) . '</span><span class="pill">yt-dlp ' . e((string)($rep['yt_dlp'] ?? '?')) . '</span><span class="pill ' . (!empty($rep['ffmpeg']) ? 'on' : 'warn') . '">ffmpeg ' . (!empty($rep['ffmpeg']) ? 'yes' : 'no') . '</span><span class="pill">' . (!empty($rep['cookies_used']) ? 'Instagram session used' : 'no login used') . '</span></div>';
          if (!$okr) {
            $code = (string)($rep['error'] ?? 'unknown');
            echo '<h3>Why it failed</h3><p><b>' . e($code) . '</b>: ' . e(Resolver::MSG[$code] ?? 'Unknown error.') . '</p>' . (!empty($rep['detail']) ? '<pre class="logbox">' . e((string)$rep['detail']) . '</pre>' : '');
          } else {
            echo '<h3>What visitors will see</h3><ul class="ticks">'; foreach ((array)($rep['variants'] ?? []) as $v) echo '<li><b>' . e((string)($v['label'] ?? '')) . '</b> <small>(' . e((string)($v['type'] ?? '')) . ', ' . e((string)($v['format'] ?? '')) . ')</small></li>'; echo '</ul>';
          }
          if (!empty($rep['formats'])) {
            echo '<h3>Files the platform returned</h3><div class="tbl-w"><table class="tbl"><thead><tr><th>ID</th><th>Type</th><th>Protocol</th><th>Video</th><th>Audio</th><th>Height</th><th>Verdict</th></tr></thead><tbody>';
            foreach ((array)$rep['formats'] as $f) echo '<tr><td>' . e((string)($f['id'] ?? '')) . '</td><td>' . e((string)($f['ext'] ?? '')) . '</td><td>' . e((string)($f['protocol'] ?? '')) . '</td><td>' . e((string)($f['vcodec'] ?? '-')) . '</td><td>' . e((string)($f['acodec'] ?? '-')) . '</td><td>' . e((string)($f['height'] ?? '')) . '</td><td><span class="pill ' . (($f['kind'] ?? '') === 'skip' ? 'warn' : 'on') . '">' . e((string)($f['kind'] ?? '')) . '</span> <small>' . e((string)($f['why'] ?? '')) . '</small></td></tr>';
            echo '</tbody></table></div>';
          }
          echo '</div>';
        }
      }
      a_close(); return;
    }
    case 'update': case 'update/review': case 'update/apply': case 'update/restore': { upd_page($sub, $user); return; }
    case 'password': {
      $err = '';
      if ($post && a_post_ok()) {
        $cur = (string)($_POST['cur'] ?? ''); $n1 = (string)($_POST['n1'] ?? ''); $n2 = (string)($_POST['n2'] ?? '');
        $row = dbrows('SELECT pass_hash FROM admin_users WHERE id = ?', [$user['id']])[0] ?? null;
        if (!$row || !password_verify($cur, $row['pass_hash'])) $err = 'Current password is wrong.';
        elseif (strlen($n1) < 12 || strlen($n1) > 1024) $err = 'New password must be at least 12 characters.';
        elseif ($n1 !== $n2) $err = 'New passwords do not match.';
        else { dbexec('UPDATE admin_users SET pass_hash = ? WHERE id = ?', [password_hash($n1, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT), $user['id']]); session_regenerate_id(true); a_flash('Password changed.'); a_go('password'); }
      }
      a_open('Password', $user); echo a_hd('Change password', 'Use at least 12 characters. A long phrase is the strongest choice.') . ($err ? '<p class="msg err" role="alert">' . e($err) . '</p>' : '')
        . '<div class="adm-card"><form method="post" class="cform" autocomplete="off">' . a_csrf() . '<label>Current password<input name="cur" type="password" required autocomplete="current-password"></label><label>New password (12+ characters)<input name="n1" type="password" required minlength="12" autocomplete="new-password"></label><label>Repeat new password<input name="n2" type="password" required minlength="12" autocomplete="new-password"></label><button class="btn go">Change password</button></form></div>';
      a_close(); return;
    }
  }
  http_response_code(404); a_open('Not found', $user); echo '<p>Not found.</p>'; a_close();
}
