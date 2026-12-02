<?php
/**
 * Platform icons as one inline SVG sprite (emitted once per page) + helpers.
 * Colours live in assets/css/style.css (.pi-<key>) so no inline styles are needed (CSP-safe).
 * These are simple, original marks drawn for this site. To use an official logo instead, drop
 * assets/img/platforms/<key>.svg into the site and it is picked up automatically.
 */
const ICON_KEYS = ['instagram', 'youtube', 'facebook', 'tiktok', 'twitter', 'pinterest', 'reddit', 'whatsapp', 'snapchat', 'threads',
  'vimeo', 'dailymotion', 'tumblr', 'linkedin', 'twitch', 'telegram', 'likee', 'vk', 'imgur', 'ninegag', 'rumble', 'bluesky',
  'streamable', 'soundcloud', 'bilibili', 'odysee'];

function icon_glyphs(): array {
  $mono = fn(string $t, float $fs = 14, float $y = 16.8): string =>
    '<text x="12" y="' . $y . '" text-anchor="middle" font-family="Arial,Helvetica,sans-serif" font-size="' . $fs . '" font-weight="800" fill="currentColor">' . $t . '</text>';
  return [
    'instagram' => '<rect x="4" y="4" width="16" height="16" rx="4.6" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="12" cy="12" r="3.7" fill="none" stroke="currentColor" stroke-width="2"/><circle cx="16.9" cy="7.1" r="1.2" fill="currentColor"/>',
    'youtube' => '<rect x="3" y="6" width="18" height="12" rx="3.5" fill="currentColor"/><path d="M10.2 9.2v5.6l4.9-2.8z" fill="#FF0000"/>',
    'facebook' => '<path fill="currentColor" d="M13.4 21v-8h2.7l.4-3.2h-3.1V7.8c0-.9.3-1.5 1.6-1.5h1.7V3.4c-.3 0-1.3-.1-2.4-.1-2.4 0-4 1.5-4 4.2v2.3H7.6V13h2.7v8z"/>',
    'tiktok' => '<path fill="currentColor" d="M16.6 3h-3.2v12.2a2.5 2.5 0 1 1-2.5-2.5c.3 0 .5 0 .8.1V9.5a5.7 5.7 0 1 0 4.9 5.7V9.4a7.3 7.3 0 0 0 4.2 1.3V7.5A4.3 4.3 0 0 1 16.6 3z"/>',
    'twitter' => '<path d="M5 4.5l14 15M19 4.5l-5.6 6.3M10.6 13.2L5 19.5" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round"/>',
    'pinterest' => '<path fill="currentColor" d="M12.3 3.5C8 3.5 5.7 6.4 5.7 9.4c0 1.4.8 3.1 2 3.7.2.1.3 0 .3-.2l.3-1.2c0-.2 0-.2-.1-.4-.4-.5-.7-1.3-.7-2.1 0-2 1.5-3.9 4.1-3.9 2.2 0 3.8 1.5 3.8 3.7 0 2.5-1.2 4.2-2.9 4.2-.9 0-1.6-.8-1.4-1.7.3-1.1.8-2.3.8-3.1 0-.7-.4-1.3-1.2-1.3-.9 0-1.7 1-1.7 2.3 0 .8.3 1.4.3 1.4l-1.1 4.6c-.3 1.4 0 3.1 0 3.3 0 .1.2.1.2 0 .1-.1 1.3-1.6 1.7-3.1l.7-2.5c.3.6 1.3 1.1 2.3 1.1 3 0 5-2.7 5-6.2 0-2.7-2.3-5.2-5.8-5.2z"/>',
    'reddit' => '<ellipse cx="12" cy="14" rx="7.4" ry="5.1" fill="currentColor"/><circle cx="4.9" cy="11.6" r="1.9" fill="currentColor"/><circle cx="19.1" cy="11.6" r="1.9" fill="currentColor"/><circle cx="9.2" cy="13.4" r="1.3" fill="#FF4500"/><circle cx="14.8" cy="13.4" r="1.3" fill="#FF4500"/><path d="M9.3 16.3c1.6 1.2 3.8 1.2 5.4 0" fill="none" stroke="#FF4500" stroke-width="1.2" stroke-linecap="round"/><path d="M12.4 9.2l.9-4.2 3.4.8" fill="none" stroke="currentColor" stroke-width="1.3" stroke-linecap="round" stroke-linejoin="round"/><circle cx="17.6" cy="5.6" r="1.3" fill="currentColor"/>',
    'whatsapp' => '<path d="M12 3.5a8.5 8.5 0 0 0-7.3 12.9L3.5 20.5l4.2-1.1A8.5 8.5 0 1 0 12 3.5z" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linejoin="round"/><path fill="currentColor" d="M9.2 8c-.3 0-.6.2-.8.5-.3.5-.4 1.2-.1 2 .6 1.6 2.4 3.6 4.4 4.3.8.3 1.5.2 2-.2.3-.2.4-.6.3-.9l-1.4-.9c-.2-.1-.4-.1-.6.1l-.4.5c-.7-.3-1.4-1-1.8-1.7l.4-.5c.1-.2.1-.4 0-.6L9.900 8.200c-.1-.1-.4-.2-.7-.2z"/>',
    'snapchat' => '<path transform="translate(-1.4 -1.5) scale(1.12)" fill="currentColor" d="M12 3.6c-2.7 0-4.3 2-4.3 4.5v1.9c-.5.1-1 .3-1.6.3.2.6.8.9 1.5 1-.3 1-1.1 1.9-2.3 2.4.2.6 1 .8 1.8 1 .1.3.1.7.4.8.8.1 1.4-.2 2.1.2.8.5 1.4 1.4 2.4 1.4s1.6-.9 2.4-1.4c.7-.4 1.300-.1 2.100-.2.3-.1.3-.5.4-.8.8-.2 1.6-.4 1.8-1-1.200-.5-2-1.400-2.300-2.400.7-.1 1.300-.4 1.500-1-.6 0-1.100-.2-1.600-.3V8.100c0-2.500-1.600-4.500-4.300-4.500z"/>',
    'threads' => $mono('@', 15.5, 17),
    'vimeo' => $mono('V', 15),
    'dailymotion' => $mono('d', 16, 17.2),
    'tumblr' => $mono('t', 16, 17.4),
    'linkedin' => '<rect x="4.4" y="9.5" width="3.1" height="10" fill="currentColor"/><circle cx="6" cy="5.9" r="1.9" fill="currentColor"/><path fill="currentColor" d="M10.5 9.5h2.9v1.4c.5-.9 1.600-1.600 3.100-1.600 3 0 3.500 1.900 3.500 4.400v5.800h-3v-5.100c0-1.200 0-2.600-1.600-2.600s-1.900 1.200-1.900 2.500v5.200h-3z"/>',
    'twitch' => '<path fill="currentColor" fill-rule="evenodd" d="M4.5 3.5L3.500 6.500v12.500h4v2.500h2.400l2.500-2.500h3.600l4.500-4.500V3.500zM19 13.300l-2.700 2.700h-4.400l-2.300 2.300V16H6.200V5.500H19zM16.200 7.500h-1.800v5h1.800zm-4.800 0H9.600v5h1.800z"/>',
    'telegram' => '<path fill="currentColor" d="M20.300 4.400L3.600 10.800c-1.100.4-1.100 1.100-.2 1.400l4.300 1.300 1.600 4.900c.2.500.1.700.6.700.4 0 .6-.2.800-.4l2-1.900 4.200 3.100c.8.400 1.300.2 1.500-.7L21.900 6c.3-1.200-.4-1.700-1.600-1.600zM9.200 13l8-5.100c.4-.2.700-.1.400.2l-6.600 6-.3 3.100z"/>',
    'likee' => '<path fill="currentColor" d="M12 20s-7.500-4.600-7.500-10.100A4.100 4.100 0 0 1 12 7.600a4.100 4.100 0 0 1 7.500 2.300C19.500 15.400 12 20 12 20z"/>',
    'vk' => $mono('VK', 10.5, 15.4),
    'imgur' => $mono('Im', 11.5, 15.8),
    'ninegag' => $mono('9', 16, 17.4),
    'rumble' => $mono('R', 15, 17),
    'bluesky' => '<path fill="currentColor" d="M12 10.800c-1.087-2.114-4.046-6.053-6.798-7.995C2.566.944 1.561 1.266.902 1.565.139 1.908 0 3.080 0 3.768c0 .690.378 5.650.624 6.479.815 2.736 3.713 3.660 6.383 3.364.136-.020.275-.039.415-.056-.138.022-.276.040-.415.056-3.912.580-7.387 2.005-2.830 7.078 5.013 5.190 6.870-1.113 7.823-4.308.953 3.195 2.050 9.271 7.733 4.308 4.267-4.308 1.172-6.498-2.740-7.078a8.741 8.741 0 0 1-.415-.056c.140.017.279.036.415.056 2.670.297 5.568-.628 6.383-3.364.246-.828.624-5.790.624-6.478 0-.690-.139-1.861-.902-2.206-.659-.298-1.664-.620-4.300 1.240C16.046 4.748 13.087 8.687 12 10.800z" transform="translate(3.300 4.200) scale(.725)"/>',
    'streamable' => $mono('S', 15, 17),
    'soundcloud' => '<path fill="currentColor" d="M11 8.500v9.500h7.200a3.300 3.300 0 0 0 .500-6.600A4.900 4.900 0 0 0 11 8.500z"/><rect x="8.600" y="9.700" width="1.300" height="8.300" rx=".6" fill="currentColor"/><rect x="6.200" y="11.200" width="1.300" height="6.800" rx=".6" fill="currentColor"/><rect x="3.800" y="12.600" width="1.300" height="5.400" rx=".6" fill="currentColor"/>',
    'bilibili' => '<rect x="4" y="7.500" width="16" height="11" rx="3" fill="none" stroke="currentColor" stroke-width="1.900"/><path d="M8 4.200l2.200 3.300M16 4.200l-2.200 3.300" fill="none" stroke="currentColor" stroke-width="1.900" stroke-linecap="round"/><circle cx="9.200" cy="12.600" r="1.200" fill="currentColor"/><circle cx="14.800" cy="12.600" r="1.200" fill="currentColor"/>',
    'odysee' => '<circle cx="12" cy="12" r="6.200" fill="none" stroke="currentColor" stroke-width="2.600"/>',
  ];
}

/** UI symbols (not platforms): logo, check, bolt, shield, phone, down-arrow, globe. */
function icon_ui(): string {
  return '<symbol id="i-logo" viewBox="0 0 24 24"><defs><linearGradient id="lgg" x1="0" y1="1" x2="1" y2="0"><stop offset="0" stop-color="#feda75"/><stop offset=".3" stop-color="#fa7e1e"/><stop offset=".55" stop-color="#d62976"/><stop offset=".8" stop-color="#962fbf"/><stop offset="1" stop-color="#4f5bd5"/></linearGradient></defs><rect width="24" height="24" rx="6.5" fill="url(#lgg)"/><circle cx="12" cy="12" r="6.6" fill="none" stroke="#fff" stroke-width="1.8"/><path d="M12 8.6v5.8m0 0l-2.4-2.4m2.4 2.4l2.4-2.4" fill="none" stroke="#fff" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><circle cx="17.9" cy="6.1" r="1.05" fill="#fff"/></symbol>'
    . '<symbol id="i-check" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9" fill="currentColor" opacity=".16"/><path d="M7.800 12.400l2.700 2.700 5.700-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></symbol>'
    . '<symbol id="i-bolt" viewBox="0 0 24 24"><path fill="currentColor" d="M13.200 2.500L5 13.200h5.200l-1 8.300 8.300-11h-5.300z"/></symbol>'
    . '<symbol id="i-shield" viewBox="0 0 24 24"><path d="M12 3l7 2.700v5.600c0 4.400-2.900 7.900-7 9.700-4.100-1.800-7-5.300-7-9.700V5.700z" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linejoin="round"/><path d="M8.800 12.200l2.200 2.200 4.200-4.400" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linecap="round" stroke-linejoin="round"/></symbol>'
    . '<symbol id="i-phone" viewBox="0 0 24 24"><rect x="7" y="3" width="10" height="18" rx="2.400" fill="none" stroke="currentColor" stroke-width="1.800"/><path d="M10.500 18h3" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linecap="round"/></symbol>'
    . '<symbol id="i-chart" viewBox="0 0 24 24"><path d="M4 20V10m6 10V4m6 16v-7m4 7H3" fill="none" stroke="currentColor" stroke-width="2.200" stroke-linecap="round" stroke-linejoin="round"/></symbol>'
    . '<symbol id="i-db" viewBox="0 0 24 24"><ellipse cx="12" cy="6" rx="7" ry="3" fill="none" stroke="currentColor" stroke-width="2"/><path d="M5 6v6c0 1.700 3.100 3 7 3s7-1.300 7-3V6M5 12v6c0 1.700 3.100 3 7 3s7-1.300 7-3v-6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></symbol>'
    . '<symbol id="i-up" viewBox="0 0 24 24"><path d="M12 20V9m0 0l-4.500 4.500M12 9l4.500 4.500M5 4.500h14" fill="none" stroke="currentColor" stroke-width="2.200" stroke-linecap="round" stroke-linejoin="round"/></symbol>'
    . '<symbol id="i-down" viewBox="0 0 24 24"><path d="M12 4v11m0 0l-4.500-4.500M12 15l4.500-4.500M5 19.500h14" fill="none" stroke="currentColor" stroke-width="2.200" stroke-linecap="round" stroke-linejoin="round"/></symbol>'
    . '<symbol id="i-reel" viewBox="0 0 24 24"><rect x="3.500" y="3.500" width="17" height="17" rx="4.500" fill="none" stroke="currentColor" stroke-width="1.800"/><path d="M3.800 9h16.400M9 3.800l2.400 5.200M14 3.800l2.400 5.200" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linecap="round"/><path d="M10.500 12.600v4l3.400-2z" fill="currentColor"/></symbol>'
    . '<symbol id="i-story" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.500" fill="none" stroke="currentColor" stroke-width="1.800" stroke-dasharray="3.400 2.100" stroke-linecap="round"/><path d="M12 8.500v7M8.500 12h7" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linecap="round"/></symbol>'
    . '<symbol id="i-audio" viewBox="0 0 24 24"><path d="M9 17.500V6.500l9-2v11" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linejoin="round" stroke-linecap="round"/><circle cx="7" cy="17.500" r="2.200" fill="currentColor"/><circle cx="16" cy="15.500" r="2.200" fill="currentColor"/></symbol>'
    . '<symbol id="i-dash" viewBox="0 0 24 24"><rect x="3.500" y="3.500" width="7" height="8" rx="2" fill="currentColor"/><rect x="13.500" y="3.500" width="7" height="5" rx="2" fill="currentColor"/><rect x="13.500" y="11.500" width="7" height="9" rx="2" fill="currentColor"/><rect x="3.500" y="14.500" width="7" height="6" rx="2" fill="currentColor"/></symbol>'
    . '<symbol id="i-pages" viewBox="0 0 24 24"><path d="M7 3.500h7.500L19 8v11.500a1 1 0 0 1-1 1H7a1 1 0 0 1-1-1v-15a1 1 0 0 1 1-1z" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linejoin="round"/><path d="M9 12h6M9 15.500h6M14.500 3.500V8H19" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linecap="round" stroke-linejoin="round"/></symbol>'
    . '<symbol id="i-ads" viewBox="0 0 24 24"><path d="M4 10v4h3l6 4V6L7 10zM16.500 9.500a4 4 0 0 1 0 5" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linejoin="round" stroke-linecap="round"/></symbol>'
    . '<symbol id="i-layers" viewBox="0 0 24 24"><path d="M12 3.500l9 4.800-9 4.800-9-4.800zM3 12.500l9 4.800 9-4.800M3 16.500l9 4.800 9-4.800" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linejoin="round" stroke-linecap="round"/></symbol>'
    . '<symbol id="i-gear" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3" fill="none" stroke="currentColor" stroke-width="1.800"/><path d="M12 3v2.500M12 18.500V21M3 12h2.500M18.500 12H21M5.600 5.600l1.800 1.800M16.600 16.600l1.800 1.800M5.600 18.400l1.800-1.800M16.600 7.400l1.800-1.800" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linecap="round"/></symbol>'
    . '<symbol id="i-mail" viewBox="0 0 24 24"><rect x="3.500" y="5.500" width="17" height="13" rx="2.500" fill="none" stroke="currentColor" stroke-width="1.800"/><path d="M4 7.500l8 6 8-6" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linejoin="round"/></symbol>'
    . '<symbol id="i-key" viewBox="0 0 24 24"><circle cx="8" cy="14" r="3.800" fill="none" stroke="currentColor" stroke-width="1.800"/><path d="M10.800 11.200L19 3M16 6l2.500 2.500M13.500 8.500L15.500 10.500" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linecap="round"/></symbol>'
    . '<symbol id="i-logout" viewBox="0 0 24 24"><path d="M10 4.500H6.500a1.500 1.500 0 0 0-1.500 1.500v12a1.500 1.500 0 0 0 1.500 1.500H10M15 8l4 4-4 4M19 12H9.500" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linecap="round" stroke-linejoin="round"/></symbol>'
    . '<symbol id="i-flask" viewBox="0 0 24 24"><path d="M9.500 3.500h5M10.500 3.500v6L5 19a1.500 1.500 0 0 0 1.300 2h11.400A1.500 1.500 0 0 0 19 19l-5.500-9.500v-6M8 15h8" fill="none" stroke="currentColor" stroke-width="1.800" stroke-linecap="round" stroke-linejoin="round"/></symbol>'
    . '<symbol id="i-globe" viewBox="0 0 24 24"><circle cx="12" cy="12" r="8.500" fill="none" stroke="currentColor" stroke-width="1.800"/><path d="M3.500 12h17M12 3.500c2.300 2.400 3.300 5.300 3.300 8.500s-1 6.100-3.300 8.500c-2.300-2.400-3.300-5.300-3.300-8.500s1-6.100 3.300-8.500z" fill="none" stroke="currentColor" stroke-width="1.800"/></symbol>';
}

/** One hidden sprite per page; every pico()/svg use points at it. */
function icon_sprite(): string {
  $s = '<svg class="sprite" width="0" height="0" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><defs></defs>';
  foreach (icon_glyphs() as $k => $g) $s .= '<symbol id="i-' . $k . '" viewBox="0 0 24 24">' . $g . '</symbol>';
  return $s . icon_ui() . '</svg>';
}

/** Platform badge: coloured tile + glyph. $size: '' (40px), 'sm', 'lg'. */
function pico(string $key, string $size = ''): string {
  static $over = null;
  if ($over === null) { $over = []; foreach (glob(__DIR__ . '/../assets/img/platforms/*.svg') ?: [] as $f) $over[basename($f, '.svg')] = true; }
  $k = preg_match('/^[a-z0-9]+$/', $key) ? $key : 'x';
  $cls = 'pi pi-' . (in_array($k, ICON_KEYS, true) ? $k : 'x') . ($size !== '' ? ' pi-' . $size : '');
  if (isset($over[$k])) return '<span class="' . $cls . ' pi-img" aria-hidden="true"><img src="/assets/img/platforms/' . $k . '.svg" alt="" loading="lazy"></span>';
  if (!in_array($k, ICON_KEYS, true)) return '<span class="' . $cls . '" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><use href="#i-down"/></svg></span>';
  return '<span class="' . $cls . '" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><use href="#i-' . $k . '"/></svg></span>';
}

/** Small UI icon from the sprite (check, bolt, shield, phone, down, globe). */
function ui(string $name, string $cls = 'ui'): string {
  return '<svg class="' . htmlspecialchars($cls, ENT_QUOTES) . '" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="#i-' . preg_replace('/[^a-z0-9-]/', '', $name) . '"/></svg>';
}
