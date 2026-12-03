<?php
declare(strict_types=1);
final class Resolver {
  const MSG = [
    'invalid_url' => 'Please enter a valid link starting with https://.',
    'unsupported_platform' => 'This platform is not currently supported.',
    'needs_provider' => 'This platform has no free download method. It needs an external provider configured by the site owner.',
    'youtube_blocked' => 'YouTube downloading is not offered because it conflicts with YouTube\'s terms. Use YouTube\'s official offline features instead.',
    'unavailable' => 'No downloadable media was found for this link. It may be private, removed, or require login.',
    'provider_error' => 'The download provider is temporarily unavailable. Please try again later.',
    'network' => 'The source could not be reached. Please try again later.',
    'blocked' => 'This link could not be fetched safely.',
    'login_required' => 'This content is private or requires login, so it cannot be retrieved.',
    'story_setup' => 'Instagram Story downloads are not switched on for this site yet. The site owner can enable them in a few minutes (see INSTAGRAM-STORIES.md).',
    'rate_limited' => 'Instagram is limiting requests right now. Please try again in a few minutes.',
    'blocked_link' => 'This link cannot be processed.',
    'maintenance' => 'The site is being updated. Please come back in a little while.',
  ];
  static function fail(string $code, string $platform = ''): array {
    return ['success' => false, 'platform' => $platform, 'error' => $code, 'message' => self::MSG[$code] ?? self::MSG['provider_error']];
  }
  static function resolve(string $raw): array {
    $v = parse_media_url($raw);
    if (isset($v['error'])) return self::fail($v['error']);
    [$pf, $url] = [$v['platform'], $v['url']];
    if (!platform_on($pf)) return self::fail('unsupported_platform', $pf);
    if ($pf === 'youtube' && !cfg('allow_youtube', false)) return self::fail('youtube_blocked', $pf);
    $vps = cfg('vps', []);
    if (!empty($vps['enabled']) && in_array($pf, $vps['platforms'] ?? [], true)) return self::viaVps($pf, $url, $vps);
    $prov = cfg('provider', []);
    if (!empty($prov['enabled']) && in_array($pf, $prov['platforms'] ?? [], true)) return self::viaProvider($pf, $url, $prov);
    $free = cfg('free_methods', []);
    if ($pf === 'reddit' && !empty($free['reddit'])) return self::reddit($url);
    if (in_array($pf, ['instagram', 'facebook', 'pinterest', 'tiktok'], true) && !empty($free['opengraph'])) return self::openGraph($pf, $url);
    return self::fail('needs_provider', $pf);
  }
  static function ok(string $pf, string $type, ?string $title, ?string $thumb, array $variants, ?string $note = null): array {
    if (!$variants) return self::fail('unavailable', $pf);
    return ['success' => true, 'platform' => $pf, 'media_type' => $type, 'title' => $title, 'thumbnail' => only_https($thumb), 'variants' => $variants, 'message' => $note];
  }
  /** Free: Reddit's public JSON for a post. Video from fallback_url has no audio track. */
  static function reddit(string $url): array {
    $path = parse_url($url, PHP_URL_PATH) ?: '/';
    $r = safe_fetch($url);                       // follows redd.it short links safely
    if (isset($r['err'])) return self::fail($r['err'] === 'blocked' ? 'blocked' : 'network', 'reddit');
    $final = parse_url($r['final'], PHP_URL_PATH) ?: $path;
    if (!preg_match('#^/r/[\w-]+/comments/#i', $final) && !preg_match('#^/comments/#i', $final)) return self::fail('unavailable', 'reddit');
    $j = safe_fetch('https://www.reddit.com' . rtrim($final, '/') . '.json', ['Accept: application/json']);
    if (isset($j['err'])) return self::fail('network', 'reddit');
    if ($j['code'] !== 200) { log_line('reddit http ' . $j['code']); return self::fail('unavailable', 'reddit'); }
    $d = dig(json_decode($j['body'], true), '0.data.children.0.data');
    if (!is_array($d)) return self::fail('unavailable', 'reddit');
    $rv = dig($d, 'secure_media.reddit_video') ?: dig($d, 'media.reddit_video');
    if (!empty($rv['fallback_url']) && only_https($rv['fallback_url'])) {
      $h = (int)($rv['height'] ?? 0);
      return self::ok('reddit', 'video', $d['title'] ?? null, html_entity_decode($d['thumbnail'] ?? ''),
        [['label' => $h ? $h . 'p' : 'Video', 'format' => 'mp4', 'quality' => $h ?: null, 'type' => 'video', 'audio' => false, 'download_url' => $rv['fallback_url']]],
        'Reddit serves this video without sound; audio is a separate stream.');
    }
    $img = $d['url_overridden_by_dest'] ?? '';
    if (preg_match('#^https://i\.redd\.it/[\w.-]+\.(jpe?g|png|gif)$#i', $img))
      return self::ok('reddit', 'image', $d['title'] ?? null, $img, [['label' => 'Original image', 'format' => strtolower(pathinfo($img, PATHINFO_EXTENSION)), 'quality' => null, 'type' => 'image', 'audio' => false, 'download_url' => $img]]);
    return self::fail('unavailable', 'reddit');
  }
  /** Free, best-effort: read public og:video / og:image meta tags the page itself publishes. */
  static function openGraph(string $pf, string $url): array {
    $r = safe_fetch($url);
    if (isset($r['err'])) return self::fail($r['err'] === 'blocked' ? 'blocked' : 'network', $pf);
    if ($r['code'] !== 200) return self::fail('unavailable', $pf);
    $m = [];
    if (preg_match_all('#<meta[^>]+(?:property|name)=["\'](og:[\w:]+)["\'][^>]*content=["\']([^"\']*)["\']#i', $r['body'], $mm, PREG_SET_ORDER))
      foreach ($mm as $x) $m[strtolower($x[1])] ??= html_entity_decode($x[2], ENT_QUOTES);
    $title = $m['og:title'] ?? null; $thumb = $m['og:image'] ?? null;
    $vid = only_https($m['og:video:secure_url'] ?? ($m['og:video'] ?? null));
    if ($vid) return self::ok($pf, 'video', $title, $thumb, [['label' => 'Video (as published)', 'format' => 'mp4', 'quality' => null, 'type' => 'video', 'audio' => null, 'download_url' => $vid]]);
    $img = only_https($thumb);
    if ($img && ($m['og:type'] ?? '') !== 'video') return self::ok($pf, 'image', $title, $img, [['label' => 'Preview image', 'format' => 'jpg', 'quality' => null, 'type' => 'image', 'audio' => false, 'download_url' => $img]], 'Only the page\'s public preview image was available, not full-resolution media.');
    return self::fail('unavailable', $pf);
  }
  /** Own VPS resolver (vps/resolver.py, yt-dlp). It returns already-normalized JSON; we re-validate everything. */
  static function viaVps(string $pf, string $url, array $c): array {
    $ep = (string)($c['endpoint'] ?? '');
    $local = (bool)preg_match('#^http://(127\.0\.0\.1|localhost)(:\d{2,5})?$#', $ep);   // loopback http allowed; anything else must be https
    if ((!$local && !only_https($ep)) || empty($c['token'])) return self::fail('provider_error', $pf);
    $ch = curl_init(rtrim($ep, '/') . '/resolve');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['url' => $url]), CURLOPT_RETURNTRANSFER => true,
      CURLOPT_TIMEOUT => 45, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false,
      CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $c['token']]]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $cerr = curl_error($ch); curl_close($ch);
    $d = $raw === false ? null : json_decode((string)$raw, true);
    if (!is_array($d)) { log_line('vps unreachable/invalid: http ' . $code . ' ' . $cerr . ' ' . substr((string)$raw, 0, 120)); return self::fail('provider_error', $pf); }
    if (empty($d['success'])) { $e = (string)($d['error'] ?? ''); if ($code === 401) log_line('vps token rejected (token in config.php differs from IGD_TOKEN)'); else log_line('vps error ' . ($e ?: 'none') . ' for ' . $pf . (!empty($d['detail']) && is_string($d['detail']) ? ': ' . substr((string)preg_replace('/\s+/', ' ', $d['detail']), 0, 240) : '')); return self::fail(isset(self::MSG[$e]) ? $e : 'provider_error', $pf); }
    $out = [];
    foreach (is_array($d['variants'] ?? null) ? $d['variants'] : [] as $v) {
      $u = only_https($v['download_url'] ?? null);
      // Only the Windows local-development runner may return a loopback HTTP URL.
      // Production responses remain HTTPS-only.
      if (!$u && getenv('IGD_LOCAL_DEV') === '1') {
        $candidate = (string)($v['download_url'] ?? ''); $parts = parse_url($candidate);
        if (($parts['scheme'] ?? '') === 'http' && in_array($parts['host'] ?? '', ['localhost', '127.0.0.1', '[::1]', '192.168.29.48'], true)) $u = $candidate;
      }
      if (!$u) continue;
      $out[] = ['label' => (string)($v['label'] ?? 'Download'), 'format' => (string)($v['format'] ?? ''), 'quality' => is_int($v['quality'] ?? null) ? $v['quality'] : null,
        'type' => (string)($v['type'] ?? ''), 'audio' => $v['audio'] ?? null, 'size' => is_int($v['size'] ?? null) ? $v['size'] : null, 'download_url' => $u];
    }
    return self::ok($pf, (string)($d['media_type'] ?? 'media'), is_string($d['title'] ?? null) ? $d['title'] : null, is_string($d['thumbnail'] ?? null) ? $d['thumbnail'] : null, $out);
  }
  /** Normalize a response from the optional configured provider using dot-path mapping. */
  static function viaProvider(string $pf, string $url, array $c): array {
    $ep = only_https($c['endpoint'] ?? '');
    if (!$ep) return self::fail('provider_error', $pf);
    $post = strtoupper($c['method'] ?? 'GET') === 'POST';
    $param = $c['url_param'] ?? 'url';
    $h = $c['headers'] ?? [];
    $ch = curl_init($post ? $ep : $ep . (str_contains($ep, '?') ? '&' : '?') . http_build_query([$param => $url]));
    if ($post) {
      $json = ($c['body_format'] ?? 'form') === 'json';
      $h[] = $json ? 'Content-Type: application/json' : 'Content-Type: application/x-www-form-urlencoded';
      curl_setopt($ch, CURLOPT_POSTFIELDS, $json ? json_encode([$param => $url]) : http_build_query([$param => $url]));
    }
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 5,
      CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => $h]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    if ($raw === false || $code === 0) { log_line("provider network error $pf"); return self::fail('provider_error', $pf); }
    if ($code === 401 || $code === 403 || $code === 429 || $code >= 500) { log_line("provider http $code"); return self::fail('provider_error', $pf); }
    $data = json_decode((string)$raw, true);
    if (!is_array($data)) return self::fail('provider_error', $pf);
    $map = $c['map'] ?? [];
    $items = dig($data, $map['variants'] ?? '');
    $out = [];
    foreach (is_array($items) ? $items : [] as $it) {
      $u = only_https(is_array($it) ? dig($it, $map['v_url'] ?? 'url') : null);
      if (!$u) continue;
      $label = dig($it, $map['v_label'] ?? 'quality');
      $out[] = ['label' => is_scalar($label) && $label !== '' ? (string)$label : 'Download',
        'format' => (string)(dig($it, $map['v_format'] ?? 'extension') ?? ''), 'quality' => null,
        'type' => (string)(dig($it, $map['v_type'] ?? 'type') ?? ''), 'audio' => null, 'download_url' => $u];
    }
    $t = dig($data, $map['title'] ?? ''); $th = dig($data, $map['thumbnail'] ?? '');
    return self::ok($pf, $out[0]['type'] ?? 'media', is_string($t) ? $t : null, is_string($th) ? $th : null, $out);
  }

  /** Admin link tester: what yt-dlp returned for one link and why each file was kept or skipped. */
  /** Talk to the engine's admin tools (Admin > Engine). Returns the engine's JSON, or ['ok'=>false,'error'=>...]. */
  static function admin(string $method, string $path, ?string $body = null, string $ctype = 'application/json', int $timeout = 25): array {
    $c = cfg('vps', []); $ep = rtrim((string)($c['endpoint'] ?? ''), '/');
    if (empty($c['enabled']) || empty($c['token']) || !preg_match('#^http://(127\.0\.0\.1|localhost)(:\d{2,5})?$#', $ep)) return ['ok' => false, 'error' => 'not_configured'];
    $h = ['Authorization: Bearer ' . $c['token']]; if ($body !== null) $h[] = 'Content-Type: ' . $ctype;
    $ch = curl_init($ep . $path);
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_HTTPHEADER => $h]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) return ['ok' => false, 'error' => 'unreachable', 'detail' => $err];
    if ($code === 401) return ['ok' => false, 'error' => 'unauthorized'];
    $j = json_decode((string)$r, true);
    if ($code === 404 && (!is_array($j) || ($j['error'] ?? '') === 'not_found')) return ['ok' => false, 'error' => 'old_engine'];
    return is_array($j) ? $j : ['ok' => false, 'error' => 'bad_reply'];
  }
  static function debug(string $raw): array {
    $c = cfg('vps', []); $ep = rtrim((string)($c['endpoint'] ?? ''), '/');
    if (empty($c['enabled']) || empty($c['token']) || !preg_match('#^http://(127\.0\.0\.1|localhost)(:\d{2,5})?$#', $ep)) return ['error' => 'The resolver is not configured in app/config.php.'];
    $v = parse_media_url($raw); if (isset($v['error'])) return ['error' => self::MSG[$v['error']] ?? 'Invalid link.'];
    if (!function_exists('curl_init')) return ['error' => 'PHP curl extension is missing.'];
    $ch = curl_init($ep . '/debug');
    curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode(['url' => $v['url']]), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 70, CURLOPT_CONNECTTIMEOUT => 3,
      CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $c['token']]]);
    $out = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $d = $out === false ? null : json_decode((string)$out, true);
    if (!is_array($d)) return ['error' => 'The resolver did not answer (http ' . $code . '). Is the service running? Try the System check page.'];
    return $d;
  }

  /** Plain-language health check of the local resolver. Returns [[status, text], ...] where status is ok|warn|fail. */
  static function diagnose(): array {
    $c = cfg('vps', []); $o = [];
    if (!function_exists('curl_init')) $o[] = ['fail', 'PHP curl extension is not installed (aaPanel > PHP > Install extensions > curl).'];
    if (empty($c['enabled'])) return array_merge($o, [['fail', "vps.enabled is false in app/config.php, so only weak fallbacks run. Set it to true."]]);
    $tok = (string)($c['token'] ?? '');
    if ($tok === '' || str_contains($tok, 'CHANGE')) $o[] = ['fail', 'vps.token in app/config.php is empty or still the placeholder.'];
    $ep = rtrim((string)($c['endpoint'] ?? ''), '/');
    if (!preg_match('#^http://(127\.0\.0\.1|localhost)(:\d{2,5})?$#', $ep)) { $o[] = ['fail', "vps.endpoint must look like http://127.0.0.1:8787 (it is '$ep')."]; return $o; }
    if (!function_exists('curl_init')) return $o;
    $ch = curl_init($ep . '/health'); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 4, CURLOPT_CONNECTTIMEOUT => 2]);
    $raw = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    $h = $raw === false ? null : json_decode((string)$raw, true);
    if (!is_array($h) || $code !== 200) { $o[] = ['fail', "Cannot reach the resolver at $ep ($err). The service is probably not running. On the server run: systemctl status igdown-resolver  and  journalctl -u igdown-resolver -n 30"]; return $o; }
    $o[] = ['ok', 'Resolver service is running.'];
    $v = (string)($h['yt_dlp'] ?? '');
    $o[] = (!$v || str_starts_with($v, 'NOT')) ? ['fail', "yt-dlp is not runnable by the service ($v). Check the YTDLP path in the .service file and that yt-dlp is installed in /opt/igdown/venv."] : ['ok', "yt-dlp version $v (update it daily; old versions break)."];
    if (empty($h['token_set'])) $o[] = ['fail', 'The service has no IGD_TOKEN set. Edit the .service file, then systemctl daemon-reload && systemctl restart igdown-resolver.'];
    $o[] = !empty($h['ffmpeg']) ? ['ok', 'ffmpeg is installed: MP3 audio and extra HD qualities are available.'] : ['warn', 'ffmpeg is not installed, so MP3 audio and extra HD qualities are switched off. Install it with: apt-get install -y ffmpeg   then: systemctl restart igdown-resolver'];
    $o[] = !empty($h['ig_cookies']) ? ['ok', 'Instagram session cookies found: Stories are enabled.'] : ['warn', 'Instagram Stories are off (no cookies file yet). See INSTAGRAM-STORIES.md to enable them with a spare Instagram account.'];
    $pb = (string)($h['public_base'] ?? '');
    if ($pb === '' || str_contains($pb, 'yourdomain')) $o[] = ['warn', 'IGD_PUBLIC_BASE is not set to https://YOURDOMAIN/_r in the .service file (needed for every download, MP3 and HD file).'];
    $ch = curl_init($ep . '/resolve'); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '{"url":"https://example.com/"}', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 6,
      CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $tok]]);
    curl_exec($ch); $rc = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $o[] = $rc === 401 ? ['fail', 'Token mismatch: vps.token in config.php is different from IGD_TOKEN in the .service file. Make them identical, then restart the service.'] : ['ok', 'Token accepted by the resolver.'];
    return $o;
  }
}
