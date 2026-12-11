/* ZBMedia 前台播放器脚本（无依赖，HLS 按需加载 hls.js） */
(function () {
  'use strict';

  function q(root, sel) { return root.querySelector(sel); }
  function qa(root, sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); }
  function cfg(root) {
    let e = q(root, '.zbm-data');
    if (!e) { return null; }
    let t = (e.textContent || e.innerHTML || '').trim();
    try { return JSON.parse(t); } catch (x) { return null; }
  }
  function fmt(s) {
    if (!isFinite(s) || s < 0) { s = 0; }
    let m = Math.floor(s / 60), r = Math.floor(s % 60);
    return m + ':' + (r < 10 ? '0' : '') + r;
  }
  function isHls(t) { return !!(t && (t.hls || /\.m3u8(\?|$)/i.test(t.url || ''))); }

  /* hls.js：优先用插件目录内的本地副本（国内手机网络也能加载），
     其次依次尝试后台配置的 CDN，任一成功即回调。 */
  let hlsState = 0; /* 0=未加载 1=加载中 2=完成 */
  let hlsWaiters = [];
  function playerBase() {
    let s = document.querySelector('script[data-zbm-player]');
    if (!s || !s.src) { return ''; }
    return s.src.replace(/[^\/]*$/, '');
  }
  function loadScript(urls, cb) {
    if (window.Hls) { cb(); return; }
    hlsWaiters.push(cb);
    if (hlsState === 1) { return; }
    if (hlsState === 2) { flushHls(); return; }
    hlsState = 1;
    let list = [];
    let local = playerBase();
    if (local) { list.push(local + 'hls.min.js'); }
    if (Object.prototype.toString.call(urls) === '[object Array]') {
      list = list.concat(urls);
    } else if (urls) {
      list.push(urls);
    }
    function flushHls() {
      let ws = hlsWaiters.slice(); hlsWaiters = [];
      for (let i = 0; i < ws.length; i++) { ws[i](); }
    }
    function finish() { hlsState = 2; flushHls(); }
    function next() {
      if (!list.length) { finish(); return; }
      let u = list.shift();
      if (!u) { next(); return; }
      let s = document.createElement('script');
      s.src = u; s.async = true; s.setAttribute('data-zbm-hls', '1');
      s.onload = finish;
      s.onerror = function () {
        if (s.parentNode) { s.parentNode.removeChild(s); }
        next();
      };
      (document.head || document.body).appendChild(s);
    }
    next();
  }
  function isMobile() {
    return /Android|iPhone|iPad|iPod|Windows Phone|Mobile/i.test(navigator.userAgent || '');
  }
  function showMask(root, msg) {
    let m = q(root, '.zbm-mask');
    if (m) { let t = q(m, '.zbm-msg'); if (t) { t.textContent = msg; } m.style.display = 'flex'; }
  }
  function hideMask(root) { let m = q(root, '.zbm-mask'); if (m) { m.style.display = 'none'; } }
  function bindRetry(root) {
    let b = q(root, '.zbm-retry');
    if (b) { b.onclick = function () { location.reload(); }; }
  }

  const SVG_PLAY = '<svg viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>';
  const SVG_PAUSE = '<svg viewBox="0 0 24 24"><path d="M6 5h4v14H6zm8 0h4v14h-4z"/></svg>';

  /* ---------------- 视频 ---------------- */
  function initVideo(root, c) {
    let v = q(root, '.zbm-video');
    let tracks = c.tracks || [];
    if (!v || !tracks.length) { return; }
    let source = q(v, 'source');
    if (source && v.removeChild) { v.removeChild(source); }
    let hls = null, idx = 0;

    function activate(i) {
      qa(root, '.zbm-vlist li').forEach(function (li, k) { li.className = k === i ? 'active' : ''; });
    }
    function load(i) {
      idx = i;
      let t = tracks[i];
      hideMask(root);
      activate(i);
      if (hls) { try { hls.destroy(); } catch (e) {} hls = null; }
      if (isHls(t)) {
        loadScript([c.hlsjs], function () {
          if (window.Hls && window.Hls.isSupported()) {
            /* 手机 WebView 关闭 Worker 更稳；按播放器尺寸选码率节省流量 */
            hls = new window.Hls({
              enableWorker: !isMobile(),
              capLevelToPlayerSize: true,
              lowLatencyMode: false
            });
            hls.loadSource(t.url);
            hls.attachMedia(v);
            hls.on(window.Hls.Events.MANIFEST_PARSED, function () {
              if (c.autoplay) {
                v.muted = true;
                let p = v.play(); if (p && p.catch) { p.catch(function () {}); }
              }
            });
            hls.on(window.Hls.Events.ERROR, function (ev, data) {
              if (data && data.fatal) { showMask(root, '播放出错或链接已失效，请刷新页面重试'); }
            });
          } else if (v.canPlayType && v.canPlayType('application/vnd.apple.mpegurl')) {
            v.src = t.url; v.load();
          } else { showMask(root, '当前浏览器不支持 HLS(m3u8) 播放'); }
        });
      } else {
        v.src = t.url;
        v.load();
        if (c.autoplay) {
          v.muted = true;
          let p = v.play(); if (p && p.catch) { p.catch(function () {}); }
        }
      }
    }
    v.addEventListener('error', function () { showMask(root, '播放链接已失效或网络异常，请刷新页面重试'); });
    bindRetry(root);
    qa(root, '.zbm-vlist li').forEach(function (li) {
      li.onclick = function () {
        load(parseInt(li.getAttribute('data-index'), 10) || 0);
        if (v.play) { let p = v.play(); if (p && p.catch) { p.catch(function () {}); } }
      };
    });
    if (c.contextmenu) { root.addEventListener('contextmenu', function (e) { e.preventDefault(); }); }
    root.tabIndex = 0;
    root.addEventListener('keydown', function (e) {
      let k = e.key || e.keyCode;
      if (k === ' ' || k === 32) { e.preventDefault(); v.paused ? v.play() : v.pause(); }
      else if (k === 'ArrowRight' || k === 39) { v.currentTime = Math.min(v.duration || 0, v.currentTime + 5); }
      else if (k === 'ArrowLeft' || k === 37) { v.currentTime = Math.max(0, v.currentTime - 5); }
      else if (k === 'f' || k === 70) { if (v.requestFullscreen) { v.requestFullscreen(); } }
      else if (k === 'm' || k === 77) { v.muted = !v.muted; }
    });
    load(0);
  }

  /* ---------------- 音乐 ---------------- */
  function initAudio(root, c) {
    let a = q(root, '.zbm-audio-el');
    let tracks = c.tracks || [];
    if (!a || !tracks.length) { return; }
    let idx = 0, mode = 0;
    let btnPlay = q(root, '[data-act="play"]');
    let btnPrev = q(root, '[data-act="prev"]');
    let btnNext = q(root, '[data-act="next"]');
    let btnMode = q(root, '.zbm-mode');
    let vol = q(root, '[data-act="volume"]');
    let bar = q(root, '.zbm-track');
    let fill = q(root, '.zbm-fill');
    let dot = q(root, '.zbm-dot');
    let cur = q(root, '.zbm-cur');
    let dur = q(root, '.zbm-dur');
    let cover = q(root, '.zbm-cover img');
    let title = q(root, '.zbm-audio-title');
    let modeNames = ['顺序', '单曲', '随机'];

    a.volume = vol ? parseFloat(vol.value) : 0.8;

    function paintPlay(on) { if (btnPlay) { btnPlay.innerHTML = on ? SVG_PAUSE : SVG_PLAY; btnPlay.title = on ? '暂停' : '播放'; } }
    function activate(i) {
      qa(root, '.zbm-playlist li').forEach(function (li, k) { li.className = k === i ? 'active' : ''; });
    }
    function load(i, autoPlay) {
      idx = i;
      let t = tracks[i];
      a.src = t.url;
      a.load();
      activate(i);
      if (title) { title.textContent = t.title || ('媒体 ' + (i + 1)); }
      if (cover) {
        if (t.cover) { cover.src = t.cover; cover.style.display = ''; }
        else { cover.style.display = 'none'; }
      }
      if (cur) { cur.textContent = '0:00'; }
      if (dur) { dur.textContent = '0:00'; }
      if (fill) { fill.style.width = '0%'; }
      if (dot) { dot.style.left = '0%'; }
      if (autoPlay) { let p = a.play(); if (p && p.catch) { p.catch(function () {}); } }
    }
    function play() { load(idx, false); let p = a.play(); if (p && p.catch) { p.catch(function () {}); } }
    function next(auto) {
      let n = idx + 1;
      if (mode === 2) { n = Math.floor(Math.random() * tracks.length); }
      if (n >= tracks.length) { n = 0; }
      load(n, auto);
    }
    if (btnPlay) {
      btnPlay.onclick = function () {
        if (a.paused) { if (!a.src) { load(idx, true); } else { let p = a.play(); if (p && p.catch) { p.catch(function () {}); } } }
        else { a.pause(); }
      };
    }
    if (btnPrev) { btnPrev.onclick = function () { load(idx - 1 < 0 ? tracks.length - 1 : idx - 1, true); }; }
    if (btnNext) { btnNext.onclick = function () { next(true); }; }
    if (btnMode) {
      btnMode.onclick = function () { mode = (mode + 1) % 3; btnMode.textContent = modeNames[mode]; };
    }
    if (vol) { vol.oninput = function () { a.volume = parseFloat(vol.value); }; }
    if (bar) {
      bar.onclick = function (e) {
        if (!a.duration) { return; }
        let r = bar.getBoundingClientRect();
        let p = Math.max(0, Math.min(1, (e.clientX - r.left) / r.width));
        a.currentTime = p * a.duration;
      };
    }
    a.addEventListener('play', function () { paintPlay(true); if (root.classList) { root.classList.add('playing'); } });
    a.addEventListener('pause', function () { paintPlay(false); if (root.classList) { root.classList.remove('playing'); } });
    a.addEventListener('timeupdate', function () {
      let d = a.duration || 0, p = d ? (a.currentTime / d) : 0;
      if (cur) { cur.textContent = fmt(a.currentTime); }
      if (dur) { dur.textContent = fmt(d); }
      if (fill) { fill.style.width = (p * 100) + '%'; }
      if (dot) { dot.style.left = (p * 100) + '%'; }
    });
    a.addEventListener('ended', function () {
      if (mode === 1) { a.currentTime = 0; let p = a.play(); if (p && p.catch) { p.catch(function () {}); } return; }
      next(true);
    });
    a.addEventListener('error', function () {
      if (title) { title.textContent = '播放链接已失效，请刷新页面重试'; }
      paintPlay(false);
    });
    qa(root, '.zbm-playlist li').forEach(function (li) {
      li.onclick = function () { load(parseInt(li.getAttribute('data-index'), 10) || 0, true); };
    });
    if (c.contextmenu) { root.addEventListener('contextmenu', function (e) { e.preventDefault(); }); }
    load(0, false);
    paintPlay(false);
    if (c.autoplay) { let p = a.play(); if (p && p.catch) { p.catch(function () {}); } }
  }

  function init() {
    let nodes = document.querySelectorAll('.zbmedia[data-zbmedia]');
    Array.prototype.forEach.call(nodes, function (root) {
      let c = cfg(root);
      if (!c || !c.tracks || !c.tracks.length) { return; }
      try {
        if (root.getAttribute('data-zbmedia') === 'audio') { initAudio(root, c); }
        else { initVideo(root, c); }
      } catch (e) {
        showMask(root, '播放器初始化失败，请刷新页面');
      }
    });
  }
  if (document.readyState !== 'loading') { init(); }
  else { document.addEventListener('DOMContentLoaded', init); }
})();
