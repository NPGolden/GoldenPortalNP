/* Golden A/S — My transport (GAS-CP-R97-358): collections from suppliers and deliveries given to me, in the order of the run.
 * Read model GET /my-run (the last answer is kept on the phone, meta "run"). POST /my-run/{id}/collected|delivered|failed {lat,lng,acc,received_by,note}.
 * While I have transport of the day and the app is open, POST /my-run/pos {lat,lng,acc} every few minutes: the portal keeps only the last position.
 * No prices. The presses need a connection (they are not queued), so that the office sees them at once. */
window.DRV = (() => {
  const L = {
    en: { title: "My transport", hint: "Collections and deliveries given to you", none: "Nothing is given to you for transport.", from: "Collect from", to: "Deliver to", map: "Map", route: "Route on the map", lines: "What to carry", collected: "Collected", delivered: "Delivered", failed: "Could not be done", reason: "Reason", recv: "Received by (name)", send: "Send", late: "late", offline: "No connection — try again when you have signal.", pos: "Taking the position…", done: "Done", q_c: "Collected from {n}?", q_d: "Delivered to {n}?", n_open: "{n} open", call: "Call" },
    el: { title: "Οι μεταφορές μου", hint: "Παραλαβές και παραδόσεις που σας ανατέθηκαν", none: "Δεν σας έχει ανατεθεί καμία μεταφορά.", from: "Παραλαβή από", to: "Παράδοση σε", map: "Χάρτης", route: "Διαδρομή στον χάρτη", lines: "Τι μεταφέρεται", collected: "Παραλήφθηκε", delivered: "Παραδόθηκε", failed: "Δεν μπόρεσε να γίνει", reason: "Αιτία", recv: "Παρέλαβε (όνομα)", send: "Αποστολή", late: "καθυστέρηση", offline: "Χωρίς σύνδεση — δοκιμάστε ξανά όταν έχετε σήμα.", pos: "Λήψη θέσης…", done: "Έγινε", q_c: "Παραλήφθηκε από {n};", q_d: "Παραδόθηκε σε {n};", n_open: "{n} ανοιχτές", call: "Κλήση" },
    it: { title: "I miei trasporti", hint: "Ritiri e consegne assegnati a te", none: "Nessun trasporto assegnato a te.", from: "Ritiro da", to: "Consegna a", map: "Mappa", route: "Percorso sulla mappa", lines: "Cosa trasportare", collected: "Ritirato", delivered: "Consegnato", failed: "Non è stato possibile", reason: "Motivo", recv: "Ricevuto da (nome)", send: "Invia", late: "in ritardo", offline: "Nessuna connessione — riprova quando hai segnale.", pos: "Rilevo la posizione…", done: "Fatto", q_c: "Ritirato da {n}?", q_d: "Consegnato a {n}?", n_open: "{n} aperti", call: "Chiama" },
    bg: { title: "Моят транспорт", hint: "Възложени ви вземания и доставки", none: "Няма възложен транспорт.", from: "Вземане от", to: "Доставка до", map: "Карта", route: "Маршрут на картата", lines: "Какво се превозва", collected: "Взето", delivered: "Доставено", failed: "Не можа да се изпълни", reason: "Причина", recv: "Получил (име)", send: "Изпрати", late: "закъснение", offline: "Няма връзка — опитайте отново при сигнал.", pos: "Определяне на позицията…", done: "Готово", q_c: "Взето от {n}?", q_d: "Доставено до {n}?", n_open: "{n} отворени", call: "Обади се" },
    uk: { title: "Мій транспорт", hint: "Доручені вам забирання та доставки", none: "Транспорт вам не доручено.", from: "Забрати у", to: "Доставити до", map: "Карта", route: "Маршрут на карті", lines: "Що перевозиться", collected: "Забрано", delivered: "Доставлено", failed: "Не вдалося виконати", reason: "Причина", recv: "Отримав (ім’я)", send: "Надіслати", late: "запізнення", offline: "Немає зв’язку — спробуйте ще раз, коли буде сигнал.", pos: "Визначення позиції…", done: "Готово", q_c: "Забрано у {n}?", q_d: "Доставлено до {n}?", n_open: "{n} відкритих", call: "Зателефонувати" },
    ka: { title: "ჩემი ტრანსპორტი", hint: "თქვენთვის მინიჭებული აღება და მიწოდება", none: "ტრანსპორტი თქვენთვის მინიჭებული არ არის.", from: "აღება", to: "მიწოდება", map: "რუკა", route: "მარშრუტი რუკაზე", lines: "გადასაზიდი", collected: "აღებულია", delivered: "მიწოდებულია", failed: "ვერ შესრულდა", reason: "მიზეზი", recv: "მიიღო (სახელი)", send: "გაგზავნა", late: "დაგვიანებული", offline: "კავშირი არ არის — სცადეთ ხელახლა სიგნალის დროს.", pos: "მდებარეობის განსაზღვრა…", done: "შესრულდა", q_c: "აღებულია — {n}?", q_d: "მიწოდებულია — {n}?", n_open: "{n} ღია", call: "დარეკვა" },
  };
  const lang = () => { try { const l = String(I18N.get() || "en").slice(0, 2); return L[l] ? l : "en"; } catch (e) { return "en"; } };
  const tt = (k, v) => { let s = (L[lang()] || L.en)[k] || L.en[k] || k; if (v) Object.keys(v).forEach((x) => { s = s.replace("{" + x + "}", v[x]); }); return s; };
  const esc = (x) => SCREENS.esc(x);
  const day = (s) => { if (!s) return ""; try { return new Date(String(s).slice(0, 10) + "T12:00:00").toLocaleDateString(I18N.get(), { weekday: "short", day: "numeric", month: "short" }); } catch (e) { return s; } };
  const hm = (s) => (s ? String(s).replace("T", " ").slice(11, 16) : "");
  const msg = (e) => (e && [403, 404, 409, 422].includes(e.status)) ? String(e.message || "").replace(/\s*\((GET|POST) [^)]*\)$/, "") : tt("offline");
  const getPos = (ms) => new Promise((res) => {
    if (!navigator.geolocation) return res(null); let done = false; const fin = (v) => { if (!done) { done = true; res(v); } };
    try { navigator.geolocation.getCurrentPosition((p) => fin({ lat: p.coords.latitude, lng: p.coords.longitude, acc: Math.round(p.coords.accuracy || 0) }), () => fin(null), { enableHighAccuracy: true, timeout: ms, maximumAge: 30000 }); } catch (e) { fin(null); }
    setTimeout(() => fin(null), ms + 1500);
  });
  let timer = null, lastErr = "", busy = false;
  const keep = async (p) => { try { await DB.put("meta", Object.assign({ id: "run", fetched_at: new Date().toISOString() }, p)); } catch (e) { /* the list still shows */ } return p; };
  /* The position goes only while the portal says I have transport of the day, and only while the app is open in front. */
  const track = (p) => {
    const on = !!(p && p.track && p.every > 0);
    if (!on) { if (timer) { clearInterval(timer); timer = null; } return; }
    if (timer) return;
    const tick = async () => { if (document.visibilityState !== "visible" || !navigator.onLine) return; const c = await getPos(20000); if (!c) return; try { const r = await API.runPos(c); if (r && r.track === false) track(null); } catch (e) { /* next time */ } };
    timer = setInterval(tick, Math.max(60, +p.every || 120) * 1000); tick();
  };
  async function refresh() {
    try { const p = await API.runMine(lang()); await keep(p); lastErr = ""; track(p); return p; } catch (e) { lastErr = msg(e); return null; }
  }
  const tel = (s) => { const m = String(s || "").match(/\+?\d[\d\s().-]{6,}\d/); return m ? m[0].replace(/[^\d+]/g, "") : ""; };
  const side = (ic, lab, x) => `<div class="s" style="margin-top:6px">${ic} <span class="muted">${esc(lab)}</span> <b>${esc(x.name)}</b>${x.kind ? ` <span class="muted">(${esc(x.kind)})</span>` : ""}<br>${esc(x.addr || "")}${x.contact ? `<br>${esc(x.contact)}` : ""}
    <div style="margin-top:4px">${x.map ? `<a class="btn line sm" href="${esc(x.map)}" target="_blank" rel="noopener noreferrer">📍 ${tt("map")}</a> ` : ""}${tel(x.contact) ? `<a class="btn line sm" href="tel:${esc(tel(x.contact))}">📞 ${tt("call")}</a>` : ""}</div></div>`;
  function html(p) {
    if (!p) return `<p class="list-empty">${esc(lastErr || tt("none"))}</p>`; if (!p.jobs || !p.jobs.length) return `<p class="list-empty">${tt("none")}</p>`;
    let n = 0; const open = (j) => j.status === "planned" || j.status === "collected";
    return `${p.route ? `<a class="btn gold" href="${esc(p.route)}" target="_blank" rel="noopener noreferrer" style="display:block;text-align:center;margin-bottom:10px">🗺 ${tt("route")}</a>` : ""}` + p.jobs.map((j) => {
      if (open(j)) n++; const next = j.status === "planned" ? "collected" : "delivered";
      return `<div class="card ${j.status === "delivered" ? "c-green" : (j.late ? "c-red" : (j.status === "collected" ? "c-amber" : "c-gold"))}">
        <div class="t">${open(j) ? n + ". " : "✓ "}${esc(j.title)} <small>${esc(j.no)}</small></div>
        <div class="s muted">${esc(day(j.date))}${j.from_time || j.to_time ? ` • ${esc((j.from_time || "") + "–" + (j.to_time || ""))}` : ""}${j.vehicle ? ` • ${esc(j.vehicle)}` : ""} • ${esc(j.status_label)}${j.late ? ` • ${tt("late")}` : ""}</div>
        ${side("📦", tt("from"), j.from)}${side("🏁", tt("to"), j.to)}
        ${j.note ? `<div class="s" style="margin-top:6px">📝 ${esc(j.note)}</div>` : ""}
        ${j.lines && j.lines.length ? `<details style="margin-top:6px"><summary>${tt("lines")} (${j.lines.length})</summary>${j.lines.map((l) => `<div class="s">• ${esc(l.description)} — <b>${esc(l.qty)} ${esc(l.unit)}</b></div>`).join("")}</details>` : ""}
        ${j.collected_at ? `<div class="s muted" style="margin-top:6px">✔ ${tt("collected")} ${esc(hm(j.collected_at))}${j.delivered_at ? ` • ✔ ${tt("delivered")} ${esc(hm(j.delivered_at))}` : ""}</div>` : ""}
        ${open(j) ? `<div class="row2" style="margin-top:8px"><button class="btn gold" data-drv="${next}" data-id="${+j.id}" data-n="${esc(next === "collected" ? j.from.name : j.to.name)}">✔ ${tt(next)}</button><button class="btn line" data-drv="failed" data-id="${+j.id}">${tt("failed")}</button></div>` : ""}
      </div>`; }).join("") + (p.notice && p.track ? `<p class="muted">🔒 ${esc(p.notice)}</p>` : "");
  }
  function bind(root) {
    root.addEventListener("click", (ev) => {
      const b = ev.target.closest("[data-drv]"); if (!b || busy) return; const what = b.dataset.drv, id = +b.dataset.id;
      const body = what === "failed" ? `<h3>${tt("failed")}</h3><textarea id="n" rows="3" maxlength="300" placeholder="${esc(tt("reason"))}"></textarea>`
        : `<h3>${esc(tt(what === "collected" ? "q_c" : "q_d", { n: b.dataset.n || "" }))}</h3>${what === "delivered" ? `<input id="r" maxlength="120" placeholder="${esc(tt("recv"))}">` : ""}`;
      UI.sheet(`${body}<p id="e2" class="note red hidden"></p><button class="btn ${what === "failed" ? "red" : "gold"}" id="go">${what === "failed" ? tt("send") : "✔ " + tt(what)}</button>`, null, (el) => {
        const go = el.querySelector("#go"), er = el.querySelector("#e2"); const fail = (m) => { busy = false; go.disabled = false; go.textContent = what === "failed" ? tt("send") : "✔ " + tt(what); er.textContent = m; er.classList.remove("hidden"); };
        go.onclick = async () => {
          const note = (el.querySelector("#n") || {}).value || "", recv = (el.querySelector("#r") || {}).value || ""; if (what === "failed" && !note.trim()) return fail(tt("reason"));
          busy = true; go.disabled = true; go.textContent = tt("pos"); const c = what === "failed" ? null : await getPos(9000);
          try { const p = await API.runMark(id, what, Object.assign({ note: note.trim(), received_by: recv.trim() }, c || {}), lang()); await keep(p); busy = false; track(p); UI.closeSheet(); UI.toast(tt("done"));
            const box = document.getElementById("run-box"); if (box) box.innerHTML = html(p); } catch (e) { fail(msg(e)); }
        };
      });
    });
  }
  async function page() {
    UI.chrome(true, tt("title"), "more", false);
    const have = await DB.get("meta", "run");
    refresh().then((p) => { if (!/^#\/run/.test(location.hash)) return; const box = document.getElementById("run-box"); if (!box) return; if (p) box.innerHTML = html(p); else if (lastErr) box.insertAdjacentHTML("afterbegin", `<div class="card c-red"><p class="note red" style="margin:0">⚠ ${esc(lastErr)}</p></div>`); });
    return { html: `<div id="run-box">${html(have)}</div>`, bind };
  }
  /** Card for the «More» screen: shown to everybody, with the number of open transports once known; opening «More» also refreshes it. */
  function moreCard() {
    refresh().then((p) => { const el = document.getElementById("drv-more-n"); if (el && p) { el.textContent = p.open ? tt("n_open", { n: p.open }) : tt("hint"); const c = el.closest(".card"); if (c) c.style.display = p.enabled === false ? "none" : ""; } });
    return `<div class="card tap c-gold" data-go="#/run"><div class="t">🚚 ${tt("title")}</div><div class="s muted" id="drv-more-n">${tt("hint")}</div></div>`;
  }
  return { page, refresh, moreCard };
})();
