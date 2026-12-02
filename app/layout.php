<?php
require_once __DIR__ . '/icons.php';
function head(string $title, string $desc, string $path, array $crumbs = [], int $status = 200, bool $noindex = false): void {
  http_response_code($status);
  if ($noindex) { header('X-Robots-Tag: noindex, nofollow'); header('Cache-Control: no-store'); }
  $hide = !$noindex && setting('seo_hide', '0') === '1';   // Admin > Settings > SEO
  if ($hide) header('X-Robots-Tag: noindex, nofollow');
  $ads = !$noindex && $status === 200 && ad_rows();
  header($ads
    ? "Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https:; media-src 'self' blob: https:; style-src 'self' 'unsafe-inline' https:; script-src 'self' 'unsafe-inline' https:; frame-src https:; connect-src 'self' https:; font-src https: data:; frame-ancestors 'self'; base-uri 'none'; form-action 'self'"
    : "Content-Security-Policy: default-src 'self'; img-src 'self' data: blob: https:; media-src 'self' blob:; style-src 'self'; script-src 'self'; frame-ancestors 'self'; base-uri 'none'; form-action 'self'");
  $url = base_url() . lurl($path); $sn = site_name();
  $ld = ['@context' => 'https://schema.org', '@graph' => [['@type' => 'WebSite', 'name' => $sn, 'url' => base_url() . '/']]];
  if ($crumbs) { $i = 0; $ld['@graph'][] = ['@type' => 'BreadcrumbList', 'itemListElement' => array_map(function ($n, $u) use (&$i) { return ['@type' => 'ListItem', 'position' => ++$i, 'name' => $n, 'item' => base_url() . lurl($u)]; }, array_keys($crumbs), $crumbs)]; }
?><!doctype html><html lang="<?= e(lang()) ?>" dir="<?= e(lang_dir()) ?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($title) ?></title><meta name="description" content="<?= e($desc) ?>">
<?php if ($status === 404 || $noindex || $hide): ?><meta name="robots" content="noindex,nofollow"><?php else: ?><link rel="canonical" href="<?= e($url) ?>"><?php foreach (LANGS as $lc => $_): ?><link rel="alternate" hreflang="<?= e($lc) ?>" href="<?= e(base_url() . lurl($path, $lc)) ?>"><?php endforeach; ?><link rel="alternate" hreflang="x-default" href="<?= e(base_url() . $path) ?>"><?php endif; ?>
<meta property="og:title" content="<?= e($title) ?>"><meta property="og:description" content="<?= e($desc) ?>"><meta property="og:type" content="website"><meta property="og:url" content="<?= e($url) ?>"><meta property="og:image" content="<?= e(base_url()) ?>/assets/img/thumbnail.png"><meta name="twitter:card" content="summary">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>"><meta name="theme-color" content="#5b3df5">
<link rel="icon" href="/assets/img/fav.ico"><link rel="apple-touch-icon" href="/assets/img/apple-icon-180x180.png">
<link rel="stylesheet" href="/assets/css/style.css?v=<?= (int)@filemtime(__DIR__ . '/../assets/css/style.css') ?>"><script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script><?php if ($ads) ad_head(); ?></head><body>
<a class="skip" href="#main">Skip to content</a>
<?= icon_sprite() ?>
<header class="hd"><div class="wrap hd-in"><a class="logo" href="<?= e(lurl('/')) ?>" aria-label="<?= e($sn) ?>"><svg class="logo-m" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="#i-logo"/></svg><span><?= e($sn) ?></span></a>
<button class="burger" type="button" aria-label="<?= e(t('menu')) ?>" aria-expanded="false" aria-controls="nav"><span class="bars" aria-hidden="true"></span></button>
<nav id="nav" class="nav" aria-label="Main"><a href="<?= e(lurl('/')) ?>"><?= e(t('nav_home')) ?></a>
<?php foreach (['/instagram-reels-downloader' => ['reel', hx('m_reel_l')], '/instagram-story-downloader' => ['story', hx('m_story_l')], '/instagram-audio-downloader' => ['audio', hx('m_audio_l')]] as $u => [$ic, $n]): if (platform_on('instagram')): ?><a href="<?= e(lurl($u)) ?>"><?= ui($ic, 'ui nv') ?><span><?= e($n) ?></span></a><?php endif; endforeach; ?>
<details class="more"><summary><?= ui('down') ?><span><?= e(t('nav_all')) ?></span></summary><div><?php foreach (all_pages() as $s => $p): if (!platform_on($p[0]) || in_array($s, ['instagram-reels-downloader', 'instagram-story-downloader', 'instagram-audio-downloader'], true)) continue; ?><a href="<?= e(lurl('/' . $s)) ?>"><?= pico($p[0], 'sm') ?><span><?= e($p[1]) ?></span></a><?php endforeach; ?></div></details>
<a href="<?= e(lurl('/about')) ?>"><?= e(t('nav_about')) ?></a>
<details class="lang"><summary><?= ui('globe') ?><span><?= e(LANGS[lang()][0]) ?></span></summary><div><?php $rt = (string)($GLOBALS['ROUTE'] ?? ''); foreach (LANGS as $lc => [$ln]): $href = $lc === 'en' ? '/en' . ($rt === '' ? '' : '/' . $rt) : lurl('/' . $rt, $lc); ?><a href="<?= e($href) ?>" hreflang="<?= e($lc) ?>" lang="<?= e($lc) ?>"<?= $lc === lang() ? ' class="cur"' : '' ?>><?= e($ln) ?></a><?php endforeach; ?></div></details>
</nav></div></header><main id="main">
<?php }
function foot(): void {
  $first = []; foreach (all_pages() as $s => $p) if (platform_on($p[0]) && !isset($first[$p[0]])) $first[$p[0]] = [$s, $p[1]];
  $dl = ['instagram-reels-downloader' => ['instagram', 'Instagram Reels'], 'instagram-story-downloader' => ['instagram', 'Instagram Story'], 'instagram-audio-downloader' => ['instagram', 'Instagram Audio'], 'facebook-downloader' => ['facebook', 'Facebook'], 'tiktok-downloader' => ['tiktok', 'TikTok'], 'x-downloader' => ['twitter', 'X (Twitter)'],
    'pinterest-downloader' => ['pinterest', 'Pinterest'], 'reddit-downloader' => ['reddit', 'Reddit'], 'whatsapp-status-saver' => ['whatsapp', 'WhatsApp Status']];
  ?></main><?php if (http_response_code() === 200) ad('footer_above'); ?><footer class="ft"><div class="wrap">
<div class="ft-top"><div class="ft-brand"><a class="logo" href="<?= e(lurl('/')) ?>" aria-label="<?= e(site_name()) ?>"><svg class="logo-m" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="#i-logo"/></svg><span><?= e(site_name()) ?></span></a>
<p><?= e(lang() === 'en' ? setting('footer_text', t('ft_blurb')) : t('ft_blurb')) ?></p>
<div class="ft-soc"><?php foreach (ICON_KEYS as $k): if (!isset($first[$k])) continue; ?><a href="<?= e(lurl('/' . $first[$k][0])) ?>" aria-label="<?= e($first[$k][1]) ?>" title="<?= e($first[$k][1]) ?>"><?= pico($k) ?></a><?php endforeach; ?></div></div>
<nav class="ft-col" aria-label="<?= e(t('ft_dl')) ?>"><h4><?= e(t('ft_dl')) ?></h4><?php foreach ($dl as $s => [$k, $n]): if (!platform_on($k)) continue; ?><a href="<?= e(lurl('/' . $s)) ?>"><?= pico($k, 'sm') ?><span><?= e($n) ?></span></a><?php endforeach; ?><a href="<?= e(lurl('/')) ?>#platforms"><?= ui('down') ?><span><?= e(t('nav_all')) ?></span></a></nav>
<nav class="ft-col" aria-label="<?= e(t('ft_co')) ?>"><h4><?= e(t('ft_co')) ?></h4><a href="<?= e(lurl('/about')) ?>"><span><?= e(t('nav_about')) ?></span></a><a href="<?= e(lurl('/contact')) ?>"><span><?= e(t('ft_contact')) ?></span></a><a href="<?= e(lurl('/privacy-policy')) ?>"><span><?= e(t('ft_priv')) ?></span></a><a href="<?= e(lurl('/terms')) ?>"><span><?= e(t('ft_terms')) ?></span></a><a href="<?= e(lurl('/disclaimer')) ?>"><span><?= e(t('ft_disc')) ?></span></a></nav></div>
<div class="ft-bot"><p>© <?= date('Y') ?> <?= e(site_name()) ?>. <?= e(t('copy')) ?></p></div></div></footer><script src="/assets/js/app.js?v=<?= (int)@filemtime(__DIR__ . '/../assets/js/app.js') ?>" defer></script></body></html><?php }
function ig_modes(): array { $o = []; foreach (['reel', 'story', 'audio'] as $k) $o[$k] = [$k, hx('m_' . $k . '_l'), hx('m_' . $k . '_s'), hx('m_' . $k . '_ph'), hx('m_' . $k . '_h')]; return $o; }
function tool(string $hint = '', ?string $mode = null): void { $IGM = ig_modes(); $ph = ($mode && isset($IGM[$mode])) ? $IGM[$mode][3] : t('ph'); ?>
<form class="tool" id="tool" data-hint="<?= e($hint) ?>" data-api-base="<?= e(rtrim((string)cfg('api_base_url', ''), '/')) ?>" data-i18n="<?= e(js_i18n()) ?>" novalidate>
<?php if ($mode && isset($IGM[$mode])): ?><div class="igmode" role="tablist" aria-label="Instagram"><?php foreach ($IGM as $k => [$ic, $lb, $sub, $pl, $ht]): ?><button type="button" role="tab" class="im<?= $k === $mode ? ' on' : '' ?>" aria-selected="<?= $k === $mode ? 'true' : 'false' ?>" data-mode="<?= e($k) ?>" data-ph="<?= e($pl) ?>" data-hint="<?= e($ht) ?>"><?= ui($ic, 'im-i') ?><b><?= e($lb) ?></b><small><?= e($sub) ?></small></button><?php endforeach; ?></div>
<p id="modehint" class="modehint"><?= e($IGM[$mode][4]) ?></p><?php endif; ?>
<label for="url" class="sr"><?= e(t('plat')) ?></label>
<div class="row"><input id="url" name="url" type="url" inputmode="url" autocomplete="off" placeholder="<?= e($ph) ?>" maxlength="2048">
<button type="button" id="paste" class="btn ghost"><?= e(t('paste')) ?></button><button type="button" id="clear" class="btn ghost" hidden><?= e(t('clear')) ?></button></div>
<div class="row sub"><span id="plat" class="chip" aria-live="polite"><?= e(t('plat') . ': ' . t('plat_none')) ?></span>
<label class="auto"><input type="checkbox" id="autopaste"> <?= e(t('auto')) ?></label></div>
<button class="btn go" type="submit" id="go"><?= ui('down') ?><span><?= e(t('dl')) ?></span></button>
<p id="msg" class="msg" role="status" aria-live="polite"></p><div id="result"></div><?php ad('result_below'); ?></form>
<?php }
