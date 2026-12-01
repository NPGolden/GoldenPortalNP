/* Personal reminders (GAS-CP-R97-310) — the pop-up of a reminder whose time has come, with «OK» and «Snooze», and the badge of the top-bar button.
 * Data: #rem-data {s: {now, items: [{id, text, due}], snooze}, t, csrf, post, urlState}. The server clock is used, not the clock of the computer. */
(function () {
  'use strict';
  var el = document.getElementById('rem-data'); if (!el) return; var D; try { D = JSON.parse(el.textContent); } catch (e) { return; }
  var S = D.s || { now: 0, items: [] }, T = D.t || {}, off = (S.now || 0) * 1000 - Date.now(), shown = {}, KEY = 'gas.rem.' + 'ack';
  function $(tag, cls, txt) { var n = document.createElement(tag); if (cls) n.className = cls; if (txt != null) n.textContent = txt; return n; }
  function now() { return Math.floor((Date.now() + off) / 1000); }
  var box = document.querySelector('.wl-toasts'); if (!box) { box = $('div', 'wl-toasts'); box.setAttribute('role', 'status'); box.setAttribute('aria-live', 'polite'); document.body.appendChild(box); }
  function badge() { var b = document.getElementById('rem-badge'); if (b) { b.textContent = S.items.length; b.hidden = !S.items.length; } }
  function post(action, data, cb) { var b = new URLSearchParams(); b.set('_csrf', D.csrf); b.set('action', action); for (var k in data) b.set(k, data[k]);
    fetch(D.post, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'fetch' }, body: b.toString() })
      .then(function (r) { return r.json(); }).then(function (j) { if (cb) cb(j); }).catch(function () { if (cb) cb({ ok: false }); }); }
  function apply(j) { if (j && j.state) { S = j.state; off = S.now * 1000 - Date.now(); badge(); } }
  function tell(id) { try { localStorage.setItem(KEY, id + ':' + Date.now()); } catch (e) {} }          // the other tabs of the portal close the same pop-up
  function close(id) { var c = shown[id]; if (c && c.remove) c.remove(); shown[id] = 'x'; }
  function act(it, action, data) { close(it.id); tell(it.id); data = data || {}; data.id = it.id; post(action, data, function (j) { if (j && j.ok) { delete shown[it.id]; apply(j); } else { delete shown[it.id]; } }); }
  function pop(it) {
    var c = $('div', 'wl-toast rem-toast'); c.appendChild($('b', '', '⏰ ' + (T.pop_t || ''))); c.appendChild($('p', '', it.text));
    var late = now() - it.due; if (late > 600) c.appendChild($('p', 'hint', (T.late || '').replace('{n}', Math.round(late / 60))));
    var row = $('div', 'wl-row'), ok = $('button', 'wl-chip on', T.ok || 'OK'); ok.type = 'button'; ok.addEventListener('click', function () { act(it, 'rem_done'); }); row.appendChild(ok);
    (S.snooze || [10, 60]).forEach(function (m) { var b = $('button', 'wl-chip', '💤 ' + (m < 60 ? (T.snooze_n || '{n}').replace('{n}', m) : (T.snooze_h || '1 h'))); b.type = 'button'; b.addEventListener('click', function () { act(it, 'rem_snooze', { min: m }); }); row.appendChild(b); });
    c.appendChild(row); box.appendChild(c); shown[it.id] = c;
    if (document.hidden && 'Notification' in window && Notification.permission === 'granted') { try { new Notification('⏰ ' + (T.pop_t || ''), { body: it.text, tag: 'gas-rem-' + it.id, icon: '../assets/apps/icon-employee.png' }); } catch (e) {} }
  }
  function tick() { var n = now(); S.items.forEach(function (it) { if (it.due <= n && !shown[it.id]) pop(it); }); }
  function refresh() { fetch(D.urlState, { credentials: 'same-origin' }).then(function (r) { return r.json(); }).then(function (j) { if (j && j.items) { for (var k in shown) if (shown[k] === 'x') delete shown[k];
      var live = {}; j.items.forEach(function (i) { live[i.id] = i; }); for (var id in shown) if (!live[id] || live[id].due > j.now) { close(id); delete shown[id]; } S = j; off = S.now * 1000 - Date.now(); badge(); tick(); } }).catch(function () {}); }
  window.addEventListener('storage', function (e) { if (e.key === KEY && e.newValue) { var id = e.newValue.split(':')[0]; if (shown[id] && shown[id].remove) { shown[id].remove(); shown[id] = 'x'; setTimeout(refresh, 1500); } } });
  document.addEventListener('visibilitychange', function () { if (!document.hidden) refresh(); });
  badge(); setTimeout(tick, 1500); setInterval(tick, 5000); setInterval(refresh, 120000);
})();
