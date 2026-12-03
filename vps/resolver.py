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
import base64, hashlib, hmac, html, ipaddress, json, os, re, secrets, shutil, socket, subprocess, sys, tempfile, threading, time
import urllib.error, urllib.parse, urllib.request
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer

TOKEN = os.environ.get('IGD_TOKEN', '')
SECRET = (os.environ.get('IGD_SIGN_SECRET') or TOKEN).encode()
PUBLIC_BASE = os.environ.get('IGD_PUBLIC_BASE', '').rstrip('/')          # e.g. https://example.com/_r
YTDLP = os.environ.get('YTDLP', 'yt-dlp')
FFMPEG = os.environ.get('FFMPEG') or shutil.which('ffmpeg') or ''
IG_COOKIES = os.environ.get('IGD_IG_COOKIES', '')                          # optional cookies.txt of a spare Instagram account
DATA_DIR = os.environ.get('IGD_DATA_DIR', '')                              # writable folder for Admin > Engine (yt-dlp copy, cookies, state)
if DATA_DIR and not IG_COOKIES: IG_COOKIES = os.path.join(DATA_DIR, 'ig_cookies.txt')
START = time.time()
ALLOW_YOUTUBE = os.environ.get('IGD_ALLOW_YOUTUBE') == '1'               # off by default (YouTube terms)
PROXY_PLATFORMS = set(filter(None, os.environ.get('IGD_PROXY_PLATFORMS', '*').split(',')))
MAX_DL_BYTES = int(os.environ.get('IGD_MAX_DL_MB', '300')) * 1024 * 1024
# Modern 1080p streams can exceed 200 MB before the audio track is merged.
# Keep an operator override, but make normal HD videos work out of the box.
MAX_IN_BYTES = int(os.environ.get('IGD_MAX_INPUT_MB', '500')) * 1024 * 1024   # per input file for ffmpeg jobs
BUSY = threading.Semaphore(int(os.environ.get('IGD_MAX_CONCURRENT', '4')))
FFBUSY = threading.Semaphore(int(os.environ.get('IGD_MAX_FFMPEG', '2')))
JOB_LOCK = threading.Lock()
JOBS = {}
JOB_TTL = 15 * 60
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
def custom_ytdlp(): return os.path.join(DATA_DIR, 'ytdlp', 'yt-dlp') if DATA_DIR else ''
def ytdlp_cmd():
    """The yt-dlp uploaded / updated from Admin > Engine wins; otherwise the one installed with the server."""
    c = custom_ytdlp()
    return [sys.executable, c] if c and os.path.isfile(c) else [YTDLP]
def ytdlp_version():
    if 'v' not in _VER:
        try: _VER['v'] = subprocess.run(ytdlp_cmd() + ['--version'], capture_output=True, text=True, timeout=15).stdout.strip().split('\n')[0][:60] or 'unknown'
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
        cmd = ytdlp_cmd() + ['--ignore-config', '--no-cookies-from-browser', '--no-cache-dir', '-J', '--no-playlist', '--no-warnings', '--socket-timeout', '15', '--format-sort', 'res,fps,codec:avc:m4a']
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

def _item_variants(it, platform, prefix='', single=True, source_url=''):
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
                        'download_url': _proxy({'k': 'merge', 'u': f['url'], 'a': a0['url'], 'h': _hdrs(f), 'ha': _hdrs(a0), 'x': 'mp4', 's': source_url, 'fv': str(f.get('format_id') or ''), 'fa': str(a0.get('format_id') or '')})})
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
                        'download_url': _proxy({'k': 'audio', 'u': src['url'], 'h': _hdrs(src), 'x': 'mp3', 's': source_url, 'fv': str(src.get('format_id') or '')})})
    elif aud and single:    # no ffmpeg: offer the original audio stream as-is (usually .m4a)
        f = aud[0]; ext = (f.get('ext') or 'm4a').lower()
        out.append({'label': 'Audio (' + ext.upper() + ')', 'format': ext, 'quality': None, 'type': 'audio', 'audio': True, 'size': f.get('filesize'), 'download_url': _direct(f, ext, platform)})
    return out

def normalize(info, platform):
    items = info.get('entries') if info.get('_type') == 'playlist' else [info]
    items = [i for i in (items or []) if i]; multi = len(items) > 1
    variants = []
    for n, it in enumerate(items, 1):
        source_url = str(it.get('webpage_url') or info.get('webpage_url') or info.get('original_url') or '')
        got = _item_variants(it, platform, f'Item {n}: ' if multi else '', single=not multi, source_url=source_url)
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

def fetch_to_file(url, hdrs, path, progress=None, stage='Downloading file'):
    """Download an input for ffmpeg without leaving a browser request hanging.

    CDN media URLs occasionally accept a connection but never send the first
    bytes.  urllib's connect timeout is not enough for that case, so keep a
    socket read timeout and treat every read failure as an unavailable stream.
    """
    n = 0; total = 0
    # Googlevideo can occasionally stop near the last chunk. Resume from the
    # bytes already written instead of discarding a nearly complete stream.
    for _ in range(3):
        if total and n >= total: return n > 0
        headers = dict(hdrs)
        if n: headers['Range'] = 'bytes=' + str(n) + '-'
        up = open_upstream(url, headers)
        if up is None: continue
        try:
            sock = getattr(getattr(getattr(up, 'fp', None), 'raw', None), '_sock', None)
            if sock: sock.settimeout(25)
            cr = str(up.headers.get('Content-Range') or '')
            match = re.search(r'/(\d+)$', cr)
            if match: total = int(match.group(1))
            elif not total:
                try: total = n + int(up.headers.get('Content-Length') or 0)
                except (TypeError, ValueError): total = 0
            if progress: progress(stage, n, total)
            with open(path, 'ab' if n else 'wb') as fh:
                while True:
                    if total and n >= total: return n > 0
                    c = up.read(262144)
                    if not c: return n > 0 and (not total or n >= total)
                    n += len(c)
                    if n > MAX_IN_BYTES: return False
                    fh.write(c)
                    if progress: progress(stage, n, total)
        except Exception:
            # The next pass adds a Range header and continues from n.
            pass
        finally:
            try: up.close()
            except Exception: pass
    return bool(n and (not total or n >= total))

def build_with_ffmpeg(d, tmp, progress=None):
    """-> (path, content_type, ext) or None. d is a verified token payload."""
    if not FFMPEG: return None
    base = [FFMPEG, '-nostdin', '-hide_banner', '-loglevel', 'error', '-y']
    if d.get('k') == 'audio':
        src, out = os.path.join(tmp, 'in.bin'), os.path.join(tmp, 'out.mp3')
        if not fetch_to_file(d['u'], d.get('h') or {}, src, progress, 'Downloading audio'): return None
        if progress: progress('Converting audio', 0, 0)
        cmd = base + ['-i', src, '-vn', '-map', '0:a:0', '-c:a', 'libmp3lame', '-b:a', '192k', out]; ctype = 'audio/mpeg'
    else:
        v, a, out = os.path.join(tmp, 'v.bin'), os.path.join(tmp, 'a.bin'), os.path.join(tmp, 'out.mp4')
        # YouTube commonly serves separate video and audio streams. Fetching
        # them concurrently removes one whole network wait from HD downloads.
        # The callback reports their real combined byte count to the UI.
        parts = {'video': [0, 0], 'audio': [0, 0]}; lock = threading.Lock(); ok = {}
        def part_progress(name):
            def emit(_stage, done, total):
                with lock:
                    parts[name] = [done, total]
                    if progress: progress('Downloading video and audio', sum(x[0] for x in parts.values()), sum(x[1] for x in parts.values()))
            return emit
        def grab(name, url, headers, path): ok[name] = fetch_to_file(url, headers, path, part_progress(name), 'Downloading ' + name)
        tv = threading.Thread(target=grab, args=('video', d['u'], d.get('h') or {}, v)); ta = threading.Thread(target=grab, args=('audio', d['a'], d.get('ha') or {}, a))
        tv.start(); ta.start(); tv.join(); ta.join()
        if not ok.get('video') or not ok.get('audio'): return None
        if progress: progress('Merging video and audio', 0, 0)
        cmd = base + ['-i', v, '-i', a, '-map', '0:v:0', '-map', '1:a:0', '-c', 'copy', '-movflags', '+faststart', out]; ctype = 'video/mp4'
    r = subprocess.run(cmd, capture_output=True, text=True, timeout=150)
    if r.returncode != 0 or not os.path.isfile(out) or os.path.getsize(out) == 0:
        print('ffmpeg failed:', _tail(r.stderr), flush=True); return None
    return out, ctype, os.path.splitext(out)[1][1:]

def refresh_source_urls(d):
    """Re-extract a media page when a short-lived CDN URL has expired."""
    source = str(d.get('s') or '')
    platform, _ = platform_of(source)
    if not platform or not d.get('fv'): return False
    info, err, _ = run_ytdlp(source)
    if err or not info: return False
    items = info.get('entries') if info.get('_type') == 'playlist' else [info]
    item = next((x for x in (items or []) if x), None)
    formats = (item or {}).get('formats') or []
    by_id = {str(f.get('format_id') or ''): f for f in formats}
    video = by_id.get(str(d.get('fv')))
    audio = by_id.get(str(d.get('fa'))) if d.get('k') == 'merge' else video
    if not video or not audio or not str(video.get('url') or '').startswith('https://') or not str(audio.get('url') or '').startswith('https://'): return False
    d['u'], d['h'] = video['url'], _hdrs(video)
    if d.get('k') == 'merge': d['a'], d['ha'] = audio['url'], _hdrs(audio)
    return True

# ---------- Prepared download jobs (real progress for MP3 / HD files) ----------
def cleanup_jobs():
    now = time.time(); old = []
    with JOB_LOCK:
        for jid, job in JOBS.items():
            if now - job.get('updated', now) > JOB_TTL: old.append((jid, job.get('tmp')))
        for jid, _ in old: JOBS.pop(jid, None)
    for _, tmp in old:
        if tmp: shutil.rmtree(tmp, ignore_errors=True)

def job_data(jid):
    cleanup_jobs()
    with JOB_LOCK:
        j = JOBS.get(jid)
        return dict(j) if j else None

def job_view(jid):
    j = job_data(jid)
    return {k: j.get(k) for k in ('state', 'stage', 'done', 'total', 'error', 'token')} if j else None

def job_set(jid, **values):
    with JOB_LOCK:
        j = JOBS.get(jid)
        if not j: return
        j.update(values); j['updated'] = time.time()

def prepare_job(tok):
    d = unsign(tok)
    if not d: return None, 'expired'
    if d.get('k') not in ('audio', 'merge'): return {'direct': True}, ''
    cleanup_jobs(); jid = secrets.token_urlsafe(18); tmp = tempfile.mkdtemp(prefix='igdjob')
    job_set(jid)  # no-op until the entry is registered below
    with JOB_LOCK:
        JOBS[jid] = {'token': tok, 'tmp': tmp, 'state': 'working', 'stage': 'Waiting for a converter', 'done': 0, 'total': 0, 'error': '', 'updated': time.time()}
    def report(stage, done, total): job_set(jid, stage=stage, done=int(done), total=int(total))
    def work():
        acquired = FFBUSY.acquire(timeout=25)
        if not acquired:
            job_set(jid, state='error', error='The converter is busy. Please try again.'); return
        try:
            report('Preparing file', 0, 0)
            res = build_with_ffmpeg(d, tmp, report)
            if not res and refresh_source_urls(d):
                report('Refreshing the source and retrying', 0, 0)
                res = build_with_ffmpeg(d, tmp, report)
            if not res: job_set(jid, state='error', error='The source stream was unavailable. Please choose another quality and try again.'); return
            path, ctype, ext = res
            job_set(jid, state='ready', stage='Ready to download', path=path, type=ctype, ext=ext)
        except Exception as ex:
            print('prepare job error:', type(ex).__name__, flush=True)
            job_set(jid, state='error', error='Could not prepare this file. Please try again.')
        finally: FFBUSY.release()
    threading.Thread(target=work, daemon=True).start()
    return {'id': jid}, ''

# ---------- Admin > Engine tools (token protected; only reachable from the website's PHP on 127.0.0.1) ----------
YTDLP_URL = 'https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp'
STATE_LOCK = threading.Lock(); OP_LOCK = threading.Lock(); OP = {'busy': False}
DL = {}; _DL_FLUSH = [0.0]

def data_ok():
    return bool(DATA_DIR) and os.path.isdir(DATA_DIR) and os.access(DATA_DIR, os.W_OK)
def state_load():
    try:
        with open(os.path.join(DATA_DIR, 'state.json'), 'r', encoding='utf-8') as f: d = json.load(f)
        return d if isinstance(d, dict) else {}
    except Exception: return {}
def state_save(d):
    if not data_ok(): return
    tmp = os.path.join(DATA_DIR, 'state.json.tmp')
    with open(tmp, 'w', encoding='utf-8') as f: json.dump(d, f)
    os.replace(tmp, os.path.join(DATA_DIR, 'state.json'))
def count_download():
    """Counts started downloads per day (shown in Admin > Analytics)."""
    day = time.strftime('%Y-%m-%d')
    with STATE_LOCK:
        DL[day] = DL.get(day, 0) + 1
        if time.time() - _DL_FLUSH[0] > 15 and data_ok():
            _DL_FLUSH[0] = time.time()
            for k in sorted(DL)[:-35]: DL.pop(k, None)
            st = state_load(); st['dl'] = DL; state_save(st)
def load_dl():
    for k, v in (state_load().get('dl') or {}).items():
        try: DL[str(k)] = int(v)
        except (TypeError, ValueError): pass

def valid_blob(b):
    if not (100000 <= len(b) <= 40 * 1024 * 1024): return 'The file size is not a normal yt-dlp size.'
    if not (b.startswith(b'#!') or b.startswith(b'PK\x03\x04')): return 'This is not a yt-dlp file (use the file named "yt-dlp" from the yt-dlp releases page).'
    if b'yt_dlp' not in b: return 'This file does not look like yt-dlp.'
    return ''
def run_version(path):
    try:
        r = subprocess.run([sys.executable, path, '--version'], capture_output=True, text=True, timeout=40)
        v = r.stdout.strip()
        return v if r.returncode == 0 and re.match(r'^\d{4}\.\d{1,2}\.\d{1,2}', v) else ''
    except Exception: return ''
def quick_test(path, url):
    try:
        r = subprocess.run([sys.executable, path, '--ignore-config', '--no-cache-dir', '-J', '--no-playlist', '--no-warnings', '--socket-timeout', '15', '--', url],
                           capture_output=True, text=True, timeout=60)
        if r.returncode != 0: return False
        json.loads(r.stdout); return True
    except Exception: return False

def install_ytdlp(blob, test_url='', skip_same=False):
    """Check the file, run it, optionally test a real link, then swap it in. The old copy is kept so Admin can roll back."""
    if not data_ok(): return {'ok': False, 'message': 'The engine data folder is not writable. Run server-setup.sh once more on the server.'}
    err = valid_blob(blob)
    if err: return {'ok': False, 'message': err}
    d = os.path.join(DATA_DIR, 'ytdlp'); os.makedirs(d, exist_ok=True)
    cur, prev, new = os.path.join(d, 'yt-dlp'), os.path.join(d, 'yt-dlp.prev'), os.path.join(d, 'yt-dlp.new')
    with open(new, 'wb') as f: f.write(blob)
    os.chmod(new, 0o755)
    ver = run_version(new)
    if not ver:
        os.remove(new); return {'ok': False, 'message': 'The file did not run on this server, so it was not installed.'}
    old = ytdlp_version()
    if skip_same and ver == old:
        os.remove(new); return {'ok': True, 'same': True, 'version': ver, 'message': 'Already the newest version (' + ver + ').'}
    if test_url and not quick_test(new, test_url):
        os.remove(new); return {'ok': False, 'message': 'The new version (' + ver + ') failed your test link, so it was NOT installed. The current version stays.'}
    if os.path.isfile(cur): os.replace(cur, prev)
    os.replace(new, cur); _VER.clear()
    return {'ok': True, 'version': ver, 'previous': old, 'message': 'Updated yt-dlp: ' + old + ' -> ' + ver + '.'}

def download_latest():
    req = urllib.request.Request(YTDLP_URL, headers={'User-Agent': 'IGDown-engine'})
    with urllib.request.urlopen(req, timeout=40) as r: return r.read(40 * 1024 * 1024 + 1)
def update_job(auto=False):
    if not OP_LOCK.acquire(blocking=False): return
    OP['busy'] = True
    try:
        st = state_load()
        try: res = install_ytdlp(download_latest(), test_url=str(st.get('test_url') or ''), skip_same=True)
        except Exception as ex: res = {'ok': False, 'message': 'Download failed (' + type(ex).__name__ + '). Check that the server can reach github.com.'}
        res['at'] = int(time.time()); res['auto'] = bool(auto)
        st = state_load(); st['last'] = res
        if auto: st['last_auto'] = time.time()
        state_save(st)
        print('yt-dlp update:', res.get('message'), flush=True)
    finally:
        OP['busy'] = False; OP_LOCK.release()
def rollback():
    if not data_ok(): return {'ok': False, 'message': 'The engine data folder is not writable.'}
    d = os.path.join(DATA_DIR, 'ytdlp'); cur, prev = os.path.join(d, 'yt-dlp'), os.path.join(d, 'yt-dlp.prev')
    if os.path.isfile(prev): os.replace(prev, cur); _VER.clear(); return {'ok': True, 'message': 'Went back to the previous yt-dlp (' + ytdlp_version() + ').'}
    if os.path.isfile(cur): os.remove(cur); _VER.clear(); return {'ok': True, 'message': 'Now using the yt-dlp that came with the server (' + ytdlp_version() + ').'}
    return {'ok': False, 'message': 'Nothing to go back to.'}
def auto_loop():
    while True:
        time.sleep(1800)
        try:
            st = state_load()
            if not st.get('auto_update') or time.time() - float(st.get('last_auto') or 0) < 22 * 3600: continue
            if not (2 <= time.localtime().tm_hour <= 6): continue          # quiet hours only
            update_job(auto=True)
        except Exception as ex: print('auto-update error:', type(ex).__name__, flush=True)

def save_cookies(text):
    if not data_ok(): return {'ok': False, 'message': 'The engine data folder is not writable. Run server-setup.sh once more on the server.'}
    t = text.replace('\r\n', '\n').replace('\r', '\n').strip()
    if len(t) < 50 or len(t) > 400000: return {'ok': False, 'message': 'The cookies text has a wrong size.'}
    good = [l for l in t.split('\n') if l and not l.startswith('#') and len(l.split('\t')) >= 7]
    if not good: return {'ok': False, 'message': 'This is not a cookies.txt file (Netscape format with tab separated columns).'}
    if 'instagram.com' not in t: return {'ok': False, 'message': 'No instagram.com cookies were found in this text.'}
    if not t.startswith('# Netscape HTTP Cookie File') and not t.startswith('# HTTP Cookie File'): t = '# Netscape HTTP Cookie File\n' + t
    tmp = IG_COOKIES + '.tmp'
    fd = os.open(tmp, os.O_WRONLY | os.O_CREAT | os.O_TRUNC, 0o600)
    with os.fdopen(fd, 'w', encoding='utf-8') as f: f.write(t + '\n')
    os.replace(tmp, IG_COOKIES)
    return {'ok': True, 'message': 'Instagram cookies saved (' + str(len(good)) + ' cookies). Stories are now enabled.'}
def status():
    st = state_load(); c = custom_ytdlp()
    return {'ok': True, 'engine': 2, 'yt_dlp': ytdlp_version(), 'source': 'custom' if (c and os.path.isfile(c)) else 'bundled',
            'has_prev': bool(DATA_DIR) and os.path.isfile(os.path.join(DATA_DIR, 'ytdlp', 'yt-dlp.prev')),
            'ffmpeg': bool(FFMPEG), 'cookies': have_cookies(), 'data_dir': data_ok(), 'auto': bool(st.get('auto_update')),
            'test_url': str(st.get('test_url') or ''), 'busy': OP['busy'], 'last': st.get('last'),
            'downloads': dict(sorted(DL.items())[-35:]), 'uptime': int(time.time() - START)}

class H(BaseHTTPRequestHandler):
    server_version = 'IGDResolver'; sys_version = ''
    def log_message(self, *a): pass
    def send_json(self, code, obj):
        b = json.dumps(obj).encode(); self.send_response(code); self.send_header('Content-Type', 'application/json'); self.send_header('Content-Length', str(len(b))); self.end_headers(); self.wfile.write(b)
    def do_GET(self):
        p = urllib.parse.urlsplit(self.path)
        if p.path.startswith('/admin/'): return self.admin(p.path)
        if p.path == '/health': return self.send_json(200, {'ok': True, 'yt_dlp': ytdlp_version(), 'token_set': bool(TOKEN), 'public_base': PUBLIC_BASE, 'ffmpeg': bool(FFMPEG), 'ig_cookies': have_cookies(), 'engine': 2, 'admin_tools': data_ok()})
        q = urllib.parse.parse_qs(p.query)
        if p.path == '/prepare': return self.prepare(q.get('t', [''])[0])
        if p.path == '/status': return self.progress(q.get('id', [''])[0])
        if p.path == '/dl': return self.dl(q.get('t', [''])[0], q.get('job', [''])[0])
        self.send_json(404, {'success': False, 'error': 'not_found'})
    def do_POST(self):
        if self.path.startswith('/admin/'): return self.admin(self.path)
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
    def read_body(self, limit):
        n = int(self.headers.get('Content-Length') or 0)
        if n <= 0 or n > limit: return None
        buf = b''
        while len(buf) < n:
            c = self.rfile.read(min(65536, n - len(buf)))
            if not c: break
            buf += c
        return buf if len(buf) == n else None
    def admin(self, path):
        auth = self.headers.get('Authorization', '')
        if not TOKEN or not hmac.compare_digest(auth, 'Bearer ' + TOKEN): return self.send_json(401, {'ok': False, 'error': 'unauthorized'})
        get = self.command == 'GET'
        try:
            if path == '/admin/status' and get: return self.send_json(200, status())
            if get: return self.send_json(404, {'ok': False, 'error': 'not_found'})
            if path == '/admin/ytdlp/update':
                if OP['busy']: return self.send_json(200, {'ok': False, 'message': 'An update is already running.'})
                threading.Thread(target=update_job, daemon=True).start()
                return self.send_json(200, {'ok': True, 'started': True, 'message': 'Update started. It takes about a minute. Reload this page to see the result.'})
            if path == '/admin/ytdlp/upload':
                b = self.read_body(40 * 1024 * 1024)
                if b is None: return self.send_json(400, {'ok': False, 'message': 'No file received.'})
                if not OP_LOCK.acquire(blocking=False): return self.send_json(200, {'ok': False, 'message': 'An update is already running.'})
                try: res = install_ytdlp(b, test_url=str(state_load().get('test_url') or ''))
                finally: OP_LOCK.release()
                st = state_load(); res['at'] = int(time.time()); res['auto'] = False; res['source'] = 'upload'; st['last'] = res; state_save(st)
                return self.send_json(200, res)
            if path == '/admin/ytdlp/rollback': return self.send_json(200, rollback())
            if path == '/admin/auto':
                b = self.read_body(4096) or b'{}'; j = json.loads(b)
                url = str(j.get('test_url') or '').strip()[:300]
                if url and not re.match(r'^https://[^\s]+$', url): return self.send_json(200, {'ok': False, 'message': 'The test link must start with https://'})
                st = state_load(); st['auto_update'] = bool(j.get('enabled')); st['test_url'] = url; state_save(st)
                return self.send_json(200, {'ok': True, 'message': 'Saved.'})
            if path == '/admin/cookies':
                b = self.read_body(450000)
                if b is None: return self.send_json(400, {'ok': False, 'message': 'No cookies text received.'})
                return self.send_json(200, save_cookies(b.decode('utf-8', 'replace')))
            if path == '/admin/cookies/delete':
                try: os.remove(IG_COOKIES)
                except OSError: pass
                return self.send_json(200, {'ok': True, 'message': 'Instagram cookies removed.'})
            if path == '/admin/restart':
                self.send_json(200, {'ok': True, 'message': 'Restarting the engine. It is back in a few seconds.'})
                threading.Timer(0.6, lambda: os._exit(0)).start(); return
        except Exception as ex:
            print('admin error:', type(ex).__name__, ex, flush=True)
            return self.send_json(500, {'ok': False, 'message': 'Engine error: ' + type(ex).__name__})
        self.send_json(404, {'ok': False, 'error': 'not_found'})
    def prepare(self, tok):
        r, err = prepare_job(tok)
        if not r: return self.send_json(403, {'success': False, 'error': err or 'expired'})
        return self.send_json(200, {'success': True, **r})
    def progress(self, jid):
        j = job_view(jid)
        if not j: return self.send_json(404, {'success': False, 'error': 'expired'})
        j.pop('token', None)
        return self.send_json(200, {'success': True, **j})
    def send_prepared(self, job):
        path = job.get('path')
        if not path or not os.path.isfile(path): return self.send_json(410, {'success': False, 'error': 'expired'})
        ext = ''.join(c for c in str(job.get('ext', 'mp4')) if c.isalnum())[:5] or 'bin'
        self.send_response(200); self.send_header('Content-Type', job.get('type') or 'application/octet-stream')
        self.send_header('Content-Length', str(os.path.getsize(path))); self.send_header('Content-Disposition', f'attachment; filename="igdown.{ext}"'); self.end_headers()
        try:
            with open(path, 'rb') as fh:
                while True:
                    c = fh.read(65536)
                    if not c: break
                    self.wfile.write(c)
        except Exception: pass
    def dl(self, tok, jid=''):
        d = unsign(tok)
        if not d: return self.send_json(403, {'success': False, 'error': 'expired'})
        if jid:
            j = job_data(jid)
            if not j or not hmac.compare_digest(str(j.get('token') or ''), tok): return self.send_json(403, {'success': False, 'error': 'expired'})
            if j.get('state') != 'ready': return self.send_json(409, {'success': False, 'error': 'preparing'})
            return self.send_prepared(j)
        count_download()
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
        acquired = FFBUSY.acquire(timeout=25)
        if not acquired: return self.send_json(503, {'success': False, 'error': 'provider_error'})
        tmp = tempfile.mkdtemp(prefix='igdff')
        headers_sent = False
        try:
            res = build_with_ffmpeg(d, tmp)
            if not res: return self.send_json(502, {'success': False, 'error': 'unavailable'})
            path, ctype, ext = res
            self.send_response(200); self.send_header('Content-Type', ctype); self.send_header('Content-Length', str(os.path.getsize(path)))
            self.send_header('Content-Disposition', f'attachment; filename="igdown.{ext}"'); self.end_headers(); headers_sent = True
            with open(path, 'rb') as fh:
                while True:
                    c = fh.read(65536)
                    if not c: break
                    self.wfile.write(c)
        except Exception as ex:
            print('dl_ffmpeg error:', type(ex).__name__, flush=True)
            if not headers_sent:
                try: self.send_json(502, {'success': False, 'error': 'unavailable'})
                except Exception: pass
        finally:
            if acquired: FFBUSY.release()
            shutil.rmtree(tmp, ignore_errors=True)

if __name__ == '__main__':
    if not TOKEN: raise SystemExit('Set IGD_TOKEN (a long random secret) first.')
    print('ffmpeg:', FFMPEG or 'not installed (no MP3/HD merging)', '| instagram cookies:', 'yes' if have_cookies() else 'no', flush=True)
    if DATA_DIR:
        load_dl(); threading.Thread(target=auto_loop, daemon=True).start()
    ThreadingHTTPServer((os.environ.get('IGD_BIND', '127.0.0.1'), int(os.environ.get('IGD_PORT', '8787'))), H).serve_forever()
