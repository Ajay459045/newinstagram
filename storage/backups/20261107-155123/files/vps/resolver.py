#!/usr/bin/env python3
"""IGDown VPS resolver: a small HTTP service around yt-dlp (+ ffmpeg when installed).

What it does
  * /resolve  : link -> list of real download options (video, HD video, photo, MP3 audio).
  * /dl       : signed, short-lived download links. Plain files are streamed; MP3 audio and HD (video+audio) files are
                built with ffmpeg from files that this service downloaded itself through the same SSRF checks.
  * /debug    : admin-only diagnosis of one link (what yt-dlp returned and why each format was accepted or skipped).
Instagram Stories need a logged-in session. If (and only if) the site owner puts a cookies.txt of a SPARE Instagram account
at IGD_IG_COOKIES, Stories (and posts that otherwise ask for login) use it. Visitors are never asked for a login.
Needs: python3 (3.9+), yt-dlp. ffmpeg is optional but needed for MP3 audio and HD merging (apt-get install -y ffmpeg).
"""
import base64, hashlib, hmac, html, ipaddress, json, os, re, shutil, socket, subprocess, tempfile, threading, time
import urllib.error, urllib.parse, urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

TOKEN = os.environ.get('IGD_TOKEN', '')
SECRET = (os.environ.get('IGD_SIGN_SECRET') or TOKEN).encode()
PUBLIC_BASE = os.environ.get('IGD_PUBLIC_BASE', '').rstrip('/')          # e.g. https://example.com/_r
YTDLP = os.environ.get('YTDLP', 'yt-dlp')
FFMPEG = os.environ.get('FFMPEG') or shutil.which('ffmpeg') or ''
IG_COOKIES = os.environ.get('IGD_IG_COOKIES', '')                          # optional cookies.txt of a spare Instagram account
ALLOW_YOUTUBE = os.environ.get('IGD_ALLOW_YOUTUBE') == '1'               # off by default (YouTube terms)
PROXY_PLATFORMS = set(filter(None, os.environ.get('IGD_PROXY_PLATFORMS', '*').split(',')))
MAX_DL_BYTES = int(os.environ.get('IGD_MAX_DL_MB', '300')) * 1024 * 1024
MAX_IN_BYTES = int(os.environ.get('IGD_MAX_INPUT_MB', '200')) * 1024 * 1024   # per input file for ffmpeg jobs
BUSY = threading.Semaphore(int(os.environ.get('IGD_MAX_CONCURRENT', '4')))
FFBUSY = threading.Semaphore(int(os.environ.get('IGD_MAX_FFMPEG', '2')))
UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36'
HOSTS = {'instagram': ['instagram.com', 'instagr.am'], 'youtube': ['youtube.com', 'youtu.be'], 'facebook': ['facebook.com', 'fb.watch', 'fb.com'],
         'tiktok': ['tiktok.com'], 'twitter': ['twitter.com', 'x.com', 't.co'], 'pinterest': ['pinterest.com', 'pin.it'], 'reddit': ['reddit.com', 'redd.it'],
         'snapchat': ['snapchat.com'], 'threads': ['threads.net', 'threads.com'], 'vimeo': ['vimeo.com'], 'dailymotion': ['dailymotion.com', 'dai.ly'],
         'tumblr': ['tumblr.com'], 'linkedin': ['linkedin.com', 'lnkd.in'], 'twitch': ['twitch.tv'], 'telegram': ['t.me', 'telegram.me'],
         'likee': ['likee.video', 'likee.com'], 'vk': ['vk.com', 'vk.ru', 'vkvideo.ru'], 'imgur': ['imgur.com'], 'ninegag': ['9gag.com'],
         'rumble': ['rumble.com'], 'bluesky': ['bsky.app'], 'streamable': ['streamable.com'], 'soundcloud': ['soundcloud.com'],
         'bilibili': ['bilibili.com', 'b23.tv'], 'odysee': ['odysee.com']}
IMG_EXT = ('jpg', 'jpeg', 'png', 'webp'); VID_EXT = ('mp4', 'webm', 'mov', 'm4v')

def platform_of(raw):
    """Return (platform, url) for an allowlisted http(s) URL, else (None, error_code)."""
    if not isinstance(raw, str) or not raw.strip() or len(raw) > 2048 or any(ord(c) <= 32 or ord(c) == 127 for c in raw.strip()):
        return None, 'invalid_url'
    try: p = urllib.parse.urlsplit(raw.strip()); port = p.port
    except ValueError: return None, 'invalid_url'
    if p.scheme not in ('http', 'https') or not p.hostname or p.username or p.password or port not in (None, 80, 443):
        return None, 'invalid_url'
    h = p.hostname.lower().rstrip('.')
    try: ipaddress.ip_address(h); return None, 'invalid_url'
    except ValueError: pass
    for name, doms in HOSTS.items():
        if any(h == d or h.endswith('.' + d) for d in doms):
            return name, 'https://' + h + (p.path or '/') + ('?' + p.query if p.query else '')
    return None, 'unsupported_platform'

def public_host(host):
    """True only if every address the host resolves to is globally routable."""
    try: infos = socket.getaddrinfo(host, 443, proto=socket.IPPROTO_TCP)
    except OSError: return False
    return bool(infos) and all(ipaddress.ip_address(i[4][0]).is_global for i in infos)

def sign(payload):
    b = base64.urlsafe_b64encode(json.dumps(payload, separators=(',', ':')).encode()).decode().rstrip('=')
    return b + '.' + hmac.new(SECRET, b.encode(), hashlib.sha256).hexdigest()

def unsign(tok):
    try:
        b, sig = tok.split('.', 1)
        if not hmac.compare_digest(sig, hmac.new(SECRET, b.encode(), hashlib.sha256).hexdigest()): return None
        d = json.loads(base64.urlsafe_b64decode(b + '=' * (-len(b) % 4)))
        return d if d.get('e', 0) > time.time() else None
    except Exception: return None

_VER = {}
def ytdlp_version():
    if 'v' not in _VER:
        try: _VER['v'] = subprocess.run([YTDLP, '--version'], capture_output=True, text=True, timeout=10).stdout.strip() or 'unknown'
        except Exception as ex: _VER['v'] = 'NOT RUNNABLE: ' + type(ex).__name__
    return _VER['v']

def have_cookies(): return bool(IG_COOKIES) and os.path.isfile(IG_COOKIES) and os.access(IG_COOKIES, os.R_OK)
def is_story(url):
    p = urllib.parse.urlsplit(url); return p.hostname.endswith(('instagram.com', 'instagr.am')) and (p.path.startswith('/stories/') or p.path.startswith('/s/'))

def classify(stderr, story=False, cookies_used=False):
    s = (stderr or '').lower()
    if 'rate-limit' in s or 'rate limit' in s or '429' in s or 'too many requests' in s: return 'rate_limited'
    if any(k in s for k in ('login', 'log in', 'private', 'sign in', 'authentication', 'cookies', 'age-restricted', 'restricted')):
        return 'login_required' if (cookies_used or not story) else 'story_setup'
    if any(k in s for k in ('unsupported url', 'not available', 'unavailable', 'removed', 'does not exist', 'no video', 'not found', '404')): return 'unavailable'
    return 'provider_error'

def _tail(text, n=300): return re.sub(r'\s+', ' ', (text or '').strip())[-n:]

def run_ytdlp(url, use_cookies=False):
    """-> (info, error_code, detail). Cookies (if used) are copied to a temp file so yt-dlp can never modify the original."""
    if not BUSY.acquire(timeout=12): return None, 'provider_error', 'resolver busy (too many parallel requests)'
    tmp = None
    try:
        cmd = [YTDLP, '--ignore-config', '--no-cookies-from-browser', '--no-cache-dir', '-J', '--no-playlist', '--no-warnings', '--socket-timeout', '15']
        if use_cookies:
            tmp = tempfile.mkdtemp(prefix='igdck'); cf = os.path.join(tmp, 'c.txt'); shutil.copyfile(IG_COOKIES, cf); cmd += ['--cookies', cf]
        r = subprocess.run(cmd + ['--', url], capture_output=True, text=True, timeout=45)
    except (subprocess.TimeoutExpired, FileNotFoundError, OSError) as ex:
        print('yt-dlp could not run:', type(ex).__name__, ex, flush=True); return None, 'provider_error', 'yt-dlp could not run: ' + type(ex).__name__
    finally:
        BUSY.release()
        if tmp: shutil.rmtree(tmp, ignore_errors=True)
    if r.returncode != 0:
        d = _tail(r.stderr); print('yt-dlp failed:', d, flush=True)   # also visible in: journalctl -u igdown-resolver
        return None, classify(r.stderr, is_story(url), use_cookies), d
    try: return json.loads(r.stdout), None, ''
    except ValueError: return None, 'provider_error', 'yt-dlp returned unreadable output'

# ---------- format handling ----------
def classify_format(f, platform):
    """-> (kind, reason). kind: combined | video_only | audio | image | skip"""
    u = f.get('url') or ''
    if not u.startswith('https://'): return 'skip', 'no https url (segmented or unsupported)'
    if platform == 'tiktok' and ('watermark' in str(f.get('format_note', '')).lower() or f.get('format_id') == 'download'): return 'skip', 'watermarked version'
    proto = f.get('protocol') or 'https'
    if not proto.startswith('http') or 'm3u8' in proto or 'dash' in proto: return 'skip', f'protocol {proto} is segmented'
    ext = (f.get('ext') or '').lower(); v, a = f.get('vcodec'), f.get('acodec')
    if ext in IMG_EXT: return 'image', ''
    if ext == 'mhtml': return 'skip', 'storyboard'
    if v == 'none' and a not in (None, 'none'): return 'audio', ''
    if v == 'none': return 'skip', 'no audio or video'
    if a == 'none': return 'video_only', 'video without sound (can be merged)'
    if v is None and a is None and ext not in VID_EXT: return 'skip', 'unknown file type'
    return 'combined', ''

def _hdrs(f): return {k: val for k, val in (f.get('http_headers') or {}).items() if k.lower() in ('referer', 'user-agent')}
def _proxy(payload):
    payload.setdefault('e', int(time.time()) + 900)
    return PUBLIC_BASE + '/dl?t=' + sign(payload)
def _direct(f, ext, platform):
    if (platform in PROXY_PLATFORMS or '*' in PROXY_PLATFORMS) and PUBLIC_BASE: return _proxy({'u': f['url'], 'h': _hdrs(f), 'x': ext})
    return f['url']

def _item_variants(it, platform, prefix='', single=True):
    fl = it.get('formats') or ([it] if it.get('url') else [])
    groups = {'combined': [], 'video_only': [], 'audio': [], 'image': []}; seen = set()
    for f in fl:
        kind, _ = classify_format(f, platform)
        if kind == 'skip': continue
        key = (kind, f.get('height'), (f.get('ext') or '').lower())
        if key in seen: continue
        seen.add(key); groups[kind].append(f)
    H = lambda f: f.get('height') or 0
    comb = sorted(groups['combined'], key=lambda f: -H(f)); vonly = sorted(groups['video_only'], key=lambda f: -H(f))
    aud = sorted(groups['audio'], key=lambda f: -(f.get('abr') or 0))
    out = []
    for f in comb:
        ext = (f.get('ext') or '').lower(); h = f.get('height')
        out.append({'label': prefix + (f'{h}p' if h else 'Video'), 'format': ext, 'quality': h, 'type': 'video', 'audio': True,
                    'size': f.get('filesize') or f.get('filesize_approx'), 'download_url': _direct(f, ext, platform)})
    can_merge = bool(FFMPEG and PUBLIC_BASE and aud and single)
    if can_merge:
        have = {H(f) for f in comb}
        pref = [a for a in aud if (a.get('ext') or '').lower() in ('m4a', 'mp4', 'aac')] or aud
        a0 = pref[0]
        for f in vonly:
            h = f.get('height')
            if not h or h in have: continue
            have.add(h)
            out.append({'label': f'{h}p HD', 'format': 'mp4', 'quality': h, 'type': 'video', 'audio': True, 'size': None,
                        'download_url': _proxy({'k': 'merge', 'u': f['url'], 'a': a0['url'], 'h': _hdrs(f), 'ha': _hdrs(a0), 'x': 'mp4'})})
    out.sort(key=lambda v: -(v['quality'] or 0)); out = out[:4]
    for f in groups['image']:
        ext = (f.get('ext') or 'jpg').lower()
        out.append({'label': prefix + 'Image', 'format': ext, 'quality': None, 'type': 'image', 'audio': False, 'size': None, 'download_url': _direct(f, ext, platform)})
    if platform == 'soundcloud' or (not comb and not vonly and aud and not FFMPEG):
        for f in aud[:1]:
            ext = (f.get('ext') or '').lower()
            out.append({'label': prefix + ext.upper() + ' audio', 'format': ext, 'quality': None, 'type': 'audio', 'audio': True, 'size': f.get('filesize'), 'download_url': _direct(f, ext, platform)})
    elif FFMPEG and PUBLIC_BASE and single and (comb or aud):
        src = (aud[:1] or comb[:1])[0]                       # audio-only stream if there is one, else a file that has sound
        if platform not in ('imgur',):
            out.append({'label': 'MP3 audio', 'format': 'mp3', 'quality': None, 'type': 'audio', 'audio': True, 'size': None,
                        'download_url': _proxy({'k': 'audio', 'u': src['url'], 'h': _hdrs(src), 'x': 'mp3'})})
    elif aud and single:    # no ffmpeg: offer the original audio stream as-is (usually .m4a)
        f = aud[0]; ext = (f.get('ext') or 'm4a').lower()
        out.append({'label': 'Audio (' + ext.upper() + ')', 'format': ext, 'quality': None, 'type': 'audio', 'audio': True, 'size': f.get('filesize'), 'download_url': _direct(f, ext, platform)})
    return out

def normalize(info, platform):
    items = info.get('entries') if info.get('_type') == 'playlist' else [info]
    items = [i for i in (items or []) if i]; multi = len(items) > 1
    variants = []
    for n, it in enumerate(items, 1):
        got = _item_variants(it, platform, f'Item {n}: ' if multi else '', single=not multi)
        if multi and got: got = got[:1]                       # carousel: best option per item
        variants += got
    if not variants: return {'success': False, 'platform': platform, 'error': 'unavailable'}
    return {'success': True, 'platform': platform, 'media_type': variants[0]['type'], 'title': info.get('title'), 'thumbnail': info.get('thumbnail'), 'variants': variants, 'message': None}

# ---------- Instagram photo fallback (public embed page) ----------
IG_CODE = re.compile(r'^/(?:[\w.]+/)?(?:p|reel|reels|tv)/([\w-]{5,40})')
def instagram_embed(url):
    """Best effort for photo posts yt-dlp cannot read: parse the public embed page. Returns an info dict or None."""
    m = IG_CODE.match(urllib.parse.urlsplit(url).path)
    if not m: return None
    try:
        up = open_upstream(f'https://www.instagram.com/p/{m.group(1)}/embed/captioned/', {'User-Agent': UA, 'Accept': 'text/html'}, allow_hosts=('instagram.com',))
        if up is None: return None
        page = up.read(1500000).decode('utf-8', 'replace')
    except Exception: return None
    forms = []
    for vm in re.finditer(r'"video_url"\s*:\s*"(https:[^"]+)"', page):
        try: forms.append({'format_id': 'embed-video', 'url': json.loads('"' + vm.group(1) + '"'), 'ext': 'mp4', 'protocol': 'https', 'vcodec': None, 'acodec': None, 'http_headers': {'Referer': 'https://www.instagram.com/', 'User-Agent': UA}}); break
        except ValueError: pass
    for im in re.finditer(r'<img[^>]+class="[^"]*EmbeddedMediaImage[^"]*"[^>]*>', page):
        sm = re.search(r'\ssrc="([^"]+)"', im.group(0))
        if sm and sm.group(1).startswith('https://'):
            forms.append({'format_id': 'embed-image', 'url': html.unescape(sm.group(1)), 'ext': 'jpg', 'protocol': 'https', 'vcodec': 'none', 'acodec': 'none', 'http_headers': {'Referer': 'https://www.instagram.com/', 'User-Agent': UA}}); break
    return {'title': None, 'thumbnail': next((f['url'] for f in forms if f['ext'] == 'jpg'), None), 'formats': forms} if forms else None

def resolve(url, debug=False):
    pf, u = platform_of(url)
    if pf is None: return {'success': False, 'error': u}
    if pf == 'youtube' and not ALLOW_YOUTUBE: return {'success': False, 'platform': pf, 'error': 'youtube_blocked'}
    if not public_host(urllib.parse.urlsplit(u).hostname): return {'success': False, 'platform': pf, 'error': 'unavailable'}
    story = pf == 'instagram' and is_story(u)
    if story and not have_cookies(): return {'success': False, 'platform': pf, 'error': 'story_setup', 'detail': 'Stories need IGD_IG_COOKIES (a cookies.txt of a spare Instagram account); none is configured.'}
    used = story
    info, err, detail = run_ytdlp(u, use_cookies=story)
    if err in ('login_required', 'story_setup') and pf == 'instagram' and not story and have_cookies():
        used = True; info, err, detail = run_ytdlp(u, use_cookies=True)
    via = 'yt-dlp'
    if err and pf == 'instagram' and not story and err != 'rate_limited':
        emb = instagram_embed(u)
        if emb: info, err, via = emb, None, 'instagram embed page'
    if err: r = {'success': False, 'platform': pf, 'error': err, 'detail': detail}
    else: r = normalize(info, pf); r['detail'] = detail if not r.get('success') else ''
    if debug: r['_info'] = info; r['_via'] = via; r['_cookies'] = used
    return r

def debug_report(url):
    r = resolve(url, debug=True); info = r.pop('_info', None); via = r.pop('_via', 'yt-dlp'); used = r.pop('_cookies', False)
    fmts = []
    if info:
        items = info.get('entries') if info.get('_type') == 'playlist' else [info]
        for n, it in enumerate([i for i in (items or []) if i], 1):
            for f in (it.get('formats') or ([it] if it.get('url') else [])):
                kind, why = classify_format(f, r.get('platform', ''))
                fmts.append({'item': n, 'id': str(f.get('format_id')), 'ext': f.get('ext'), 'protocol': f.get('protocol'), 'vcodec': f.get('vcodec'), 'acodec': f.get('acodec'), 'height': f.get('height'), 'kind': kind, 'why': why})
    return {'platform': r.get('platform'), 'success': bool(r.get('success')), 'error': r.get('error'), 'detail': r.get('detail', ''), 'via': via, 'cookies_used': used,
            'ffmpeg': bool(FFMPEG), 'yt_dlp': ytdlp_version(), 'formats': fmts[:60], 'variants': [{'label': v['label'], 'type': v['type'], 'format': v['format']} for v in r.get('variants', [])]}

# ---------- downloading ----------
class NoRedirect(urllib.request.HTTPRedirectHandler):
    def redirect_request(self, *a, **k): return None

def open_upstream(url, hdrs, allow_hosts=None):
    """GET with an https-only, public-IP-only check on every redirect hop. Returns the response or None."""
    op = urllib.request.build_opener(NoRedirect)
    for _ in range(4):
        sp = urllib.parse.urlsplit(url)
        if sp.scheme != 'https' or not sp.hostname or not public_host(sp.hostname): return None
        if allow_hosts and not any(sp.hostname == h or sp.hostname.endswith('.' + h) for h in allow_hosts): return None
        try: return op.open(urllib.request.Request(url, headers=hdrs), timeout=20)
        except urllib.error.HTTPError as e:
            if e.code in (301, 302, 303, 307, 308) and e.headers.get('Location'): url = urllib.parse.urljoin(url, e.headers['Location']); continue
            return None
        except Exception: return None
    return None

def fetch_to_file(url, hdrs, path):
    up = open_upstream(url, hdrs)
    if up is None: return False
    n = 0
    with open(path, 'wb') as fh:
        while True:
            c = up.read(65536)
            if not c: break
            n += len(c)
            if n > MAX_IN_BYTES: return False
            fh.write(c)
    return n > 0

def build_with_ffmpeg(d, tmp):
    """-> (path, content_type, ext) or None. d is a verified token payload."""
    if not FFMPEG: return None
    base = [FFMPEG, '-nostdin', '-hide_banner', '-loglevel', 'error', '-y']
    if d.get('k') == 'audio':
        src, out = os.path.join(tmp, 'in.bin'), os.path.join(tmp, 'out.mp3')
        if not fetch_to_file(d['u'], d.get('h') or {}, src): return None
        cmd = base + ['-i', src, '-vn', '-map', '0:a:0', '-c:a', 'libmp3lame', '-b:a', '192k', out]; ctype = 'audio/mpeg'
    else:
        v, a, out = os.path.join(tmp, 'v.bin'), os.path.join(tmp, 'a.bin'), os.path.join(tmp, 'out.mp4')
        if not fetch_to_file(d['u'], d.get('h') or {}, v) or not fetch_to_file(d['a'], d.get('ha') or {}, a): return None
        cmd = base + ['-i', v, '-i', a, '-map', '0:v:0', '-map', '1:a:0', '-c', 'copy', '-movflags', '+faststart', out]; ctype = 'video/mp4'
    r = subprocess.run(cmd, capture_output=True, text=True, timeout=150)
    if r.returncode != 0 or not os.path.isfile(out) or os.path.getsize(out) == 0:
        print('ffmpeg failed:', _tail(r.stderr), flush=True); return None
    return out, ctype, os.path.splitext(out)[1][1:]

class H(BaseHTTPRequestHandler):
    server_version = 'IGDResolver'; sys_version = ''
    def log_message(self, *a): pass
    def send_json(self, code, obj):
        b = json.dumps(obj).encode(); self.send_response(code); self.send_header('Content-Type', 'application/json'); self.send_header('Content-Length', str(len(b))); self.end_headers(); self.wfile.write(b)
    def do_GET(self):
        p = urllib.parse.urlsplit(self.path)
        if p.path == '/health': return self.send_json(200, {'ok': True, 'yt_dlp': ytdlp_version(), 'token_set': bool(TOKEN), 'public_base': PUBLIC_BASE, 'ffmpeg': bool(FFMPEG), 'ig_cookies': have_cookies()})
        if p.path == '/dl': return self.dl(urllib.parse.parse_qs(p.query).get('t', [''])[0])
        self.send_json(404, {'success': False, 'error': 'not_found'})
    def do_POST(self):
        if self.path not in ('/resolve', '/debug'): return self.send_json(404, {'success': False, 'error': 'not_found'})
        auth = self.headers.get('Authorization', '')
        if not TOKEN or not hmac.compare_digest(auth, 'Bearer ' + TOKEN): return self.send_json(401, {'success': False, 'error': 'unauthorized'})
        n = int(self.headers.get('Content-Length') or 0)
        if n <= 0 or n > 4096: return self.send_json(400, {'success': False, 'error': 'invalid_url'})
        try: body = json.loads(self.rfile.read(n))
        except ValueError: return self.send_json(400, {'success': False, 'error': 'invalid_url'})
        url = body.get('url') if isinstance(body, dict) else None
        if self.path == '/debug': return self.send_json(200, debug_report(url))
        r = resolve(url); self.send_json(200 if r.get('success') else 422, r)
    def dl(self, tok):
        d = unsign(tok)
        if not d: return self.send_json(403, {'success': False, 'error': 'expired'})
        if d.get('k') in ('audio', 'merge'): return self.dl_ffmpeg(d)
        up = open_upstream(d['u'], d.get('h') or {})
        if up is None: return self.send_json(502, {'success': False, 'error': 'unavailable'})
        ext = ''.join(c for c in str(d.get('x', 'mp4')) if c.isalnum())[:5] or 'bin'
        self.send_response(200); self.send_header('Content-Type', up.headers.get('Content-Type', 'application/octet-stream'))
        self.send_header('Content-Disposition', f'attachment; filename="igdown.{ext}"')
        if up.headers.get('Content-Length'): self.send_header('Content-Length', up.headers['Content-Length'])
        self.end_headers(); sent = 0
        try:
            while sent < MAX_DL_BYTES:
                c = up.read(65536)
                if not c: break
                self.wfile.write(c); sent += len(c)
        except Exception: pass
    def dl_ffmpeg(self, d):
        if not FFBUSY.acquire(timeout=25): return self.send_json(503, {'success': False, 'error': 'provider_error'})
        tmp = tempfile.mkdtemp(prefix='igdff')
        try:
            res = build_with_ffmpeg(d, tmp)
            if not res: return self.send_json(502, {'success': False, 'error': 'unavailable'})
            path, ctype, ext = res
            self.send_response(200); self.send_header('Content-Type', ctype); self.send_header('Content-Length', str(os.path.getsize(path)))
            self.send_header('Content-Disposition', f'attachment; filename="igdown.{ext}"'); self.end_headers()
            with open(path, 'rb') as fh:
                while True:
                    c = fh.read(65536)
                    if not c: break
                    self.wfile.write(c)
        except Exception as ex: print('dl_ffmpeg error:', type(ex).__name__, flush=True)
        finally:
            FFBUSY.release(); shutil.rmtree(tmp, ignore_errors=True)

if __name__ == '__main__':
    if not TOKEN: raise SystemExit('Set IGD_TOKEN (a long random secret) first.')
    print('ffmpeg:', FFMPEG or 'not installed (no MP3/HD merging)', '| instagram cookies:', 'yes' if have_cookies() else 'no', flush=True)
    ThreadingHTTPServer((os.environ.get('IGD_BIND', '127.0.0.1'), int(os.environ.get('IGD_PORT', '8787'))), H).serve_forever()
