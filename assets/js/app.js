(function () {
  'use strict';
  var HOSTS = { instagram: ['instagram.com', 'instagr.am'], youtube: ['youtube.com', 'youtu.be'], facebook: ['facebook.com', 'fb.watch', 'fb.com'],
    tiktok: ['tiktok.com'], twitter: ['twitter.com', 'x.com'], pinterest: ['pinterest.com', 'pin.it'], reddit: ['reddit.com', 'redd.it'],
    snapchat: ['snapchat.com'], threads: ['threads.net', 'threads.com'], vimeo: ['vimeo.com'], dailymotion: ['dailymotion.com', 'dai.ly'], tumblr: ['tumblr.com'],
    linkedin: ['linkedin.com', 'lnkd.in'], twitch: ['twitch.tv'], telegram: ['t.me', 'telegram.me'], likee: ['likee.video', 'likee.com'], vk: ['vk.com', 'vk.ru', 'vkvideo.ru'],
    imgur: ['imgur.com'], ninegag: ['9gag.com'], rumble: ['rumble.com'], bluesky: ['bsky.app'], streamable: ['streamable.com'], soundcloud: ['soundcloud.com'],
    bilibili: ['bilibili.com', 'b23.tv'], odysee: ['odysee.com'] };
  var NAMES = { instagram: 'Instagram', youtube: 'YouTube', facebook: 'Facebook', tiktok: 'TikTok', twitter: 'X (Twitter)', pinterest: 'Pinterest', reddit: 'Reddit', snapchat: 'Snapchat', threads: 'Threads', vimeo: 'Vimeo', dailymotion: 'Dailymotion', tumblr: 'Tumblr', linkedin: 'LinkedIn', twitch: 'Twitch',
    telegram: 'Telegram', likee: 'Likee', vk: 'VK', imgur: 'Imgur', ninegag: '9GAG', rumble: 'Rumble', bluesky: 'Bluesky', streamable: 'Streamable', soundcloud: 'SoundCloud', bilibili: 'Bilibili', odysee: 'Odysee' };
  function parse(v) {
    v = (v || '').trim();
    if (!v || v.length > 2048) return null;
    try { var u = new URL(v); } catch (e) { return null; }
    if (u.protocol !== 'https:' && u.protocol !== 'http:') return null;
    return u;
  }
  function detect(u) {
    var h = u.hostname.toLowerCase();
    for (var p in HOSTS) for (var i = 0; i < HOSTS[p].length; i++) { var d = HOSTS[p][i]; if (h === d || h.endsWith('.' + d)) return p; }
    return null;
  }
  var holder = document.getElementById('tool') || document.getElementById('wa'), T = {};
  try { T = JSON.parse((holder && holder.dataset.i18n) || '{}'); } catch (e) {}
  function tr(k, d) { return T[k] || d; }
  var burger = document.querySelector('.burger'), nav = document.getElementById('nav');
  if (burger) burger.addEventListener('click', function () { var o = nav.classList.toggle('open'); burger.setAttribute('aria-expanded', o); });

  var form = document.getElementById('tool');
  if (form) {
    var input = document.getElementById('url'), plat = document.getElementById('plat'), msg = document.getElementById('msg'),
      res = document.getElementById('result'), go = document.getElementById('go'), clr = document.getElementById('clear'),
      auto = document.getElementById('autopaste'), paste = document.getElementById('paste');
    var csrfEl = document.querySelector('meta[name=csrf-token]');
    var csrf = csrfEl ? csrfEl.content : '';
    var apiBase = (form.dataset.apiBase || '').replace(/\/$/, '');
    var resolveUrl = apiBase ? apiBase + '/api/v1/resolve.php' : '/api/resolve.php';
    function say(t, cls) { msg.textContent = t; msg.className = 'msg ' + (cls || ''); }
    var modes = form.querySelectorAll('.igmode .im'), hint = document.getElementById('modehint');
    modes.forEach(function (b) { b.addEventListener('click', function () {
      modes.forEach(function (x) { x.classList.toggle('on', x === b); x.setAttribute('aria-selected', x === b ? 'true' : 'false'); });
      if (b.dataset.ph) input.placeholder = b.dataset.ph;
      if (hint && b.dataset.hint) hint.textContent = b.dataset.hint;
      input.focus();
    }); });
    function update() {
      clr.hidden = !input.value;
      var u = parse(input.value), p = u && detect(u);
      plat.textContent = tr('plat', 'Platform') + ': ' + (!input.value ? tr('plat_none', 'not detected') : p ? NAMES[p] : u ? tr('plat_unsup', 'not supported') : tr('plat_none', 'not detected'));
    }
    async function readClip(manual) {
      if (!navigator.clipboard || !navigator.clipboard.readText || !window.isSecureContext) { say(tr('j_nocb', 'Paste with Ctrl+V.'), 'err'); return; }
      try {
        var t = (await navigator.clipboard.readText()).trim();
        if (parse(t)) { input.value = t; update(); say(tr('j_pasted', 'Link pasted.'), 'okc'); }
        else if (manual) say(tr('j_nolink', 'No link in clipboard.'), 'err');
      } catch (e) { say(tr('j_denied', 'Paste manually (Ctrl+V).'), 'err'); if (auto) auto.checked = false; }
    }
    paste.addEventListener('click', function () { readClip(true); });
    clr.addEventListener('click', function () { input.value = ''; res.textContent = ''; say(''); update(); input.focus(); });
    input.addEventListener('input', update);
    try { auto.checked = localStorage.getItem('autopaste') === '1'; } catch (e) {}
    auto.addEventListener('change', function () { try { localStorage.setItem('autopaste', auto.checked ? '1' : '0'); } catch (e) {} if (auto.checked) readClip(true); });
    input.addEventListener('focus', function () { if (auto.checked && !input.value) readClip(false); });
    form.addEventListener('submit', async function (ev) {
      ev.preventDefault(); res.textContent = '';
      var u = parse(input.value);
      if (!u) { say(tr('e_invalid_url', 'Enter a valid link.'), 'err'); return; }
      var p = detect(u);
      if (!p) { say(tr('e_unsupported_platform', 'Not supported.'), 'err'); return; }
      go.disabled = true; say(tr('busy', 'Fetching…'));
      try {
        var headers = { 'Content-Type': 'application/json' };
        if (apiBase) headers['X-Client'] = 'web'; else headers['X-CSRF-Token'] = csrf;
        var r = await fetch(resolveUrl, { method: 'POST', headers: headers, body: JSON.stringify({ url: input.value.trim() }) });
        var d = await r.json();
        if (!d.success) { say(r.status === 429 ? tr('e_rate', 'Too many requests.') : r.status === 403 ? tr('e_session', 'Reload the page.') : tr('e_' + d.error, tr('e_generic', 'Something went wrong.')), 'err'); return; }
        say(tr('pick_opt', 'Select an option.'), 'okc');
        var box = document.createElement('div'); box.className = 'res';
        var head = document.createElement('div'); head.className = 'res-head';
        if (d.thumbnail) { var im = document.createElement('img'); im.src = d.thumbnail; im.alt = ''; im.width = 84; im.height = 84; im.className = 'res-thumb'; im.referrerPolicy = 'no-referrer'; head.appendChild(im); }
        if (d.title) { var t = document.createElement('strong'); t.className = 'res-title'; t.textContent = d.title; head.appendChild(t); }
        if (head.firstChild) box.appendChild(head);
        var row = document.createElement('div'); row.className = 'res-btns';
        var slow = false;
        d.variants.forEach(function (v) {
          var a = document.createElement('a'); a.className = 'btn go' + (v.type === 'audio' ? ' audio' : v.type === 'image' ? ' photo' : ''); a.rel = 'noopener noreferrer'; a.href = v.download_url;
          var fmt = (v.format || '').toUpperCase(), lab = v.label || '', parts = [lab];
          if (fmt && lab.toUpperCase().indexOf(fmt) < 0) parts.push(fmt);
          if (v.type === 'audio' || /HD$/.test(lab)) slow = true;
          a.setAttribute('download', ''); a.textContent = tr('dl', 'Download') + ' ' + parts.filter(Boolean).join(' \u00b7 ');
          // MP3/HD files have to be built on the resolver. The progress data
          // below is emitted from the actual input-byte reads, not a timer.
          a.addEventListener('click', function (ev) {
            ev.preventDefault();
            if (a.dataset.pending === '1') return;
            var source = new URL(a.href, window.location.href);
            function startFile(url) {
              var frame = document.createElement('iframe');
              frame.hidden = true; frame.setAttribute('aria-hidden', 'true'); frame.src = url;
              document.body.appendChild(frame);
              window.setTimeout(function () { if (frame.parentNode) frame.parentNode.removeChild(frame); }, 300000);
            }
            // Direct files are already hosted upstream; let the browser show
            // its native byte progress for those downloads.
            if (!/\/_r\/dl$/.test(source.pathname)) { startFile(source.href); return; }
            a.dataset.pending = '1';
            var original = a.textContent;
            Array.prototype.forEach.call(row.querySelectorAll('a'), function (b) { b.classList.add('is-preparing'); b.setAttribute('aria-disabled', 'true'); });
            a.textContent = 'Preparing ' + (fmt || 'file') + '\u2026';
            var meter = box.querySelector('.download-progress');
            if (!meter) { meter = document.createElement('div'); meter.className = 'download-progress'; meter.innerHTML = '<div class="download-progress-bar"><i></i></div><small></small>'; box.appendChild(meter); }
            function showProgress(s) {
              var pct = s.total > 0 ? Math.max(0, Math.min(100, Math.round((s.done || 0) * 100 / s.total))) : null;
              meter.classList.toggle('indeterminate', pct === null);
              meter.querySelector('i').style.width = pct === null ? '' : pct + '%';
              meter.querySelector('small').textContent = (s.stage || 'Preparing file') + (pct === null ? '' : ' · ' + pct + '%');
              say((s.stage || 'Preparing your file') + (pct === null ? '\u2026' : ' ' + pct + '%'), 'okc');
            }
            function reset(message) {
              Array.prototype.forEach.call(row.querySelectorAll('a'), function (b) { b.classList.remove('is-preparing'); b.removeAttribute('aria-disabled'); b.dataset.pending = ''; });
              a.textContent = original; if (message) say(message, 'err');
            }
            (async function () {
              try {
                var prep = new URL(source.href); prep.pathname = prep.pathname.replace(/\/dl$/, '/prepare');
                var first = await fetch(prep.href, { credentials: 'same-origin' }); var job = await first.json();
                if (!first.ok || !job.success) throw new Error('Could not start the download.');
                if (job.direct) { startFile(source.href); meter.remove(); reset(); return; }
                var status = new URL(source.href); status.pathname = status.pathname.replace(/\/dl$/, '/status'); status.search = '?id=' + encodeURIComponent(job.id);
                while (true) {
                  await new Promise(function (resolve) { window.setTimeout(resolve, 700); });
                  var response = await fetch(status.href, { credentials: 'same-origin', cache: 'no-store' }); var state = await response.json();
                  if (!response.ok || !state.success) throw new Error('Preparation expired. Please try again.');
                  showProgress(state);
                  if (state.state === 'ready') { meter.querySelector('i').style.width = '100%'; meter.classList.remove('indeterminate'); startFile(source.href + '&job=' + encodeURIComponent(job.id)); reset(); return; }
                  if (state.state === 'error') throw new Error(state.error || 'Could not prepare this file.');
                }
              } catch (error) { reset(error.message || 'Could not prepare this file.'); }
            })();
          });
          row.appendChild(a);
        });
        box.appendChild(row);
        if (d.message) { var n = document.createElement('p'); n.textContent = d.message; box.appendChild(n); }
        if (slow) { var pn = document.createElement('p'); pn.textContent = tr('prep', 'MP3 and HD files are prepared on our server, so the download can take a few seconds to start.'); box.appendChild(pn); }
        res.appendChild(box);
      } catch (e) { say(tr('e_net', 'Could not reach the server.'), 'err'); }
      finally { go.disabled = false; }
    });
    update();
  }

  var wa = document.getElementById('wafile');
  if (wa) {
    var wm = document.getElementById('wamsg'), wp = document.getElementById('wapreview'), cur = null;
    wa.addEventListener('change', function () {
      wp.textContent = ''; if (cur) URL.revokeObjectURL(cur);
      var f = wa.files[0]; if (!f) return;
      if (!/^(image|video)\//.test(f.type)) { wm.textContent = tr('wa_bad', 'Choose a photo or video.'); wm.className = 'msg err'; return; }
      cur = URL.createObjectURL(f);
      var el = document.createElement(f.type.indexOf('video') === 0 ? 'video' : 'img');
      el.src = cur; if (el.tagName === 'VIDEO') el.controls = true; else el.alt = 'Selected Status preview';
      var a = document.createElement('a'); a.className = 'btn go'; a.href = cur; a.download = 'status-' + f.name.replace(/[^\w.\-]/g, '_'); a.textContent = tr('wa_save', 'Save to device'); a.style.marginTop = '10px'; a.style.display = 'block'; a.style.textAlign = 'center';
      wp.appendChild(el); wp.appendChild(a);
      wm.textContent = tr('wa_ready', 'Ready.'); wm.className = 'msg okc';
    });
  }
})();
