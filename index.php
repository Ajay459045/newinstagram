<?php
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/pages.php';
require __DIR__ . '/app/layout.php';
$route = trim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH), '/');
if ($route === 'index.php') $route = '';
$ap = trim((string)cfg('admin_path', ''), '/');
if ($ap !== '' && strpos($ap, 'CHANGE') === false && ($route === $ap || str_starts_with($route, $ap . '/'))) {
  require __DIR__ . '/app/admin.php'; admin_main(trim(substr($route, strlen($ap)), '/')); exit;
}
guard_public($route);   // maintenance mode + blocklists (Admin > Settings)
// ---- language prefix: /hi/about, /es/... ; English has no prefix ----
$seg = explode('/', $route, 2); $first = $seg[0]; $rest = $seg[1] ?? '';
if ($first !== '' && isset(LANGS[$first])) {
  setcookie('lang', $first, ['expires' => time() + 31536000, 'path' => '/', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true, 'samesite' => 'Lax']);
  if ($first === 'en') { header('Location: ' . ($rest === '' ? '/' : '/' . $rest), true, 302); exit; }
  $GLOBALS['LANG'] = $first; $route = trim($rest, '/');
} elseif ($route === '' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET' && isset($_COOKIE['lang']) && isset(LANGS[$_COOKIE['lang']]) && $_COOKIE['lang'] !== 'en') {
  header('Location: /' . $_COOKIE['lang'], true, 302); exit;
}
$GLOBALS['ROUTE'] = $route;
function pg(string $slug, array $d): array {        // merge admin-edited values over built-in defaults
  $r = page_row($slug); if (!$r || lang() !== 'en') return $d;
  foreach (['title', 'desc' => 'meta_desc', 'h1', 'intro'] as $k => $col) { $key = is_int($k) ? $col : $k; if (trim((string)$r[$col]) !== '') $d[$key] = $r[$col]; }
  if (trim((string)($r['body'] ?? '')) !== '') $d['body'] = $r['body'];
  return $d;
}
if ($route === 'twitter-downloader') { header('Location: /x-downloader', true, 301); exit; }
if ($route === 'robots.txt') {
  header('Content-Type: text/plain');
  if (setting('seo_hide', '0') === '1') { echo "User-agent: *\nDisallow: /\n"; exit; }
  echo "User-agent: *\nAllow: /\nDisallow: /api/\n"; $x = trim(setting('robots_extra', '')); if ($x !== '') echo $x . "\n";
  if (setting('seo_sitemap', '1') !== '0') echo "\nSitemap: " . base_url() . "/sitemap.xml\n";
  exit;
}
if ($route === 'ads.txt') { $t = trim(setting('ads_txt', '')); if ($t === '') { http_response_code(404); exit; } header('Content-Type: text/plain; charset=utf-8'); echo $t . "\n"; exit; }
if ($route === 'app-ads.txt') { $t = trim(setting('app_ads_txt', '')); if ($t === '') { http_response_code(404); exit; } header('Content-Type: text/plain; charset=utf-8'); echo $t . "\n"; exit; }
if ($route === 'sitemap.xml') {
  if (setting('seo_sitemap', '1') === '0' || setting('seo_hide', '0') === '1') { http_response_code(404); exit; }
  header('Content-Type: application/xml; charset=utf-8');
  echo '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
  $u = ['']; foreach (all_pages() as $s => $p) if (platform_on($p[0])) $u[] = $s; foreach (array_keys(STATIC_PAGES) as $s) $u[] = $s;
  foreach (array_keys(LANGS) as $lc) foreach ($u as $s) echo '<url><loc>' . e(base_url() . lurl('/' . $s, $lc)) . '</loc></url>';
  echo '</urlset>'; exit;
}
if ($route === '') {
  head('YTDown – YouTube & Instagram Video Downloader', 'Download public YouTube videos, Shorts and Instagram Reels in available formats.', '/'); ?>
<section class="yt-hero"><div class="wrap yt-hero-in"><div class="yt-badge"><span class="yt-play">▶</span> Fast video downloader</div><h1>Download YouTube &amp; Instagram videos in seconds</h1><p>Paste a public video link, choose an available quality, and save it to your device.</p><?php tool(); ?>
<div class="yt-trust"><span>✓ No sign-up</span><span>⚡ Fast processing</span><span>⇩ Quality options</span><span>◉ Mobile friendly</span></div></div></section>
<section class="yt-section"><div class="wrap"><div class="yt-section-head"><span>SUPPORTED PLATFORMS</span><h2>One simple downloader for your favourite videos</h2><p>YTDown recognises public links automatically. Start with YouTube and Instagram, then explore more supported platforms.</p></div><div class="yt-platforms"><a href="<?= e(lurl('/youtube-downloader')) ?>"><span class="yt-picon youtube">▶</span><b>YouTube</b><small>Videos &amp; Shorts</small></a><a href="<?= e(lurl('/instagram-reels-downloader')) ?>"><span class="yt-picon instagram">◎</span><b>Instagram</b><small>Reels &amp; posts</small></a><a href="<?= e(lurl('/tiktok-downloader')) ?>"><span class="yt-picon tiktok">♪</span><b>TikTok</b><small>Public videos</small></a><a href="<?= e(lurl('/facebook-downloader')) ?>"><span class="yt-picon facebook">f</span><b>Facebook</b><small>Public videos</small></a></div></div></section>
<section class="yt-section yt-soft"><div class="wrap"><div class="yt-section-head"><span>HOW IT WORKS</span><h2>Save a video in three steps</h2></div><div class="yt-steps"><article><i>1</i><h3>Copy the link</h3><p>Copy a public YouTube or Instagram video URL from the app or browser.</p></article><article><i>2</i><h3>Paste &amp; process</h3><p>Paste it above. We inspect the link and show formats that are available.</p></article><article><i>3</i><h3>Choose &amp; download</h3><p>Pick your preferred quality and download the file directly to your device.</p></article></div></div></section>
<section class="yt-section"><div class="wrap yt-split"><div><span class="yt-overline">BUILT FOR EVERY SCREEN</span><h2>Fast, clean and easy to use</h2><p>Use YTDown on mobile, tablet or desktop. No account, browser extension or extra app is required.</p><ul><li>Public links only</li><li>Available video and audio formats</li><li>Clear download quality choices</li></ul></div><div class="yt-preview"><div class="yt-preview-top"><span></span><span></span><span></span></div><div class="yt-preview-play">▶</div><strong>Your download options are ready</strong><small>Select a format to save it.</small></div></div></section>
<section class="yt-section yt-faq"><div class="wrap"><div class="yt-section-head"><span>COMMON QUESTIONS</span><h2>Good to know</h2></div><details open><summary>Which links can I use?</summary><p>Paste a public YouTube video, YouTube Short, Instagram Reel or Instagram post link.</p></details><details><summary>Where do my downloads go?</summary><p>Your browser or device handles the download and saves it using its normal download location.</p></details><details><summary>Why might a link not work?</summary><p>Private, deleted, age-restricted or region-limited content may not be available for processing.</p></details></div></section>
<?php foot(); exit;
  $h = pg('home', ['title' => site_name() . ' – ' . hx('h1'), 'desc' => hx('desc'), 'h1' => hx('h1'), 'intro' => hx('intro')]);
  head($h['title'], $h['desc'], '/');
  $tabs = ['instagram-video-downloader' => ['instagram', 'Instagram'], 'facebook-downloader' => ['facebook', 'Facebook'], 'tiktok-downloader' => ['tiktok', 'TikTok'], 'x-downloader' => ['twitter', 'X'], 'pinterest-downloader' => ['pinterest', 'Pinterest'], 'reddit-downloader' => ['reddit', 'Reddit'], 'whatsapp-status-saver' => ['whatsapp', 'WhatsApp']];
  $rows = [
    ['instagram-reels-downloader', hx('r1_t'), hx('r1_x'), 'insta-reels', 'reel'],
    ['instagram-story-downloader', hx('r2_t'), hx('r2_x'), null, 'story'],
    ['instagram-audio-downloader', hx('r3_t'), hx('r3_x'), null, 'audio'],
    ['instagram-video-downloader', hx('r4_t'), hx('r4_x'), 'insta-video', 'reel'],
    ['instagram-photo-downloader', hx('r5_t'), hx('r5_x'), 'insta-photo', 'down']];
  $faq = array_map(fn($i) => [hx('q' . $i), hx('a' . $i)], range(1, 8));
  ?>
<section class="hero hero-ig"><div class="wrap"><span class="kicker"><?= pico('instagram', 'sm') ?><?= e(hx('kicker')) ?></span>
<h1><?= e($h['h1']) ?></h1><p class="lead"><?= e($h['intro']) ?></p>
<?php tool('', 'reel'); ?>
<ul class="trust"><li><?= ui('check') ?><span><?= e(hx('tr1')) ?></span></li><li><?= ui('shield') ?><span><?= e(hx('tr2')) ?></span></li><li><?= ui('bolt') ?><span><?= e(hx('tr3')) ?></span></li><li><?= ui('phone') ?><span><?= e(hx('tr4')) ?></span></li></ul>
<?php ad('header_below'); ?></div></section>
<section class="also" aria-label="Other platforms"><div class="wrap"><p class="also-t"><?= e(hx('also')) ?></p><div class="also-r"><?php $c = 0; foreach ($tabs as $sl => [$pk, $pn]): if ($pk === 'instagram' || !platform_on($pk)) continue; ?><a href="<?= e(lurl('/' . $sl)) ?>"><?= pico($pk, 'sm') ?><span><?= e($pn) ?></span></a><?php endforeach; ?><a class="also-more" href="#platforms"><?= e(hx('more')) ?></a></div></div></section>
<section class="sec"><div class="sec-h"><span class="eyebrow">Instagram</span><h2><?= e(hx('s1_h')) ?></h2><p><?= e(hx('s1_p')) ?></p></div>
<?php foreach ($rows as $i => [$sl, $ttl, $txt, $img, $ic]): ?><div class="tool-box<?= $i % 2 ? ' rev' : '' ?>"><div class="tool-info"><span class="kick-i"><?= ui($ic, 'ui') ?></span><h3><a href="<?= e(lurl('/' . $sl)) ?>"><?= e($ttl) ?></a></h3><p><?= e($txt) ?></p><a class="more-a" href="<?= e(lurl('/' . $sl)) ?>"><?= e(hx('open', ['{n}' => $ttl])) ?></a></div>
<div class="tool-thumb"><?php if ($img): ?><img src="/assets/img/thumb/<?= e($img) ?>.jpg" alt="<?= e($ttl) ?>" loading="lazy" width="560" height="406"><?php else: ?><div class="art art-<?= e($ic) ?>"><?= ui($ic, 'art-i') ?></div><?php endif; ?></div></div><?php endforeach; ?>
<?php ad('content_mid'); ?></section>
<section class="sec" id="platforms"><div class="sec-h"><span class="eyebrow"><?= e(hx('pl_eb')) ?></span><h2><?= e(hx('pl_h')) ?></h2><p><?= e(hx('pl_p')) ?></p></div>
<ul class="pgrid"><?php foreach (all_pages() as $s => $p): if (!platform_on($p[0]) || $p[0] === 'instagram') continue; ?><li><a href="<?= e(lurl('/' . $s)) ?>"><?= pico($p[0], 'lg') ?><span><b><?= e($p[1]) ?></b><small><?= e(st_label($p[6])) ?></small></span></a></li><?php endforeach; ?></ul></section>
<section class="sec"><div class="sec-h"><span class="eyebrow"><?= e(hx('why_eb', ['{s}' => site_name()])) ?></span><h2><?= e(hx('why_h')) ?></h2><p><?= e(hx('why_p')) ?></p></div>
<div class="feats"><div class="feat"><span class="ic"><?= ui('bolt') ?></span><div><h3><?= e(hx('f1_h')) ?></h3><p><?= e(hx('f1_p')) ?></p></div></div>
<div class="feat"><span class="ic"><?= ui('shield') ?></span><div><h3><?= e(hx('f2_h')) ?></h3><p><?= e(hx('f2_p')) ?></p></div></div>
<div class="feat"><span class="ic"><?= ui('check') ?></span><div><h3><?= e(hx('f3_h')) ?></h3><p><?= e(hx('f3_p')) ?></p></div></div>
<div class="feat"><span class="ic"><?= ui('audio') ?></span><div><h3><?= e(hx('f4_h')) ?></h3><p><?= e(hx('f4_p')) ?></p></div></div>
<div class="feat"><span class="ic"><?= ui('phone') ?></span><div><h3><?= e(hx('f5_h')) ?></h3><p><?= e(hx('f5_p')) ?></p></div></div>
<div class="feat"><span class="ic"><?= ui('down') ?></span><div><h3><?= e(hx('f6_h')) ?></h3><p><?= e(hx('f6_p')) ?></p></div></div></div></section>
<section class="sec"><div class="sec-h"><span class="eyebrow"><?= e(hx('st_eb')) ?></span><h2><?= e(t('how_h')) ?></h2></div><p class="note"><b><?= e(hx('note_b')) ?></b> <span><?= e(hx('note_t')) ?></span></p><div class="steps3"><div class="step"><h3><?= e(t('s1')) ?></h3><p><?= e(t('s1d')) ?></p></div><div class="step"><h3><?= e(t('s2')) ?></h3><p><?= e(t('s2d')) ?></p></div><div class="step"><h3><?= e(t('s3')) ?></h3><p><?= e(t('s3d')) ?></p></div></div></section>
<section class="sec"><div class="igd-info"><h2><?= e(strtoupper(site_name())) ?> — <?= e(hx('info_h')) ?></h2><p><?= e(hx('info_p1', ['{s}' => site_name()])) ?></p><p><?= e(hx('info_p2')) ?></p></div></section>
<section class="sec faq"><div class="sec-h"><span class="eyebrow"><?= e(hx('help_eb')) ?></span><h2><?= e(t('faq_h')) ?></h2></div>
<?php foreach ($faq as [$q, $a]): ?><details class="q"><summary><?= e($q) ?></summary><p><?= e($a) ?></p></details><?php endforeach; ?></section>
<section class="cta-w"><div class="cta"><h2><?= e(hx('cta_h')) ?></h2><p><?= e(hx('cta_p')) ?></p><a class="btn" href="#tool"><?= ui('down') ?><span><?= e(hx('cta_b')) ?></span></a></div></section>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faq)], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php foot(); exit; }
$all = all_pages();
if (isset($all[$route]) && platform_on($all[$route][0])) {
  [$pf, $nav, $title, $desc, $h1, $intro, $st, $secs] = $all[$route];
  $d = pg($route, ['title' => $title, 'desc' => $desc, 'h1' => lang() === 'en' ? $h1 : t('dl_h1', ['{n}' => $nav]), 'intro' => lang() === 'en' ? $intro : t('dl_p', ['{n}' => $nav])]);
  head($d['title'], $d['desc'], '/' . $route, ['Home' => '/', $nav => '/' . $route]);
  ?><section class="hero"><div class="wrap"><nav class="crumbs" aria-label="Breadcrumb"><a href="<?= e(lurl('/')) ?>"><?= e(t('nav_home')) ?></a> / <?= e($nav) ?></nav><div class="ph"><?= pico($pf, 'lg') ?><span class="tag"><?= e(st_label($st)) ?></span></div><h1><?= e($d['h1']) ?></h1><p class="lead"><?= e($d['intro']) ?></p>
<?php if ($pf === 'whatsapp'): ?>
<div class="tool" id="wa" data-i18n="<?= e(js_i18n()) ?>"><label class="btn go filebtn" for="wafile"><?= e(t('wa_choose')) ?></label><input id="wafile" type="file" accept="image/*,video/*" class="sr"><p id="wamsg" class="msg" role="status" aria-live="polite"></p><div id="wapreview"></div></div>
<?php elseif ($pf === 'youtube' && !cfg('allow_youtube', false)): ?><div class="tool"><p><?= e(t('e_youtube_blocked')) ?></p></div>
<?php else: tool($pf, $pf === 'instagram' ? ($route === 'instagram-story-downloader' ? 'story' : ($route === 'instagram-audio-downloader' ? 'audio' : 'reel')) : null); endif; ad('header_below'); ?></div></section>
<section class="wrap narrow"><?php if (!empty($d['body'])): echo render_body($d['body']); else: $i = 0; foreach ($secs as [$sh, $t]): ?><h2><?= e($sh) ?></h2><p><?= e($t) ?></p><?php if (++$i === 2) ad('content_mid'); endforeach; endif; ?>
<p class="more-l"><a href="<?= e(lurl('/')) ?>"><?= e(t('nav_all')) ?></a> · <a href="<?= e(lurl('/about')) ?>"><?= e(t('nav_about')) ?></a> · <a href="<?= e(lurl('/disclaimer')) ?>"><?= e(t('ft_disc')) ?></a></p>
<h2 class="strip-h"><?= e(t('nav_all')) ?></h2><ul class="pgrid"><?php $n = 0; foreach (all_pages() as $s2 => $p2): if (!platform_on($p2[0]) || $s2 === $route || $p2[0] === $pf) continue; if (++$n > 8) break; ?><li><a href="<?= e(lurl('/' . $s2)) ?>"><?= pico($p2[0], 'lg') ?><span><b><?= e($p2[1]) ?></b></span></a></li><?php endforeach; ?></ul></section><?php foot(); exit;
}
if (isset(STATIC_PAGES[$route])) {
  [$title, $h1, $body] = STATIC_PAGES[$route];
  $d = pg($route, ['title' => $title, 'desc' => $h1 . ' for ' . site_name() . '.', 'h1' => $h1, 'intro' => '', 'body' => $body]);
  $msg = ''; $ok = false;
  if ($route === 'contact' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $n = trim((string)($_POST['name'] ?? '')); $m = trim((string)($_POST['email'] ?? '')); $s = trim((string)($_POST['subject'] ?? '')); $t = trim((string)($_POST['message'] ?? ''));
    if (!csrf_ok($_POST['csrf'] ?? null)) $msg = 'Session expired. Reload and try again.';
    elseif (!empty($_POST['website'])) $msg = 'Message not sent.';
    elseif (!rate_limit('contact')) $msg = 'Too many messages. Please try later.';
    elseif ($n === '' || $s === '' || $t === '' || mb_strlen($n) > 100 || mb_strlen($s) > 150 || mb_strlen($t) > 3000 || !filter_var($m, FILTER_VALIDATE_EMAIL) || strlen($m) > 150) $msg = 'Please fill every field with a valid email.';
    else {
      $saved = dbexec('INSERT INTO contact_messages (name, email, subject, message, ip_hash) VALUES (?,?,?,?,?)', [$n, $m, $s, $t, hash('sha256', client_ip())]);
      $mailed = false;
      if (cfg('contact_email')) {
        $hdr = 'From: ' . site_name() . ' <noreply@' . preg_replace('/^www\./', '', (string)parse_url(base_url(), PHP_URL_HOST)) . ">\r\nReply-To: " . str_replace(["\r", "\n"], '', $m);
        $mailed = @mail((string)cfg('contact_email'), '[Contact] ' . str_replace(["\r", "\n"], ' ', $s), "From: $n <$m>\n\n$t", $hdr);
      }
      $ok = $saved || $mailed;
      $msg = $ok ? 'Thank you. Your message was received.' : 'Sorry, your message could not be saved right now. Please try again later.';
    }
  }
  head($d['title'], $d['desc'], '/' . $route, ['Home' => '/', $d['h1'] => '/' . $route]);
  ?><section class="wrap narrow page"><h1><?= e($d['h1']) ?></h1>
<?php if ($route === 'contact'): ?><?php if ($msg): ?><p class="msg <?= $ok ? 'okc' : 'err' ?>" role="status"><?= e($msg) ?></p><?php endif; ?>
<?php if (!empty($d['body'])) echo render_body($d['body']); ?>
<form method="post" action="<?= e(lurl('/contact')) ?>" class="cform"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input class="hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">
<label>Name<input name="name" required maxlength="100"></label><label>Email<input name="email" type="email" required maxlength="150"></label><label>Subject<input name="subject" required maxlength="150"></label><label>Message<textarea name="message" rows="6" required maxlength="3000"></textarea></label><button class="btn go">Send message</button></form>
<?php else: echo render_body((string)$d['body']); endif; ?></section><?php foot(); exit;
}
head('Page not found – ' . site_name(), 'The page you requested does not exist.', '/' . $route, [], 404);
?><section class="wrap narrow page"><h1>Page not found</h1><p>That page does not exist. <a href="<?= e(lurl('/')) ?>">Home</a>.</p></section><?php foot();
