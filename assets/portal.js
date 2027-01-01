/* GOLDEN portal — shared behaviour. No dependencies.               GAS-CP-R4-003 */
(function () {
  'use strict';

  /* R97-334: light / dark switch without loading the page again — what is typed in a form and the place on the page stay.
     Without this script, or when the request fails, the form posts as before and comes back to the same address. */
  document.querySelectorAll('form[data-theme-form]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.fetch || !window.FormData) return;
      ev.preventDefault();
      var inp = f.querySelector('input[name="theme"]'), btn = f.querySelector('button'), next = inp.value === 'dark' ? 'dark' : 'light', back = next === 'dark' ? 'light' : 'dark';
      var paint = function (cur) {
        document.documentElement.setAttribute('data-theme', cur);
        var other = cur === 'dark' ? 'light' : 'dark', lbl = f.getAttribute('data-t-' + other) || '';
        inp.value = other; btn.textContent = cur === 'dark' ? '\u2600' : '\u263E'; btn.title = lbl; btn.setAttribute('aria-label', lbl);
      };
      var data = new FormData(f);   /* before the switch: paint() turns the field to the other theme */
      paint(next);
      fetch(f.getAttribute('action'), { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
        .then(function (r) { if (r.status !== 204) throw new Error(r.status); })
        .catch(function () { paint(back); });
    });
  });

  /* mobile nav */
  var t = document.getElementById('navtoggle');
  if (t) {
    t.addEventListener('click', function () {
      document.body.classList.toggle('nav-open');
      t.setAttribute('aria-expanded', document.body.classList.contains('nav-open') ? 'true' : 'false');
    });
    var s = document.querySelector('.scrim');
    if (s) s.addEventListener('click', function () { document.body.classList.remove('nav-open'); });
  }

  /* data-lock: one submit only — buttons disable, the clicked one shows the
     busy text (data-busy), so a slow server never produces duplicates */
  document.querySelectorAll('form[data-lock]').forEach(function (f) {
    var clicked = null;
    f.addEventListener('click', function (e) {
      var b = e.target.closest('button[type=submit], input[type=submit]');
      if (b) clicked = b;
    });
    f.addEventListener('submit', function (e) {
      if (f.dataset.confirm !== undefined && !f.__confirmed) return;   // the dialog decides first
      if (f.__locked) { e.preventDefault(); return; }
      f.__locked = true;
      var busy = f.dataset.busy || '';
      var btns = f.querySelectorAll('button[type=submit], input[type=submit]');
      // a named submit button must still reach the server: clone its value
      if (clicked && clicked.name) {
        var h = document.createElement('input'); h.type = 'hidden'; h.name = clicked.name; h.value = clicked.value; f.appendChild(h);
      }
      setTimeout(function () {
        btns.forEach(function (b) {
          b.disabled = true; b.setAttribute('aria-busy', 'true');
          if (b === clicked && busy && b.tagName === 'BUTTON') b.textContent = busy;
        });
      }, 0);
      setTimeout(function () { f.__locked = false; btns.forEach(function (b) { b.disabled = false; }); }, 30000);
    });
  });

  /* data-confirm: a styled confirmation dialog in the house colours,
     replacing the browser's plain confirm(). Attributes on the form:
       data-confirm="message"  data-confirm-title="…"  data-confirm-ok="Delete"
       data-confirm-danger (red confirm button) */
  var dlg = null;
  function getDialog() {
    if (dlg) return dlg;
    dlg = document.createElement('dialog');
    dlg.className = 'gas-confirm';
    dlg.innerHTML = '<form method="dialog"><h2></h2><p></p><div class="gas-confirm-actions">'
      + '<button type="button" class="btn btn--ghost" value="cancel"></button>'
      + '<button type="button" class="btn" value="ok"></button></div></form>';
    document.body.appendChild(dlg);
    return dlg;
  }
  /* the same dialog for scripts: gasConfirm({title, message, ok, cancel, danger}, onOk) */
  window.gasConfirm = function (o, onOk) {
    if (typeof HTMLDialogElement !== 'function') { if (window.confirm(o.message)) onOk(); return; }
    var d = getDialog();
    d.querySelector('h2').textContent = o.title || 'Please confirm';
    d.querySelector('p').textContent = (o.message || '').replace(/\\n/g, '\n');
    var ok = d.querySelector('button[value=ok]'), cancel = d.querySelector('button[value=cancel]');
    ok.textContent = o.ok || 'OK'; cancel.textContent = o.cancel || 'Cancel';
    ok.className = 'btn' + (o.danger ? ' btn--danger' : '');
    ok.onclick = function () { d.close(); onOk(); };
    cancel.onclick = function () { d.close(); };
    d.showModal(); cancel.focus();
  };
  /* a submit button with its own data-confirm (several buttons, several questions) */
  document.querySelectorAll('button[type=submit][data-confirm]').forEach(function (b) {
    b.addEventListener('click', function (e) {
      var f = b.form; if (!f || f.__confirmed) return;
      e.preventDefault();
      if (typeof HTMLDialogElement !== 'function') { if (window.confirm(b.dataset.confirm)) { f.__confirmed = true; f.requestSubmit ? f.requestSubmit(b) : f.submit(); } return; }
      var d = getDialog();
      d.querySelector('h2').textContent = b.dataset.confirmTitle || 'Please confirm';
      d.querySelector('p').textContent = b.dataset.confirm.replace(/\\n/g, '\n');
      var ok = d.querySelector('button[value=ok]'), cancel = d.querySelector('button[value=cancel]');
      ok.textContent = b.dataset.confirmOk || 'OK'; cancel.textContent = b.dataset.confirmCancel || 'Cancel';
      ok.className = 'btn' + (b.hasAttribute('data-confirm-danger') ? ' btn--danger' : '');
      ok.onclick = function () { d.close(); f.__confirmed = true; f.requestSubmit ? f.requestSubmit(b) : f.submit(); };
      cancel.onclick = function () { d.close(); };
      d.showModal(); cancel.focus();
    });
  });

  /* language drop-down: switch on change (the form's no-script button is hidden with JS) */
  document.querySelectorAll('.js-langsel').forEach(function (sel) { sel.addEventListener('change', function () { sel.form.submit(); }); });

  /* comment threads: "Reply" fills parent_id and shows whom you answer; "Cancel" clears */
  document.querySelectorAll('.js-reply').forEach(function (b) {
    b.addEventListener('click', function () {
      var pid = document.getElementById('parent_id'), box = document.getElementById('reply-to'); if (!pid || !box) return;
      pid.value = b.dataset.reply; box.querySelector('b').textContent = b.dataset.author || ''; box.hidden = false;
      var vis = pid.form.querySelector('#cm-vis'), msg = b.closest('.msg'); if (vis && msg) vis.value = msg.classList.contains('internal') ? 'internal' : 'external';   // R93-007: a reply follows the visibility of the message it answers
      var ta = pid.form.querySelector('textarea'); if (ta) { ta.focus(); ta.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
    });
  });
  document.querySelectorAll('.js-reply-cancel').forEach(function (b) {
    b.addEventListener('click', function () { var pid = document.getElementById('parent_id'), box = document.getElementById('reply-to'); if (pid) pid.value = ''; if (box) box.hidden = true; });
  });

  /* signature pad: <div data-sigpad="field"> + hidden input[name=field]; draws with
     mouse, pen or finger and stores a PNG data URL on submit */
  document.querySelectorAll('[data-sigpad]').forEach(function (box) {
    var name = box.dataset.sigpad, form = box.closest('form'), input = form ? form.querySelector('input[name="' + name + '"]') : null;
    var c = document.createElement('canvas'); c.width = 600; c.height = 180; c.className = 'sigpad';
    var clear = document.createElement('button'); clear.type = 'button'; clear.className = 'btn btn--ghost btn--sm'; clear.textContent = box.dataset.clear || 'Clear';
    box.appendChild(c); box.appendChild(clear);
    var ctx = c.getContext('2d'), drawing = false, drawn = false, last = null;
    ctx.lineWidth = 2.6; ctx.lineCap = 'round'; ctx.lineJoin = 'round'; ctx.strokeStyle = '#14285A';
    function pos(e) { var r = c.getBoundingClientRect(), t = e.touches ? e.touches[0] : e; return { x: (t.clientX - r.left) * c.width / r.width, y: (t.clientY - r.top) * c.height / r.height }; }
    function start(e) { drawing = true; last = pos(e); e.preventDefault(); }
    function move(e) { if (!drawing) return; var p = pos(e); ctx.beginPath(); ctx.moveTo(last.x, last.y); ctx.lineTo(p.x, p.y); ctx.stroke(); last = p; drawn = true; e.preventDefault(); }
    function end() { drawing = false; }
    c.addEventListener('mousedown', start); c.addEventListener('mousemove', move); window.addEventListener('mouseup', end);
    c.addEventListener('touchstart', start, { passive: false }); c.addEventListener('touchmove', move, { passive: false }); c.addEventListener('touchend', end);
    clear.addEventListener('click', function () { ctx.clearRect(0, 0, c.width, c.height); drawn = false; if (input) input.value = ''; });
    if (form) form.addEventListener('submit', function () { if (input) input.value = drawn ? c.toDataURL('image/png') : ''; });
  });

  /* R97-223: data-confirm-sum="recv[" — the question shows what is about to be booked: {n} = fields of that name with a quantity, {q} = their total */
  function confirmText(f) {
    var m = f.dataset.confirm || '', pre = f.dataset.confirmSum; if (!pre) return m;
    var n = 0, q = 0; f.querySelectorAll('input[name^="' + pre.replace(/["\\]/g, '') + '"]').forEach(function (i) { var v = parseFloat(String(i.value).replace(',', '.')); if (v > 0) { n++; q += v; } });
    return m.replace('{n}', n).replace('{q}', Math.round(q * 1000) / 1000);
  }
  /* R97-228: a form sent in the background as the page opens (data-bg-post: a long job whose answer nobody waits for) and a page that reloads itself (data-reload-in="seconds") */
  document.querySelectorAll('form[data-bg-post]').forEach(function (f) { try { fetch(f.getAttribute('action') || location.href, { method: 'POST', body: new FormData(f), credentials: 'same-origin' }).catch(function () {}); } catch (e) {} });
  document.querySelectorAll('[data-reload-in]').forEach(function (el) { var s = parseInt(el.getAttribute('data-reload-in'), 10) || 6; setTimeout(function () { location.reload(); }, s * 1000); });
  /* buttons that fill or clear the quantity fields of their form: data-fill-open (value from each field's data-open) / data-fill-clear */
  document.querySelectorAll('button[data-fill-open], button[data-fill-clear]').forEach(function (b) {
    b.addEventListener('click', function () { var f = b.form; if (!f) return; var open = b.hasAttribute('data-fill-open');
      f.querySelectorAll('input[data-open]').forEach(function (i) { i.value = open && parseFloat(i.dataset.open) > 0 ? i.dataset.open : ''; i.dispatchEvent(new Event('input', { bubbles: true })); }); });
  });
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      if (f.__confirmed) return;
      e.preventDefault();
      if (typeof HTMLDialogElement !== 'function') {            // very old browsers
        if (window.confirm(confirmText(f))) { f.__confirmed = true; f.requestSubmit ? f.requestSubmit() : f.submit(); }
        return;
      }
      var d = getDialog();
      d.querySelector('h2').textContent = f.dataset.confirmTitle || 'Please confirm';
      d.querySelector('p').textContent = confirmText(f).replace(/\\n/g, '\n');
      var ok = d.querySelector('button[value=ok]'), cancel = d.querySelector('button[value=cancel]');
      ok.textContent = f.dataset.confirmOk || 'OK';
      cancel.textContent = f.dataset.confirmCancel || 'Cancel';
      ok.className = 'btn' + (f.hasAttribute('data-confirm-danger') ? ' btn--danger' : '');
      ok.onclick = function () { d.close(); f.__confirmed = true; f.requestSubmit ? f.requestSubmit() : f.submit(); };
      cancel.onclick = function () { d.close(); };
      d.showModal();
      cancel.focus();
    });
  });
})();

/* R15: grouped menu — fold state per group and the compact (icon) rail are remembered per browser */
(function () {
  'use strict';
  var KEY = 'gas.rail';
  var st = {}; try { st = JSON.parse(localStorage.getItem(KEY) || '{}') || {}; } catch (e) { st = {}; }
  var save = function () { try { localStorage.setItem(KEY, JSON.stringify(st)); } catch (e) {} };
  document.querySelectorAll('.rail-group').forEach(function (g) {
    var k = g.dataset.group, here = g.nextElementSibling && g.nextElementSibling.querySelector('.rail-link.is-here');
    if (st['g_' + k] !== undefined && !here) g.classList.toggle('is-folded', !!st['g_' + k]);
    g.setAttribute('aria-expanded', g.classList.contains('is-folded') ? 'false' : 'true');
    g.addEventListener('click', function () { g.classList.toggle('is-folded'); st['g_' + k] = g.classList.contains('is-folded'); g.setAttribute('aria-expanded', st['g_' + k] ? 'false' : 'true'); save(); });
  });
  var c = document.getElementById('railcollapse');
  if (c) {
    var H = document.documentElement; if (st.compact) H.classList.add('rail-compact');
    c.addEventListener('click', function () { st.compact = !H.classList.contains('rail-compact'); H.classList.toggle('rail-compact', st.compact); save(); });
  }
})();

/* ---- R21-003 world clock strip: 24 h per zone, ticking every second, day offset vs the home zone ---- */
(function () {
  var strip = document.querySelector('.clockstrip'); if (!strip || !window.Intl) return;
  var home = strip.getAttribute('data-home') || 'UTC';
  var fmt = {}, dfmt = {}, wk = {};
  function tf(tz) { return fmt[tz] || (fmt[tz] = new Intl.DateTimeFormat('en-GB', { timeZone: tz, hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false })); }
  function df(tz) { return dfmt[tz] || (dfmt[tz] = new Intl.DateTimeFormat('en-GB', { timeZone: tz, year: 'numeric', month: '2-digit', day: '2-digit' })); }
  function wf(tz) { return wk[tz] || (wk[tz] = new Intl.DateTimeFormat('en-GB', { timeZone: tz, weekday: 'short', day: 'numeric', month: 'short', year: 'numeric' })); }
  function dayNum(tz, now) { var p = df(tz).formatToParts(now), o = {}; p.forEach(function (x) { o[x.type] = x.value; }); return Date.UTC(+o.year, +o.month - 1, +o.day) / 86400000; }
  function isoWeek(tz, now) { var p = df(tz).formatToParts(now), o = {}; p.forEach(function (x) { o[x.type] = x.value; }); var d = new Date(Date.UTC(+o.year, +o.month - 1, +o.day)); var dn = d.getUTCDay() || 7; d.setUTCDate(d.getUTCDate() + 4 - dn); var y0 = new Date(Date.UTC(d.getUTCFullYear(), 0, 1)); return Math.ceil(((d - y0) / 86400000 + 1) / 7); }
  var items = [].slice.call(strip.querySelectorAll('.clk')), dateEl = strip.querySelector('.clk-date');
  function tick() {
    var now = new Date(), hd = dayNum(home, now);
    items.forEach(function (el) {
      var tz = el.getAttribute('data-tz'); try {
        el.querySelector('.t').textContent = tf(tz).format(now).replace(/^24/, '00');
        var diff = dayNum(tz, now) - hd; el.querySelector('.d').textContent = diff ? (diff > 0 ? '+1d' : '\u22121d') : '';
      } catch (e) { el.querySelector('.t').textContent = '--:--'; }
    });
    if (dateEl) { try { dateEl.textContent = wf(home).format(now) + ' \u00b7 W' + String(isoWeek(home, now)).padStart(2, '0'); } catch (e) {} }
  }
  tick(); setInterval(tick, 1000);
})();


/* ---- R22-003 sunrise / sunset and today's weather per zone: badge on the home zone, pop-over on click (Open-Meteo, no key, cached 30 min) ---- */
(function () {
  var strip = document.querySelector('.clockstrip'), pop = document.getElementById('clkpop'); if (!strip || !pop || !window.fetch) return;
  var L = {}; try { L = JSON.parse(strip.getAttribute('data-wx') || '{}'); } catch (e) {}
  var ICON = { 0: '☀️', 1: '🌤', 2: '⛅', 3: '☁️', 45: '🌫', 48: '🌫', 51: '🌦', 53: '🌦', 55: '🌦', 56: '🌦', 57: '🌦', 61: '🌧', 63: '🌧', 65: '🌧', 66: '🌧', 67: '🌧', 71: '🌨', 73: '🌨', 75: '🌨', 77: '🌨', 80: '🌦', 81: '🌧', 82: '🌧', 85: '🌨', 86: '🌨', 95: '⛈', 96: '⛈', 99: '⛈' };
  function label(c) { if (c === 0) return L.clear; if (c <= 2) return L.partly; if (c === 3) return L.cloudy; if (c < 50) return L.fog; if (c < 60) return L.drizzle; if (c < 70) return L.rain; if (c < 80) return L.snow; if (c < 85) return L.showers; if (c < 90) return L.snow; return L.storm; }
  function icon(c, night) { if (night && c <= 2) return c === 0 ? '🌙' : '☁️'; return ICON[c] || '☁️'; }
  function hm(s) { return s ? s.slice(11, 16) : '--:--'; }
  function dur(a, b) { var m = Math.round((new Date(b) - new Date(a)) / 60000); return Math.floor(m / 60) + ' h ' + String(m % 60).padStart(2, '0'); }
  function dirTxt(d) { return ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'][Math.round(d / 45) % 8]; }
  function load(el) {
    var tz = el.getAttribute('data-tz'), key = 'gas.wx.' + tz, now = Date.now(), c = null;
    try { c = JSON.parse(localStorage.getItem(key) || 'null'); } catch (e) {}
    if (c && c.at && now - c.at < 30 * 60000 && c.d) return Promise.resolve(c.d);
    var u = 'https://api.open-meteo.com/v1/forecast?latitude=' + el.getAttribute('data-lat') + '&longitude=' + el.getAttribute('data-lon') + '&timezone=' + encodeURIComponent(tz)
          + '&current=temperature_2m,weather_code,wind_speed_10m,wind_direction_10m,is_day&hourly=temperature_2m,weather_code,is_day&daily=temperature_2m_max,temperature_2m_min,precipitation_probability_max,sunrise,sunset&forecast_days=1';
    return fetch(u).then(function (r) { if (!r.ok) throw new Error(r.status); return r.json(); }).then(function (d) { try { localStorage.setItem(key, JSON.stringify({ at: now, d: d })); } catch (e) {} return d; });
  }
  function badge(el, d) { var w = el.querySelector('.w'); if (!w) return; w.textContent = icon(d.current.weather_code, !d.current.is_day) + ' ' + Math.round(d.current.temperature_2m) + '°'; w.hidden = false; }
  function render(el, d) {
    var cu = d.current, da = d.daily, hr = d.hourly, city = el.getAttribute('data-city'), tz = el.getAttribute('data-tz');
    var date = ''; try { date = new Intl.DateTimeFormat(document.documentElement.lang || 'en', { timeZone: tz, weekday: 'long', day: 'numeric', month: 'short', year: 'numeric' }).format(new Date()); } catch (e) {}
    var h = '<div class="cp-h"><b>' + city + '</b> · ' + date + '<button type="button" class="cp-x" aria-label="' + L.close + '">×</button></div>';
    h += '<div class="cp-r"><span>' + L.sunrise + ' / ' + L.sunset + '</span><b>☀️↑ ' + hm(da.sunrise[0]) + ' → ☀️↓ ' + hm(da.sunset[0]) + ' · ' + L.daylight + ' ' + dur(da.sunrise[0], da.sunset[0]) + '</b></div>';
    h += '<div class="cp-r"><span>' + L.now + '</span><b>' + icon(cu.weather_code, !cu.is_day) + ' ' + label(cu.weather_code) + ' · ' + Math.round(cu.temperature_2m) + '°C</b></div>';
    h += '<div class="cp-r"><span>' + L.today + '</span><b>' + Math.round(da.temperature_2m_min[0]) + '° → ' + Math.round(da.temperature_2m_max[0]) + '° · ' + L.rain_p + ' ' + (da.precipitation_probability_max[0] == null ? '–' : da.precipitation_probability_max[0] + '%') + ' · ' + L.wind + ' ' + Math.round(cu.wind_speed_10m) + ' km/h ' + dirTxt(cu.wind_direction_10m) + '</b></div>';
    h += '<div class="cp-hrs">';
    for (var i = 6; i <= 21; i += 3) if (hr.time[i]) h += '<div><span>' + hr.time[i].slice(11, 16) + '</span><em>' + icon(hr.weather_code[i], !hr.is_day[i]) + '</em><b>' + Math.round(hr.temperature_2m[i]) + '°</b></div>';
    h += '</div><div class="cp-src">' + L.source + '</div>';
    pop.innerHTML = h;
  }
  function place(el) { var r = el.getBoundingClientRect(), s = strip.getBoundingClientRect(); pop.style.top = (s.bottom + 6) + 'px'; pop.style.left = Math.max(8, Math.min(r.left, window.innerWidth - pop.offsetWidth - 8)) + 'px'; }
  var openFor = null;
  function close() { pop.hidden = true; openFor = null; strip.querySelectorAll('.clk.is-open').forEach(function (x) { x.classList.remove('is-open'); }); }
  function open(el) {
    if (openFor === el) return close();
    close(); openFor = el; el.classList.add('is-open');
    pop.innerHTML = '<div class="cp-h"><b>' + el.getAttribute('data-city') + '</b><button type="button" class="cp-x" aria-label="' + L.close + '">×</button></div><div class="cp-src">' + L.loading + '</div>';
    pop.hidden = false; place(el);
    load(el).then(function (d) { if (openFor !== el) return; render(el, d); badge(el, d); place(el); }).catch(function () { if (openFor === el) pop.innerHTML = '<div class="cp-h"><b>' + el.getAttribute('data-city') + '</b><button type="button" class="cp-x">×</button></div><div class="cp-src">' + L.error + '</div>'; });
  }
  strip.querySelectorAll('.clk[data-lat]').forEach(function (el) { el.addEventListener('click', function (e) { e.preventDefault(); open(el); }); });
  pop.addEventListener('click', function (e) { if (e.target.closest('.cp-x')) close(); });
  document.addEventListener('click', function (e) { if (!pop.hidden && !pop.contains(e.target) && !e.target.closest('.clk[data-lat]')) close(); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
  window.addEventListener('resize', function () { if (openFor) place(openFor); });
  var home = strip.querySelector('.clk.is-home[data-lat]');
  if (home) { load(home).then(function (d) { badge(home, d); }).catch(function () {}); setInterval(function () { load(home).then(function (d) { badge(home, d); }).catch(function () {}); }, 30 * 60000); }
})();

/* ---- Presence heartbeat: a signed-in portal page reports every two minutes, so "online" means signed in and
        connected (page open); it stops when the server answers 401 (signed out / idle time-out).   GAS-CP-R24-002 */
(function () {
  if (!document.querySelector('.who')) return;                       // not signed in
  var stop = false;
  /* R97-119: when the server says the session is over (idle time-out, sign-out elsewhere), the page leaves the screen for the
     sign-in page instead of staying readable until the next click. */
  function gone() { if (stop) return; stop = true; location.replace('index.php?p=login'); }
  function beat(force) {
    if (stop || !force && document.hidden && Math.random() < 0.5) return;   // hidden tabs still beat, half as often
    fetch('index.php?p=ping', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { if (r.status === 401) gone(); }).catch(function () {});
  }
  setInterval(function () { beat(false); }, 120000);                  // R69-002: every 2 min (presence window 5 min)
  var idle = parseInt(document.body.getAttribute('data-idle') || '0', 10);
  if (idle > 0) setTimeout(function () { beat(true); }, (idle + 5) * 1000);   // asked once, right when the idle time of this page runs out
  document.addEventListener('visibilitychange', function () { if (!document.hidden) beat(true); });   // and when the tab is looked at again
})();

/* ---- R49-001: sign out when the browser is closed. Every signed-in tab refreshes a window marker in localStorage every
        10 s. A page that loads with no fresh marker (browser closed and reopened, tabs restored, URL typed hours later)
        asks the server to drop the session; a new tab opened while another one is live inherits the marker. */
(function () {
  var b = document.body, key = b.getAttribute('data-wchk'); if (!key) return;
  var LS = 'gascp_w', now = function () { return Date.now(); }, ok = true;
  function read() { try { return JSON.parse(localStorage.getItem(LS) || 'null'); } catch (e) { return null; } }
  function write() { if (!ok) return; try { localStorage.setItem(LS, JSON.stringify({ k: key, t: now() })); } catch (e) {} }
  var m = read();
  if (b.getAttribute('data-wnew') === '1') { b.classList.add('w-ok'); write(); }
  else if (!m || m.k !== key || now() - m.t > 45000) {
    ok = false; try { localStorage.removeItem(LS); } catch (e) {}
    fetch('index.php?p=relock', { method: 'POST', credentials: 'same-origin', cache: 'no-store' }).catch(function () {}).then(function () { location.replace('index.php?p=login'); });
    return;
  }
  b.classList.add('w-ok');                                             // R97-013: the page is shown only once the window check has passed
  write(); setInterval(write, 10000);
  ['focus', 'pageshow', 'visibilitychange'].forEach(function (ev) { window.addEventListener(ev, write); });
})();

/* R29-006 — every table with a header sorts on click (ascending → descending), unless it is sorted by the server (data-sorted)
   or marked data-nosort. Numbers, dates (dd Mon yyyy, yyyy-mm-dd, dd/mm/yyyy) and text are recognised; paged tables sort the page shown. */
(function () {
  var MON = { jan: 1, feb: 2, mar: 3, apr: 4, may: 5, jun: 6, jul: 7, aug: 8, sep: 9, oct: 10, nov: 11, dec: 12, ιαν: 1, φεβ: 2, μαρ: 3, απρ: 4, μαϊ: 5, μαι: 5, ιουν: 6, ιουλ: 7, αυγ: 8, σεπ: 9, οκτ: 10, νοε: 11, δεκ: 12 };
  function key(td) {
    var t = (td.getAttribute('data-sort') || td.textContent || '').trim(); if (t === '' || t === '—') return { n: null, s: '' };
    var m = t.match(/^(\d{4})-(\d{2})-(\d{2})/); if (m) return { n: +m[1] * 10000 + +m[2] * 100 + +m[3], s: t };
    m = t.match(/^(\d{1,2})[\/.](\d{1,2})[\/.](\d{4})/); if (m) return { n: +m[3] * 10000 + +m[2] * 100 + +m[1], s: t };
    m = t.match(/^(\d{1,2})\s+([A-Za-zΑ-Ωα-ωίϊΐόάέύϋΰήώ]{3})[A-Za-zα-ω]*\.?\s+(\d{4})/); if (m && MON[m[2].toLowerCase()]) return { n: +m[3] * 10000 + MON[m[2].toLowerCase()] * 100 + +m[1], s: t };
    m = t.replace(/\s/g, '').replace(/\.(?=\d{3}(\D|$))/g, '').replace(',', '.').match(/^-?\d+(\.\d+)?/); if (m && /^-?[\d.,\s]+(\s*(%|d|h|€|EUR|MB|KB))?$/.test(t)) return { n: parseFloat(m[0]), s: t };
    return { n: null, s: t.toLowerCase() };
  }
  function sortTable(table, idx, dir) {
    var tbody = table.tBodies[0]; if (!tbody) return;
    var all = Array.prototype.slice.call(tbody.rows).filter(function (r) { return !r.classList.contains('pager-row'); });
    var rows = all.filter(function (r) { return !r.classList.contains('vg-h'); });
    if (rows.some(function (r) { return r.cells.length <= idx || Array.prototype.some.call(r.cells, function (c) { return c.rowSpan > 1 || c.colSpan > 1; }); })) return;
    rows.forEach(function (r, i) { r._k = key(r.cells[idx]); r._i = i; });
    function cmp(a, b) { var x = a._k, y = b._k, c;
      if (x.n !== null && y.n !== null) c = x.n - y.n; else if (x.n !== null) c = -1; else if (y.n !== null) c = 1; else c = x.s.localeCompare(y.s, undefined, { numeric: true, sensitivity: 'base' });
      if (c === 0) c = a._i - b._i; return dir === 'desc' ? -c : c; }
    if (rows.length === all.length) { rows.sort(cmp); rows.forEach(function (r) { tbody.appendChild(r); }); return; }
    /* R97-074 — table grouped by vessel: the rows are sorted inside each group and the groups follow their first row, so the group headers stay with their rows */
    var groups = [], cur = null;
    all.forEach(function (r) { if (r.classList.contains('vg-h')) { cur = { h: r, rows: [] }; groups.push(cur); } else { if (!cur) { cur = { h: null, rows: [] }; groups.push(cur); } cur.rows.push(r); } });
    groups.forEach(function (g, i) { g.rows.sort(cmp); g._i = i; });
    groups.sort(function (a, b) { if (!a.rows.length || !b.rows.length) return (a.rows.length ? -1 : 0) - (b.rows.length ? -1 : 0) || a._i - b._i; return cmp(a.rows[0], b.rows[0]); });
    groups.forEach(function (g) { if (g.h) tbody.appendChild(g.h); g.rows.forEach(function (r) { tbody.appendChild(r); }); });
  }
  document.querySelectorAll('table').forEach(function (table) {
    if (table.hasAttribute('data-sorted') || table.hasAttribute('data-nosort') || !table.tHead || !table.tBodies[0] || table.tBodies[0].rows.length < 2) return;
    var ths = table.tHead.rows[table.tHead.rows.length - 1].cells;
    Array.prototype.forEach.call(ths, function (th, idx) {
      if (!th.textContent.trim() || th.querySelector('input,select,a')) return;
      th.classList.add('th-sort'); th.tabIndex = 0; th.setAttribute('role', 'button');
      var ind = document.createElement('span'); ind.className = 'sort-ind'; ind.textContent = ' ⇅'; th.appendChild(ind);
      function go() { var dir = th.getAttribute('data-dir') === 'asc' ? 'desc' : 'asc';
        Array.prototype.forEach.call(ths, function (o) { o.removeAttribute('data-dir'); o.classList.remove('is-on'); var s = o.querySelector('.sort-ind'); if (s) s.textContent = ' ⇅'; });
        th.setAttribute('data-dir', dir); th.classList.add('is-on'); ind.textContent = dir === 'asc' ? ' ▲' : ' ▼'; sortTable(table, idx, dir); }
      th.addEventListener('click', go); th.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); go(); } });
    });
  });
})();

/* R29-008 — remembered list filters: when the server restored the previous selection, say so next to "Clear". */
(function () {
  if (!document.body || document.body.getAttribute('data-flt') !== '1') return;
  var bars = document.querySelectorAll('.fltbar');
  var txt = (document.documentElement.getAttribute('data-flt-restored') || 'Showing your previous selection');
  for (var i = 0; i < bars.length; i++) {
    var host = bars[i].querySelector('.fltbar-actions');
    if (!host) { var clr = bars[i].querySelector('a.btn--ghost[href*="reset=1"]'); host = clr ? clr.parentNode : null; }
    if (!host) continue;
    var s = document.createElement('span'); s.className = 'flt-restored'; s.textContent = txt; host.appendChild(s);
    var clr2 = bars[i].querySelector('a.btn--ghost[href*="reset=1"]');
    var b = document.createElement('div'); b.className = 'flt-banner'; b.setAttribute('role', 'status');
    b.innerHTML = '<span>↺ ' + txt.replace(/</g, '&lt;') + ' — ' + (document.documentElement.getAttribute('data-flt-hidden') || 'items outside these filters are not shown') + '</span>';
    if (clr2) { var a = document.createElement('a'); a.className = 'btn btn--sm'; a.href = clr2.getAttribute('href'); a.textContent = clr2.textContent; b.appendChild(a); }
    bars[i].parentNode.insertBefore(b, bars[i]);
  }
})();

/* R30-007 — searchable drop-downs: every <select> with more than 8 entries (or marked data-search) gets a type-to-filter list.
   The native select stays in the form (value, name, change events, validation); a button shows the choice and opens the panel. */
(function () {
  var MIN = 8, open = null, txt = document.documentElement.getAttribute('data-ss-search') || 'Type to search…', none = document.documentElement.getAttribute('data-ss-none') || 'No match';
  function optLabel(o) { return (o.textContent || '').replace(/\s+/g, ' ').trim(); }
  function enhance(sel) {
    if (sel.multiple || sel.dataset.ss || sel.hasAttribute('data-nosearch') || sel.closest('.pager, .pager-per, table.fsr-lines, table.acct')) return;
    if (!sel.hasAttribute('data-search') && sel.querySelectorAll('option').length <= (sel.closest('.fltbar') ? 3 : MIN)) return;   /* R97-140: data-search = always type-to-filter; in a filter bar already from 4 entries */
    sel.dataset.ss = '1'; sel.classList.add('ss-native'); sel.tabIndex = -1;
    var btn = document.createElement('button'); btn.type = 'button'; btn.className = 'ss-btn'; btn.setAttribute('aria-haspopup', 'listbox');
    if (sel.style.minWidth) btn.style.minWidth = sel.style.minWidth; if (sel.style.width) btn.style.width = sel.style.width;
    var lab = document.createElement('span'); lab.className = 'ss-lab'; var car = document.createElement('span'); car.className = 'ss-car'; car.textContent = '▾';
    btn.appendChild(lab); btn.appendChild(car); sel.parentNode.insertBefore(btn, sel.nextSibling);
    function sync() { var o = sel.options[sel.selectedIndex]; lab.textContent = o ? optLabel(o) : ''; lab.classList.toggle('is-empty', !o || o.value === ''); btn.disabled = sel.disabled; btn.classList.toggle('is-invalid', false); }
    sync();
    new MutationObserver(function () { sync(); if (open && open.sel === sel) render(''); }).observe(sel, { childList: true, subtree: true, attributes: true, attributeFilter: ['disabled', 'hidden'] });
    sel.addEventListener('change', sync); sel.addEventListener('focus', function () { btn.focus(); });
    sel.addEventListener('invalid', function (e) { e.preventDefault(); btn.classList.add('is-invalid'); setTimeout(function () { btn.focus(); if (!open) show(); }, 0); });
    btn.addEventListener('click', function () { if (open && open.sel === sel) close(); else show(); });
    btn.addEventListener('keydown', function (e) { if (e.key === 'ArrowDown' || e.key === 'Enter' || e.key === ' ') { e.preventDefault(); show(); } else if (e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey) { show(); open.inp.value = e.key; render(e.key); e.preventDefault(); } });
    var panel, inp, list, items = [], cur = -1;
    function show() {
      close();
      panel = document.createElement('div'); panel.className = 'ss-panel'; panel.setAttribute('role', 'listbox');
      var sw = document.createElement('div'); sw.className = 'ss-search'; inp = document.createElement('input'); inp.type = 'text'; inp.placeholder = txt; inp.setAttribute('aria-label', txt); sw.appendChild(inp); panel.appendChild(sw);
      list = document.createElement('div'); list.className = 'ss-list'; panel.appendChild(list);
      document.body.appendChild(panel); open = { sel: sel, panel: panel, btn: btn, inp: inp, place: place }; place(); render(''); inp.focus();
      inp.addEventListener('input', function () { render(inp.value); });
      inp.addEventListener('keydown', function (e) {
        if (e.key === 'ArrowDown') { e.preventDefault(); move(1); } else if (e.key === 'ArrowUp') { e.preventDefault(); move(-1); }
        else if (e.key === 'Enter') { e.preventDefault(); if (items[cur]) pick(items[cur]); } else if (e.key === 'Escape') { e.preventDefault(); close(); btn.focus(); }
        else if (e.key === 'Tab') { close(); }
      });
    }
    function place() { var r = btn.getBoundingClientRect(); var w = Math.max(r.width, 260); panel.style.left = Math.max(8, Math.min(r.left, window.innerWidth - w - 8)) + 'px'; panel.style.width = w + 'px'; var below = window.innerHeight - r.bottom; panel.style.maxHeight = Math.max(160, Math.min(360, (below > 220 ? below : r.top) - 12)) + 'px'; if (below > 220) { panel.style.top = (r.bottom + 4) + 'px'; panel.style.bottom = ''; } else { panel.style.bottom = (window.innerHeight - r.top + 4) + 'px'; panel.style.top = ''; } }
    function render(q) {
      list.innerHTML = ''; items = []; cur = -1; var k = q.trim().toLowerCase(); var n = 0; var lastG = null;
      Array.prototype.forEach.call(sel.options, function (o, i) {
        var l = optLabel(o), g = o.parentNode && o.parentNode.tagName === 'OPTGROUP' ? o.parentNode : null; if (o.hidden || (g && g.hidden)) return;   /* R97-032: an option of a hidden group is hidden too */ if (k && l.toLowerCase().indexOf(k) < 0) return; if (o.disabled && o.value === '') return;
        if (g && g !== lastG && !k) { var gh = document.createElement('div'); gh.className = 'ss-group'; gh.textContent = g.label || ''; list.appendChild(gh); } lastG = g;
        var d = document.createElement('div'); d.className = 'ss-item' + (o.selected ? ' is-sel' : '') + (o.value === '' ? ' is-empty' : ''); d.setAttribute('role', 'option'); d.dataset.i = i;
        if (k) { var p = l.toLowerCase().indexOf(k); d.appendChild(document.createTextNode(l.slice(0, p))); var m = document.createElement('mark'); m.textContent = l.slice(p, p + k.length); d.appendChild(m); d.appendChild(document.createTextNode(l.slice(p + k.length))); } else d.textContent = l;
        d.addEventListener('mousedown', function (e) { e.preventDefault(); pick(d); }); list.appendChild(d); items.push(d); n++;
        if (o.selected) cur = items.length - 1;
      });
      if (!n) { var e0 = document.createElement('div'); e0.className = 'ss-none'; e0.textContent = none; list.appendChild(e0); }
      if (cur < 0 && items.length) cur = k ? 0 : Math.max(0, items.findIndex(function (x) { return !x.classList.contains('is-empty'); }));
      hi();
    }
    function hi() { items.forEach(function (x, i) { x.classList.toggle('is-cur', i === cur); }); if (items[cur]) items[cur].scrollIntoView({ block: 'nearest' }); }
    function move(d) { if (!items.length) return; cur = (cur + d + items.length) % items.length; hi(); }
    function pick(d) { var i = +d.dataset.i; if (sel.selectedIndex !== i) { sel.selectedIndex = i; sel.dispatchEvent(new Event('change', { bubbles: true })); } sync(); close(); btn.focus(); }
    function close() { if (open && open.panel) { open.panel.remove(); } open = null; }
    sel._ssClose = close;
  }
  function closeOpen() { if (open) { open.panel.remove(); open = null; } }
  document.addEventListener('mousedown', function (e) { if (open && !open.panel.contains(e.target) && e.target !== open.btn && !open.btn.contains(e.target)) closeOpen(); });
  window.addEventListener('resize', closeOpen); window.addEventListener('scroll', function (e) { if (open && !(open.panel.contains(e.target))) open.place(); }, true);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && open) { var b = open.btn; closeOpen(); b.focus(); } });
  function scan(root) { (root.querySelectorAll ? root.querySelectorAll('select') : []).forEach(enhance); }
  scan(document);
  new MutationObserver(function (ms) { ms.forEach(function (m) { m.addedNodes.forEach(function (n) { if (n.nodeType === 1) { if (n.tagName === 'SELECT') enhance(n); else scan(n); } }); }); }).observe(document.body, { childList: true, subtree: true });
})();

/* ---- @mentions in notes and comments (R31-007): type @ in a textarea[data-mt] and pick a colleague ---- */
(function () {
  var raw = document.documentElement.getAttribute('data-mt-users'); if (!raw) return;
  var users; try { users = JSON.parse(raw); } catch (e) { return; }
  if (!users || !users.length) return;
  var hint = document.documentElement.getAttribute('data-mt-hint') || '';
  function enhance(ta) {
    if (ta.dataset.mtOn) return; ta.dataset.mtOn = '1';
    var box = document.createElement('div'); box.className = 'mt-panel'; box.hidden = true; document.body.appendChild(box);
    var items = [], sel = 0, start = -1;
    if (hint && !ta.placeholder) ta.placeholder = hint;
    ta.setAttribute('autocomplete', 'off');
    function close() { box.hidden = true; items = []; start = -1; }
    function place() {
      var r = ta.getBoundingClientRect();
      box.style.left = (r.left + window.scrollX) + 'px'; box.style.minWidth = Math.min(r.width, 360) + 'px';
      var h = box.offsetHeight || 160, below = r.bottom + 2 + h <= window.innerHeight || r.top - h - 2 < 0;
      box.style.top = (below ? r.bottom + window.scrollY + 2 : r.top + window.scrollY - h - 2) + 'px';
    }
    function pick(i) {
      var u = items[i]; if (!u) return;
      var v = ta.value, end = ta.selectionStart;
      ta.value = v.slice(0, start) + '@' + u.h + ' ' + v.slice(end);
      var pos = start + u.h.length + 2; ta.setSelectionRange(pos, pos); ta.focus(); close();
    }
    function render() {
      box.innerHTML = '';
      items.forEach(function (u, i) {
        var d = document.createElement('div'); d.className = 'mt-item' + (i === sel ? ' is-sel' : '');
        d.innerHTML = '<b>@' + u.h + '</b> <span>' + u.n.replace(/[&<>]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;'}[c]; }) + '</span>';
        d.addEventListener('mousedown', function (e) { e.preventDefault(); pick(i); });
        box.appendChild(d);
      });
      box.hidden = !items.length; if (!box.hidden) place();
    }
    function update() {
      var pos = ta.selectionStart, v = ta.value.slice(0, pos), m = /(^|[^\w@.])@([a-z0-9._-]*)$/i.exec(v);
      if (!m) { close(); return; }
      start = pos - m[2].length - 1; var q = m[2].toLowerCase();
      var a = [], c = [];
      users.forEach(function (u) { if (!q || u.h.indexOf(q) === 0) a.push(u); else if (u.n.toLowerCase().split(/\s+/).some(function (w) { return w.indexOf(q) === 0; })) c.push(u); });
      items = a.concat(c).slice(0, 8);
      sel = 0; render();
    }
    ta.addEventListener('input', update);
    ta.addEventListener('click', update);
    ta.addEventListener('blur', function () { setTimeout(close, 150); });
    ta.addEventListener('keydown', function (e) {
      if (box.hidden) return;
      if (e.key === 'ArrowDown') { sel = (sel + 1) % items.length; render(); e.preventDefault(); }
      else if (e.key === 'ArrowUp') { sel = (sel - 1 + items.length) % items.length; render(); e.preventDefault(); }
      else if (e.key === 'Enter' || e.key === 'Tab') { pick(sel); e.preventDefault(); }
      else if (e.key === 'Escape') { close(); e.preventDefault(); }
    });
    window.addEventListener('scroll', function () { if (!box.hidden) place(); }, true);
  }
  document.querySelectorAll('textarea[data-mt]').forEach(enhance);
  new MutationObserver(function () { document.querySelectorAll('textarea[data-mt]').forEach(enhance); }).observe(document.body, { childList: true, subtree: true });
})();

/* ---- E-mail card (R31-008): the "Mail app" button builds a mailto: from the form (no attachments) ---- */
(function () {
  document.addEventListener('click', function (e) {
    var b = e.target.closest('.js-em-mailto'); if (!b) return;
    var f = b.closest('form'); if (!f) return;
    var to = Array.prototype.map.call(f.querySelectorAll('input[name="to[]"]:checked'), function (i) { return i.value; });
    var more = (f.querySelector('[name="to_more"]') || {}).value || ''; more.split(/[\s,;]+/).forEach(function (a) { if (a && a.indexOf('@') > 0) to.push(a); });
    var cc = ((f.querySelector('[name="cc"]') || {}).value || '').trim();
    var q = [];
    if (cc) q.push('cc=' + encodeURIComponent(cc));
    q.push('subject=' + encodeURIComponent((f.querySelector('[name="subject"]') || {}).value || ''));
    q.push('body=' + encodeURIComponent((f.querySelector('[name="body"]') || {}).value || ''));
    window.location.href = 'mailto:' + to.join(',') + '?' + q.join('&');
  });
})();

/* ---- Rich text toolbar (R37-001): bold / italic / underline / bullets / numbering above every textarea (not [data-plain]).
        Writes portable marks — **b**, _i_, __u__, "- " and "1. " lines — rendered by rt_html() on screen and cleaned for PDF / Word. ---- */
(function () {
  var L = {}; try { L = JSON.parse(document.documentElement.getAttribute('data-rt-labels') || '{}'); } catch (e) {}
  var defs = [['b', '<b>B</b>', L.b || 'Bold', '**', '**'], ['i', '<i>I</i>', L.i || 'Italic', '_', '_'], ['u', '<u>U</u>', L.u || 'Underline', '__', '__'], ['ul', '&bull;&#8201;&equiv;', L.ul || 'Bulleted list', null, null], ['ol', '1.&#8201;&equiv;', L.ol || 'Numbered list', null, null]];
  function lines(ta) {                                   // [start, end] of the whole lines covering the selection
    var v = ta.value, s = ta.selectionStart, e = ta.selectionEnd;
    var ls = v.lastIndexOf('\n', s - 1) + 1, le = v.indexOf('\n', e); if (le < 0) le = v.length;
    if (e > s && v.charAt(e - 1) === '\n') le = e - 1;
    return [ls, le];
  }
  function wrapSel(ta, a, b) {
    var v = ta.value, s = ta.selectionStart, e = ta.selectionEnd, sel = v.slice(s, e);
    if (sel.slice(0, a.length) === a && sel.slice(-b.length) === b && sel.length >= a.length + b.length) { ta.value = v.slice(0, s) + sel.slice(a.length, sel.length - b.length) + v.slice(e); ta.setSelectionRange(s, e - a.length - b.length); }
    else { ta.value = v.slice(0, s) + a + sel + b + v.slice(e); ta.setSelectionRange(s + a.length, e + a.length); }
    ta.focus(); ta.dispatchEvent(new Event('input', { bubbles: true }));
  }
  function listSel(ta, kind) {
    var r = lines(ta), v = ta.value, block = v.slice(r[0], r[1]), arr = block.split('\n');
    var re = /^(\s*)(?:[-*•]|\d{1,2}[.)])\s+/, all = arr.every(function (l) { return l.trim() === '' || re.test(l); });
    var sameKind = all && arr.every(function (l) { return l.trim() === '' || (kind === 'ul' ? /^\s*[-*•]\s/.test(l) : /^\s*\d{1,2}[.)]\s/.test(l)); });
    var n = 0, out = arr.map(function (l) {
      if (l.trim() === '') return l;
      var bare = l.replace(re, '$1');
      if (sameKind) return bare;
      n++; return kind === 'ul' ? bare.replace(/^(\s*)/, '$1- ') : bare.replace(/^(\s*)/, '$1' + n + '. ');
    }).join('\n');
    ta.value = v.slice(0, r[0]) + out + v.slice(r[1]); ta.setSelectionRange(r[0], r[0] + out.length); ta.focus(); ta.dispatchEvent(new Event('input', { bubbles: true }));
  }
  function onEnter(ta, e) {                               // continue a list on Enter; an empty item ends it
    if (e.key !== 'Enter' || e.shiftKey || e.ctrlKey || e.metaKey || e.altKey) return;
    var v = ta.value, s = ta.selectionStart; if (s !== ta.selectionEnd) return;
    var ls = v.lastIndexOf('\n', s - 1) + 1, line = v.slice(ls, s), m = /^(\s*)(?:([-*•])|(\d{1,2})([.)]))\s+(.*)$/.exec(line);
    if (!m) return;
    e.preventDefault();
    if (m[5].trim() === '') { ta.value = v.slice(0, ls) + m[1] + v.slice(s); ta.setSelectionRange(ls + m[1].length, ls + m[1].length); }
    else { var pre = m[2] ? m[1] + m[2] + ' ' : m[1] + (parseInt(m[3], 10) + 1) + m[4] + ' '; ta.value = v.slice(0, s) + '\n' + pre + v.slice(s); ta.setSelectionRange(s + 1 + pre.length, s + 1 + pre.length); }
    ta.dispatchEvent(new Event('input', { bubbles: true }));
  }
  function enhance(ta) {
    if (ta.dataset.rtOn || ta.hasAttribute('data-plain') || ta.closest('.et-form, .em-form') || ta.rows === 1) return; ta.dataset.rtOn = '1';
    var bar = document.createElement('div'); bar.className = 'rt-bar'; bar.setAttribute('role', 'toolbar');
    defs.forEach(function (d) {
      var b = document.createElement('button'); b.type = 'button'; b.className = 'rt-b rt-b--' + d[0]; b.innerHTML = d[1]; b.title = d[2]; b.tabIndex = -1;
      b.addEventListener('mousedown', function (e) { e.preventDefault(); });
      b.addEventListener('click', function () { d[3] !== null ? wrapSel(ta, d[3], d[4]) : listSel(ta, d[0]); });
      bar.appendChild(b);
    });
    var hint = document.createElement('span'); hint.className = 'rt-hint'; hint.textContent = L.hint || ''; bar.appendChild(hint);
    ta.parentNode.insertBefore(bar, ta);
    ta.addEventListener('keydown', function (e) {
      if ((e.ctrlKey || e.metaKey) && !e.shiftKey && !e.altKey) { var k = e.key.toLowerCase(); if (k === 'b') { e.preventDefault(); wrapSel(ta, '**', '**'); } else if (k === 'i') { e.preventDefault(); wrapSel(ta, '_', '_'); } else if (k === 'u') { e.preventDefault(); wrapSel(ta, '__', '__'); } }
      onEnter(ta, e);
    });
  }
  function scan() { document.querySelectorAll('textarea').forEach(enhance); }
  scan(); new MutationObserver(scan).observe(document.body, { childList: true, subtree: true });
})();

/* R43-003: "✉ Send" buttons open the e-mail card of the page and scroll to it. */
document.addEventListener('click', function (ev) {
  var b = ev.target.closest('[data-open-email]'); if (!b) return;
  var d = document.querySelector('details.em-card'); if (!d) return;
  d.open = true; d.scrollIntoView({ behavior: 'smooth', block: 'start' });
  var f = d.querySelector('input[name="to_more"], input, textarea'); if (f) setTimeout(function () { try { f.focus(); } catch (e) {} }, 300);
});

/* ---- R53-001: inline event handlers replaced by data-js-* hooks (Content-Security-Policy without 'unsafe-inline'). */
(function () {
  document.addEventListener('click', function (e) {
    var el = e.target.closest('[data-js-confirm], [data-js-print]'); if (!el) return;
    if (el.hasAttribute('data-js-print')) { e.preventDefault(); window.print(); return; }
    if (!confirm(el.getAttribute('data-js-confirm'))) { e.preventDefault(); e.stopImmediatePropagation(); }
  }, true);
  document.addEventListener('submit', function (e) { var f = e.target; if (f.hasAttribute && f.hasAttribute('data-js-confirm') && !confirm(f.getAttribute('data-js-confirm'))) { e.preventDefault(); e.stopImmediatePropagation(); } }, true);
  document.addEventListener('change', function (e) {
    var el = e.target; if (!el || !el.getAttribute) return;
    if (el.hasAttribute('data-js-href')) { location.href = el.value; return; }
    if (el.hasAttribute('data-js-toggle')) { var t = document.getElementById(el.getAttribute('data-js-toggle')); if (t) t.hidden = el.value !== el.getAttribute('data-js-toggle-value'); }
    if (el.hasAttribute('data-js-submit') && el.form) { var r = el.getAttribute('data-js-reset'); if (r && el.form[r]) el.form[r].value = ''; el.form.submit(); }
  });
  document.addEventListener('input', function (e) {
    var el = e.target; if (!el || !el.hasAttribute || !el.hasAttribute('data-js-opacity-demo')) return;
    var v = document.getElementById('wf-op-val'), d = document.getElementById('wf-op-demo'); if (v) v.textContent = el.value + ' %'; if (d) d.style.opacity = el.value / 100;
  });
  /* R75-002: vessel groups — collapse a group, remember collapsed groups per page in sessionStorage; the toggle button sets the cookie and reloads */
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('.vg-btn'); if (b) { var h = b.closest('.vg-h'); var k = h.getAttribute('data-vg-h'); var root = h.closest('table, .ptree, .vg-root') || document; var col = !h.classList.contains('is-collapsed'); h.classList.toggle('is-collapsed', col);
      root.querySelectorAll('[data-vg="' + k + '"]').forEach(function (r) { r.classList.toggle('vg-hidden', col); }); try { var key = 'vg:' + location.search; var st = JSON.parse(sessionStorage.getItem(key) || '{}'); st[k] = col ? 1 : 0; sessionStorage.setItem(key, JSON.stringify(st)); } catch (x) {} return; }
    var a = e.target.closest && e.target.closest('.vg-all'); if (a) { var open = a.getAttribute('data-vg-all') === '1'; var st2 = {}; document.querySelectorAll('.vg-h').forEach(function (h) { h.classList.toggle('is-collapsed', !open); st2[h.getAttribute('data-vg-h')] = open ? 0 : 1; }); document.querySelectorAll('[data-vg]').forEach(function (r) { r.classList.toggle('vg-hidden', !open); }); try { sessionStorage.setItem('vg:' + location.search, JSON.stringify(st2)); } catch (x) {} return; }
    var t = e.target.closest && e.target.closest('.vg-toggle'); if (t) { var on = t.classList.contains('is-on'); document.cookie = 'cp_vg_' + t.getAttribute('data-vg-page') + '=' + (on ? '0' : '1') + '; path=/; max-age=31536000; SameSite=Lax'; location.reload(); }
  });
  try { var st0 = JSON.parse(sessionStorage.getItem('vg:' + location.search) || '{}'); Object.keys(st0).forEach(function (k) { if (!st0[k]) return; document.querySelectorAll('.vg-h[data-vg-h="' + k + '"]').forEach(function (h) { h.classList.add('is-collapsed'); }); document.querySelectorAll('[data-vg="' + k + '"]').forEach(function (r) { r.classList.add('vg-hidden'); }); }); } catch (x) {}

  /* R76-003: check multi-file inputs against the PHP limits before the upload starts (body data-up-*) */
  (function () {
    var b = document.body, perFile = +b.dataset.upFile || 0, total = +b.dataset.upTotal || 0, maxN = +b.dataset.upFiles || 0, msgs = (b.dataset.upMsg || '').split('|');
    if (!maxN && !total) return;
    document.querySelectorAll('input[type=file]').forEach(function (inp) {
      inp.addEventListener('change', function () {
        var fs = inp.files || [], sum = 0, bad = '', i; for (i = 0; i < fs.length; i++) sum += fs[i].size;
        if (maxN && fs.length > maxN) bad = (msgs[0] || '').replace('{n}', fs.length);
        else if (total && sum > total) bad = (msgs[1] || '').replace('{size}', Math.round(sum / 1048576));
        else if (perFile) for (i = 0; i < fs.length; i++) if (fs[i].size > perFile) { bad = (msgs[2] || '').replace('{name}', fs[i].name); break; }
        var p = inp.parentNode.querySelector('.up-err'); if (!p) { p = document.createElement('p'); p.className = 'hint up-err'; p.style.color = '#B42318'; inp.parentNode.appendChild(p); }
        p.textContent = bad; var f = inp.form; if (f) f.querySelectorAll('button[type=submit]').forEach(function (x) { x.disabled = !!bad; });
      });
    });
  })();

  /* R77-013: [data-toggle="#id"] shows / hides a row or block */
  document.querySelectorAll('[data-toggle]').forEach(function (b) { b.addEventListener('click', function () { var t = document.querySelector(b.dataset.toggle); if (t) t.classList.toggle('is-hidden'); }); });
})();
/* R78-004: [data-msel] — a drop-down with check boxes (several vessels): search, count in the summary, closes on outside click */
(function () {
  document.querySelectorAll('[data-msel]').forEach(function (d) {
    var sum = d.querySelector('.msel-sum'), q = d.querySelector('.msel-q'), items = d.querySelectorAll('.msel-i');
    var upd = function () { var on = Array.prototype.filter.call(d.querySelectorAll('input[type=checkbox]'), function (c) { return c.checked; }); var names = on.map(function (c) { return c.parentNode.querySelector('b').textContent; });
      sum.textContent = !on.length ? d.dataset.empty : (on.length === 1 ? names[0] : (on.length <= 3 ? names.join(', ') : d.dataset.many.replace('{n}', on.length))); sum.classList.toggle('has', on.length > 0); };
    d.addEventListener('change', upd); upd();
    if (q) q.addEventListener('input', function () { var s = q.value.toLowerCase().trim(); items.forEach(function (i) { i.hidden = s !== '' && (i.dataset.text || '').indexOf(s) < 0; }); });
    var none = d.querySelector('.msel-none'); if (none) none.addEventListener('click', function () { d.querySelectorAll('input[type=checkbox]').forEach(function (c) { c.checked = false; }); upd(); });
    document.addEventListener('click', function (ev) { if (d.open && !d.contains(ev.target)) d.open = false; });
    d.addEventListener('toggle', function () { if (d.open && q) q.focus(); });
  });
})();
/* R78-005: [data-tl-more="#list"] shows the folded entries of a timeline (.eq-tl.is-folded keeps the first 10) */
document.querySelectorAll('[data-tl-more]').forEach(function (b) { var more = b.textContent; b.addEventListener('click', function () { var l = document.querySelector(b.dataset.tlMore); if (!l) return; l.classList.toggle('is-folded'); b.textContent = l.classList.contains('is-folded') ? more : b.dataset.less; }); });

/* ---- E-mail card (R84-001): template switch and the Contacts finder ---- */
(function () {
  document.addEventListener('change', function (e) {
    var sel = e.target.closest('.js-em-kind'); if (!sel) return;
    var f = sel.closest('form'); var tx = {}; try { tx = JSON.parse(f.getAttribute('data-em-tx') || '{}'); } catch (x) {}
    var t = tx[sel.value]; if (!t) return;
    var s = f.querySelector('[name="subject"]'); var b = f.querySelector('[name="body"]'); if (s) s.value = t.s; if (b) b.value = t.b;
  });
  var timer = null;
  document.addEventListener('input', function (e) {
    var inp = e.target.closest('.em-find'); if (!inp) return;
    var list = inp.parentNode.querySelector('.em-find-list'); var q = inp.value.trim();
    clearTimeout(timer); if (q.length < 2) { list.hidden = true; list.innerHTML = ''; return; }
    timer = setTimeout(function () {
      fetch(inp.getAttribute('data-src') + '&q=' + encodeURIComponent(q), { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (rows) {
        list.innerHTML = rows.length ? rows.map(function (r) { return '<div class="prq-opt" data-email="' + r.email.replace(/"/g, '&quot;') + '" data-name="' + r.name.replace(/"/g, '&quot;') + '" data-role="' + (r.role || '').replace(/"/g, '&quot;') + '"><b>' + r.name.replace(/</g, '&lt;') + '</b> <span class="hint">' + r.email.replace(/</g, '&lt;') + (r.role ? ' · ' + r.role.replace(/</g, '&lt;') : '') + '</span></div>'; }).join('') : '<div class="prq-opt hint">—</div>';
        list.hidden = false;
      }).catch(function () { list.hidden = true; });
    }, 250);
  });
  document.addEventListener('click', function (e) {
    var opt = e.target.closest('.em-find-list .prq-opt'); if (opt && opt.getAttribute('data-email')) {
      var wrap = opt.closest('.em-people'); var f = opt.closest('form'); var email = opt.getAttribute('data-email');
      var dup = Array.prototype.some.call(f.querySelectorAll('input[name="to[]"]'), function (i) { if (i.value.toLowerCase() === email.toLowerCase()) { i.checked = true; return true; } return false; });
      if (!dup) { var l = document.createElement('label'); l.className = 'chk em-p'; l.innerHTML = '<input type="checkbox" name="to[]" checked> <b></b> <span class="hint"></span>'; l.querySelector('input').value = email; l.querySelector('b').textContent = opt.getAttribute('data-name'); l.querySelector('.hint').textContent = email + (opt.getAttribute('data-role') ? ' · ' + opt.getAttribute('data-role') : ''); wrap.querySelector('.em-added').appendChild(l); }
      var inp = wrap.querySelector('.em-find'); inp.value = ''; var list = wrap.querySelector('.em-find-list'); list.hidden = true; list.innerHTML = '';
      e.preventDefault(); return;
    }
    if (!e.target.closest('.em-find-wrap')) document.querySelectorAll('.em-find-list').forEach(function (l) { l.hidden = true; });
  });
})();

/* ---- R86-002: data-prompt — a form that needs a typed reason before it goes (replaces inline onsubmit prompts, which CSP blocks) ---- */
(function () {
  document.addEventListener('submit', function (e) {
    var f = e.target; if (!f.matches || !f.matches('form[data-prompt]') || f.dataset.promptDone === '1') return;
    e.preventDefault(); e.stopImmediatePropagation();   // R97-105: the one-submit lock must not see this first attempt
    var r = window.prompt(f.getAttribute('data-prompt') || '', '');
    if (r === null || !r.trim()) return;
    var name = f.getAttribute('data-prompt-field') || 'note'; var inp = f.querySelector('[name="' + name + '"]');
    if (!inp) { inp = document.createElement('input'); inp.type = 'hidden'; inp.name = name; f.appendChild(inp); }
    inp.value = r.trim(); f.dataset.promptDone = '1'; setTimeout(function () { if (f.requestSubmit) f.requestSubmit(); else f.submit(); }, 0);   // R97-105: a form can not be sent again from inside its own submit event — the browser ignores it; that is why Cancel did nothing
  }, true);
})();

/* ---- R86-002: data-js-open — tiny helper that replace inline onclick (blocked by CSP) ---- */
(function () {
  document.addEventListener('click', function (e) {
    var o = e.target.closest('[data-js-open]'); if (o) { var d = document.getElementById(o.getAttribute('data-js-open')); if (d) d.open = true; }
  });
})();

/* ---- R87-001: [data-check-all="name"] ticks / unticks every checkbox of that name in the same form ---- */
document.addEventListener('change', function (e) { var c = e.target; if (!c.matches || !c.matches('input[type=checkbox][data-check-all]')) return; var f = c.closest('form') || document; f.querySelectorAll('input[type=checkbox][name="' + c.getAttribute('data-check-all') + '"]').forEach(function (x) { x.checked = c.checked; }); });

/* R93-009: remember open / closed state of details[data-fold] */
(function(){ try { var K='cp.fold.'; document.querySelectorAll('details[data-fold]').forEach(function(d){ var k=K+d.dataset.fold, v=localStorage.getItem(k); if(v==='1') d.open=true; else if(v==='0') d.open=false; d.addEventListener('toggle',function(){ try{ localStorage.setItem(k, d.open?'1':'0'); }catch(e){} }); }); } catch(e){} })();

/* R97-044: background work (notifications, website statistics, news feeds, newsletter batches) is started by the page after it is shown, never while it loads */
(function(){ try { if (!document.body || document.body.dataset.bg !== '1') return; var go = function(){ try { fetch('index.php?p=bg', { method: 'POST', credentials: 'same-origin', keepalive: true, headers: { 'X-Requested-With': 'fetch' } }).catch(function(){}); } catch (e) {} }; if (document.readyState === 'complete') setTimeout(go, 400); else window.addEventListener('load', function(){ setTimeout(go, 400); }); } catch (e) {} })();

/* R97-102: a form that returns to a section of the page (#parts, #labour …) hid the error message shown at the top — the page now goes to the message */
(function(){ try { if (!location.hash) return; var show = function(){ try { var f = document.querySelector('#main > .flash--bad'); if (f) f.scrollIntoView({ block: 'center' }); } catch (e) {} }; if (document.readyState === 'complete') setTimeout(show, 150); else window.addEventListener('load', function(){ setTimeout(show, 150); }); } catch (e) {} })();

/* R97-103: data-pack — a form with hundreds of lines sends its text fields as one JSON list (_packed); the server puts them back (post_unpack). Files and _csrf / action / id stay as they are. */
(function(){ try { document.querySelectorAll('form[data-pack]').forEach(function (f) { f.addEventListener('formdata', function (e) { try { var fd = e.formData, keep = { _csrf: 1, action: 1, id: 1 }, pairs = [], names = {}; fd.forEach(function (v, k) { if (typeof v !== 'string' || keep[k]) return; pairs.push([k, v]); names[k] = 1; }); if (pairs.length < 200) return; Object.keys(names).forEach(function (k) { fd.delete(k); }); fd.set('_packed', JSON.stringify(pairs)); } catch (x) {} }); }); } catch (e) {} })();

/* ---- R97-313: a filter keeps the place on the page — when a filter form (method GET), a link inside it or a filter chip reloads the same page, the page opens where it was instead of at the top ---- */
(function () {
  var K = 'gas.keepy';
  function pageOf(u) { try { return new URL(u, location.href).searchParams.get('p') || ''; } catch (e) { return ''; } }
  function idOf(u) { try { var q = new URL(u, location.href).searchParams; return (q.get('id') || '') + '|' + (q.get('pid') || '') + '|' + (q.get('c') || ''); } catch (e) { return ''; } }
  function note(p, post) { try { sessionStorage.setItem(K, JSON.stringify({ p: p, y: Math.round(window.scrollY || 0), t: Date.now(), post: post ? 1 : 0, id: post ? idOf(location.href) : '' })); } catch (e) {} }
  function isFilter(f) { return !!f && f.tagName === 'FORM' && (f.getAttribute('method') || 'get').toLowerCase() === 'get' && !f.target; }
  /* R97-317: saving a form (POST) that comes back to the same page and record keeps the place too; the message of the page is then shown on top of the screen */
  function isSave(f) { return !!f && f.tagName === 'FORM' && (f.getAttribute('method') || '').toLowerCase() === 'post' && !f.target && !f.hasAttribute('data-top'); }
  function noteForm(f) { if (isSave(f)) { note(pageOf(location.href), true); return; } if (!isFilter(f)) return; var pi = f.querySelector('[name="p"]'); var p = pi ? pi.value : pageOf(f.getAttribute('action') || location.href); if (p === pageOf(location.href)) note(p); }
  try {
    var here = pageOf(location.href), st = JSON.parse(sessionStorage.getItem(K) || 'null'); sessionStorage.removeItem(K);
    if (st && st.p === here && st.y > 0 && Date.now() - st.t < (st.post ? 60000 : 20000) && !location.hash && (!st.post || st.id === idOf(location.href))) {
      try { history.scrollRestoration = 'manual'; } catch (e) {}
      var go = function () { window.scrollTo(0, st.y); }; go();
      var moved = false, stop = function () { moved = true; };
      window.addEventListener('wheel', stop, { passive: true, once: true }); window.addEventListener('touchstart', stop, { passive: true, once: true }); window.addEventListener('keydown', stop, { once: true });
      window.addEventListener('load', function () { if (!moved) go(); });
      if (st.post) { var fl = document.querySelectorAll('#main > .flash'); if (fl.length) { var box = document.createElement('div'); box.className = 'flash-toast'; box.setAttribute('role', 'status'); fl.forEach(function (x) { box.appendChild(x.cloneNode(true)); }); document.body.appendChild(box); var bye = function () { if (box.parentNode) box.parentNode.removeChild(box); }; box.addEventListener('click', bye); setTimeout(bye, 7000); } }
    }
  } catch (e) {}
  document.addEventListener('submit', function (e) { if (!e.defaultPrevented) noteForm(e.target); });   // registered last: the confirm / prompt / lock handlers have already decided
  try { var sub = HTMLFormElement.prototype.submit; HTMLFormElement.prototype.submit = function () { noteForm(this); return sub.apply(this, arguments); }; } catch (e) {}
  document.addEventListener('click', function (e) {
    if (e.defaultPrevented || e.button || e.metaKey || e.ctrlKey || e.shiftKey) return;
    var a = e.target.closest && e.target.closest('a[href]'); if (!a || a.target || a.hasAttribute('download')) return;
    if (!(isFilter(a.closest('form')) || a.closest('.chips, .fltbar'))) return;
    var h = a.getAttribute('href') || ''; if (h.charAt(0) === '#' || h.indexOf('#') >= 0) return;
    var p = pageOf(a.href); if (p && p === pageOf(location.href)) note(p);
  });
})();

/* R97-331: Budget pricing requests — put an estimate of the assistant into the fields of its line. Nothing is saved until procurement saves the form. */
(function () {
  function use(btn, onlyEmpty) {
    var id = btn.getAttribute('data-sbp-use'), f = function (n) { return document.querySelector('input[name="p[' + id + '][' + n + ']"]'); };
    var c = f('unit_cost'); if (!c || c.readOnly) return false; if (onlyEmpty && c.value.trim() !== '' && parseFloat(c.value.replace(/\./g, '').replace(',', '.')) > 0) return false;
    c.value = btn.getAttribute('data-price') || ''; var w = f('lead_weeks'), s = f('proc_supplier'), n = f('proc_note');
    if (w && btn.getAttribute('data-weeks') && (!onlyEmpty || w.value.trim() === '')) w.value = btn.getAttribute('data-weeks');
    if (s && btn.getAttribute('data-seller') && s.value.trim() === '') s.value = btn.getAttribute('data-seller');
    if (n && n.value.indexOf(btn.getAttribute('data-note')) < 0) n.value = (btn.getAttribute('data-note') + (n.value.trim() !== '' ? ' · ' + n.value.trim() : '')).slice(0, 300);
    c.style.borderColor = 'var(--green, #2E7D32)'; c.dispatchEvent(new Event('input', { bubbles: true })); return true;
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest ? e.target.closest('[data-sbp-use]') : null; if (b) { e.preventDefault(); use(b, false); return; }
    var a = e.target.closest ? e.target.closest('[data-sbp-use-all]') : null; if (!a) return; e.preventDefault(); var n = 0;
    document.querySelectorAll('[data-sbp-use]').forEach(function (x) { if (use(x, true)) n++; });
    a.textContent = a.textContent.replace(/\s*\(\d+\)$/, '') + ' (' + n + ')';
  });
})();

/* R97-332: while the assistant researches prices the page asks for the state every six seconds and refreshes itself when the run has ended. */
(function () {
  var w = document.querySelector('[data-sbp-ai-wait]'); if (!w || !window.fetch) return; var url = w.getAttribute('data-sbp-ai-wait'), n = 0;
  var t = setInterval(function () {
    if (++n > 150) { clearInterval(t); return; }
    fetch(url, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (j) { if (j && j.state !== 'queued' && j.state !== 'running') { clearInterval(t); location.replace(location.href.split('#')[0].replace(/([?&])_r=[^&]*/, '$1_r=' + Date.now()) + '#sbp-ai'); } }).catch(function () {});
  }, 6000);
})();
/* R97-416: favourites of the menu — the star pins or unpins a line, the pinned lines are put in order by dragging (or Alt + arrow up / down) */
(function () { 'use strict'; try {
  var rail = document.getElementById('rail'), f = document.getElementById('fav-f'), box = document.getElementById('fav-items'); if (!rail || !f || !box || !window.fetch) return;
  var msgT = null;
  function post(op, page, order) { var d = new FormData(f); d.append('op', op); if (page) d.append('page', page); (order || []).forEach(function (p) { d.append('pages[]', p); });
    return fetch(f.getAttribute('action'), { method: 'POST', body: d, credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' } }).then(function (r) { return r.json(); }); }
  function say(t) { var m = box.querySelector('.fav-msg'); if (!m) return; m.textContent = t; m.hidden = false; clearTimeout(msgT); msgT = setTimeout(function () { m.hidden = true; }, 5000); }
  function links() { return Array.prototype.slice.call(box.querySelectorAll('.rail-link')); }
  function mark(slug, on) { rail.querySelectorAll('.fav-s').forEach(function (s) { if (s.getAttribute('data-fav') !== slug) return; s.classList.toggle('is-fav', on); s.setAttribute('aria-pressed', on ? 'true' : 'false'); s.title = on ? f.dataset.del : f.dataset.add; s.setAttribute('aria-label', s.title); }); }
  function empty() { var e = box.querySelector('.fav-empty'); if (e) e.hidden = links().length > 0; }
  function order() { post('order', null, links().map(function (l) { return l.getAttribute('data-slug'); })).catch(function () {}); }
  rail.addEventListener('click', function (e) { var s = e.target.closest ? e.target.closest('.fav-s') : null; if (!s) return; e.preventDefault(); e.stopPropagation();
    var slug = s.getAttribute('data-fav'), on = s.classList.contains('is-fav'), src = s.closest('.rail-link');
    post(on ? 'del' : 'add', slug).then(function (j) { if (!j || !j.ok) { if (j && j.msg) say(j.msg); return; }
      links().forEach(function (l) { if (l.getAttribute('data-slug') === slug) l.remove(); });
      if (!on && src) { var c = src.cloneNode(true); c.setAttribute('draggable', 'true'); box.appendChild(c); var g = box.previousElementSibling; if (g && g.classList.contains('is-folded')) g.click(); }
      mark(slug, !on); empty(); }).catch(function () {}); });
  var drag = null;
  box.addEventListener('dragstart', function (e) { var l = e.target.closest ? e.target.closest('.rail-link') : null; if (!l || l.parentNode !== box) return; drag = l; l.classList.add('is-drag'); try { e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', l.getAttribute('data-slug')); } catch (x) {} });
  box.addEventListener('dragover', function (e) { if (!drag) return; e.preventDefault(); var o = e.target.closest ? e.target.closest('.rail-link') : null; if (!o || o === drag || o.parentNode !== box) return; var r = o.getBoundingClientRect(); box.insertBefore(drag, e.clientY < r.top + r.height / 2 ? o : o.nextSibling); });
  box.addEventListener('drop', function (e) { if (drag) e.preventDefault(); });
  box.addEventListener('dragend', function () { if (!drag) return; drag.classList.remove('is-drag'); drag = null; order(); });
  box.addEventListener('keydown', function (e) { if (!e.altKey || (e.key !== 'ArrowUp' && e.key !== 'ArrowDown')) return; var l = e.target.closest ? e.target.closest('.rail-link') : null; if (!l || l.parentNode !== box) return; var L = links(), i = L.indexOf(l), j = i + (e.key === 'ArrowUp' ? -1 : 1); if (j < 0 || j >= L.length) return; e.preventDefault(); box.insertBefore(l, e.key === 'ArrowUp' ? L[j] : L[j].nextSibling); l.focus(); order(); });
} catch (e) {} })();
/* R97-467 page tabs: [data-pt] bar with [data-pt-tab] links and [data-pt-panel] sections. The tab of an address (#anchor inside a panel),
   then the default of the page, then the tab last used on this record; without script every section is shown. */
(function () { try {
  var nav = document.querySelector('[data-pt]'); if (!nav) return;
  var key = 'pt:' + nav.getAttribute('data-pt'), tabs = [].slice.call(nav.querySelectorAll('[data-pt-tab]')), panels = [].slice.call(document.querySelectorAll('[data-pt-panel]'));
  if (!tabs.length) return;
  function name(t) { return t.getAttribute('data-pt-tab'); }
  function has(n) { return tabs.some(function (t) { return name(t) === n; }); }
  function show(n, keep) {
    if (!has(n)) n = name(tabs[0]);
    tabs.forEach(function (t) { var on = name(t) === n; t.classList.toggle('is-on', on); if (on) t.setAttribute('aria-current', 'page'); else t.removeAttribute('aria-current'); });
    panels.forEach(function (p) { p.hidden = p.getAttribute('data-pt-panel') !== n; });
    if (keep) { try { sessionStorage.setItem(key, n); } catch (e) {} }
    return n;
  }
  function ofHash() { var h = decodeURIComponent((location.hash || '').slice(1)); if (!h || !/^[A-Za-z][\w:.-]*$/.test(h)) return null; var el = document.getElementById(h); if (!el) return null; var p = el.closest('[data-pt-panel]'); return p ? { n: p.getAttribute('data-pt-panel'), el: el, own: el === p } : null; }
  var h = ofHash(), st = null; try { st = sessionStorage.getItem(key); } catch (e) {}
  show(h ? h.n : (nav.getAttribute('data-pt-default') || st || name(tabs[0])), !!h);
  if (h && !h.own) setTimeout(function () { try { h.el.scrollIntoView({ block: 'start' }); } catch (e) {} }, 0);
  nav.addEventListener('click', function (e) { var t = e.target.closest ? e.target.closest('[data-pt-tab]') : null; if (!t) return; e.preventDefault(); var n = show(name(t), true); try { history.replaceState(null, '', '#pt-' + n); } catch (e2) {} });
  document.addEventListener('click', function (e) {
    var g = e.target.closest ? e.target.closest('[data-pt-go]') : null;
    if (g) { e.preventDefault(); var n = show(g.getAttribute('data-pt-go'), true); try { history.replaceState(null, '', '#pt-' + n); } catch (e2) {} var f = g.getAttribute('data-pt-focus'), fe = f ? document.getElementById(f) : null; if (fe) { try { fe.focus(); } catch (e3) {} } else nav.scrollIntoView({ block: 'start' }); return; }
    var b = e.target.closest ? e.target.closest('[data-empty-toggle]') : null;
    if (b) { var box = document.getElementById(b.getAttribute('data-empty-toggle')); if (box) { var hid = box.classList.toggle('pt-hide-empty'); b.textContent = b.getAttribute(hid ? 'data-show' : 'data-hide'); } return; }
    [].forEach.call(document.querySelectorAll('details.pt-more[open]'), function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
  });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') [].forEach.call(document.querySelectorAll('details.pt-more[open]'), function (d) { d.removeAttribute('open'); var s = d.querySelector('summary'); if (s) s.focus(); }); });
  window.addEventListener('hashchange', function () { var x = ofHash(); if (x) show(x.n, true); });
} catch (e) {} })();
