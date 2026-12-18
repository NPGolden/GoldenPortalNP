/* Golden A/S — My transport (GAS-CP-R97-358): collections from suppliers and deliveries given to me, in the order of the run.
 * Read model GET /my-run (the last answer is kept on the phone, meta "run"). POST /my-run/{id}/collected|delivered|failed {lat,lng,acc,received_by,note}.
 * While I have transport of the day and the app is open, POST /my-run/pos {lat,lng,acc} every few minutes: the portal keeps only the last position.
 * R97-438: a regular driver registers a transport himself — POST /my-run/new {from,from_addr,to,to_addr,date,time,note}; it goes straight on his run. His own, not yet collected: POST /my-run/{id}/cancel|delete.
 * No prices. The presses need a connection (they are not queued), so that the office sees them at once. */
window.DRV = (() => {
  const L = {
    en: { new_t: "New transport", new_hint: "It goes straight on your run and the office is told.", f_from: "Pick-up point", f_from_addr: "Pick-up address", f_to: "Drop-off point", f_to_addr: "Drop-off address", f_day: "Day", f_time: "Start time", f_note: "Note", add: "Add to my run", cancel: "Cancel", del_t: "Delete", q_cancel: "Cancel this transport? It stays in the history as cancelled.", q_del: "Delete this transport? It is removed and the office is told.", own: "registered by me", need: "Give the pick-up point and the drop-off point.", added: "Added to your run.", ended: "Done.", title: "My transport", hint: "Collections and deliveries given to you", none: "Nothing is given to you for transport.", from: "Collect from", to: "Deliver to", map: "Map", route: "Route on the map", lines: "What to carry", collected: "Collected", delivered: "Delivered", failed: "Could not be done", reason: "Reason", recv: "Received by (name)", send: "Send", late: "late", offline: "No connection — try again when you have signal.", pos: "Taking the position…", done: "Done", q_c: "Collected from {n}?", q_d: "Delivered to {n}?", n_open: "{n} open", call: "Call" },
    el: { new_t: "Νέα μεταφορά", new_hint: "Μπαίνει απευθείας στο δρομολόγιό σας και ενημερώνεται το γραφείο.", f_from: "Σημείο παραλαβής", f_from_addr: "Διεύθυνση παραλαβής", f_to: "Σημείο παράδοσης", f_to_addr: "Διεύθυνση παράδοσης", f_day: "Ημέρα", f_time: "Ώρα έναρξης", f_note: "Σημείωση", add: "Προσθήκη στο δρομολόγιό μου", cancel: "Ακύρωση", del_t: "Διαγραφή", q_cancel: "Ακύρωση αυτής της μεταφοράς; Μένει στο ιστορικό ως ακυρωμένη.", q_del: "Διαγραφή αυτής της μεταφοράς; Αφαιρείται και ενημερώνεται το γραφείο.", own: "καταχωρίστηκε από εμένα", need: "Δώστε το σημείο παραλαβής και το σημείο παράδοσης.", added: "Προστέθηκε στο δρομολόγιό σας.", ended: "Έγινε.", title: "Οι μεταφορές μου", hint: "Παραλαβές και παραδόσεις που σας ανατέθηκαν", none: "Δεν σας έχει ανατεθεί καμία μεταφορά.", from: "Παραλαβή από", to: "Παράδοση σε", map: "Χάρτης", route: "Διαδρομή στον χάρτη", lines: "Τι μεταφέρεται", collected: "Παραλήφθηκε", delivered: "Παραδόθηκε", failed: "Δεν μπόρεσε να γίνει", reason: "Αιτία", recv: "Παρέλαβε (όνομα)", send: "Αποστολή", late: "καθυστέρηση", offline: "Χωρίς σύνδεση — δοκιμάστε ξανά όταν έχετε σήμα.", pos: "Λήψη θέσης…", done: "Έγινε", q_c: "Παραλήφθηκε από {n};", q_d: "Παραδόθηκε σε {n};", n_open: "{n} ανοιχτές", call: "Κλήση" },
    it: { new_t: "Nuovo trasporto", new_hint: "Entra subito nel tuo giro e l’ufficio viene avvisato.", f_from: "Punto di ritiro", f_from_addr: "Indirizzo di ritiro", f_to: "Punto di consegna", f_to_addr: "Indirizzo di consegna", f_day: "Giorno", f_time: "Ora di inizio", f_note: "Nota", add: "Aggiungi al mio giro", cancel: "Annulla", del_t: "Elimina", q_cancel: "Annullare questo trasporto? Resta nello storico come annullato.", q_del: "Eliminare questo trasporto? Viene rimosso e l’ufficio viene avvisato.", own: "registrato da me", need: "Indica il punto di ritiro e il punto di consegna.", added: "Aggiunto al tuo giro.", ended: "Fatto.", title: "I miei trasporti", hint: "Ritiri e consegne assegnati a te", none: "Nessun trasporto assegnato a te.", from: "Ritiro da", to: "Consegna a", map: "Mappa", route: "Percorso sulla mappa", lines: "Cosa trasportare", collected: "Ritirato", delivered: "Consegnato", failed: "Non è stato possibile", reason: "Motivo", recv: "Ricevuto da (nome)", send: "Invia", late: "in ritardo", offline: "Nessuna connessione — riprova quando hai segnale.", pos: "Rilevo la posizione…", done: "Fatto", q_c: "Ritirato da {n}?", q_d: "Consegnato a {n}?", n_open: "{n} aperti", call: "Chiama" },
    bg: { new_t: "Нов транспорт", new_hint: "Влиза направо във вашия маршрут и офисът се уведомява.", f_from: "Място на вземане", f_from_addr: "Адрес на вземане", f_to: "Място на доставка", f_to_addr: "Адрес на доставка", f_day: "Ден", f_time: "Начален час", f_note: "Бележка", add: "Добави към моя маршрут", cancel: "Отмени", del_t: "Изтрий", q_cancel: "Да се отмени ли този транспорт? Остава в историята като отменен.", q_del: "Да се изтрие ли този транспорт? Премахва се и офисът се уведомява.", own: "регистриран от мен", need: "Посочете мястото на вземане и мястото на доставка.", added: "Добавено към вашия маршрут.", ended: "Готово.", title: "Моят транспорт", hint: "Възложени ви вземания и доставки", none: "Няма възложен транспорт.", from: "Вземане от", to: "Доставка до", map: "Карта", route: "Маршрут на картата", lines: "Какво се превозва", collected: "Взето", delivered: "Доставено", failed: "Не можа да се изпълни", reason: "Причина", recv: "Получил (име)", send: "Изпрати", late: "закъснение", offline: "Няма връзка — опитайте отново при сигнал.", pos: "Определяне на позицията…", done: "Готово", q_c: "Взето от {n}?", q_d: "Доставено до {n}?", n_open: "{n} отворени", call: "Обади се" },
    uk: { new_t: "Новий транспорт", new_hint: "Одразу потрапляє у ваш маршрут, офіс отримує сповіщення.", f_from: "Місце забирання", f_from_addr: "Адреса забирання", f_to: "Місце доставки", f_to_addr: "Адреса доставки", f_day: "День", f_time: "Час початку", f_note: "Примітка", add: "Додати до мого маршруту", cancel: "Скасувати", del_t: "Видалити", q_cancel: "Скасувати цей транспорт? Він залишиться в історії як скасований.", q_del: "Видалити цей транспорт? Його буде прибрано, офіс отримає сповіщення.", own: "зареєстровано мною", need: "Вкажіть місце забирання та місце доставки.", added: "Додано до вашого маршруту.", ended: "Готово.", title: "Мій транспорт", hint: "Доручені вам забирання та доставки", none: "Транспорт вам не доручено.", from: "Забрати у", to: "Доставити до", map: "Карта", route: "Маршрут на карті", lines: "Що перевозиться", collected: "Забрано", delivered: "Доставлено", failed: "Не вдалося виконати", reason: "Причина", recv: "Отримав (ім’я)", send: "Надіслати", late: "запізнення", offline: "Немає зв’язку — спробуйте ще раз, коли буде сигнал.", pos: "Визначення позиції…", done: "Готово", q_c: "Забрано у {n}?", q_d: "Доставлено до {n}?", n_open: "{n} відкритих", call: "Зателефонувати" },
    ka: { new_t: "ახალი ტრანსპორტი", new_hint: "პირდაპირ თქვენს მარშრუტში ემატება და ოფისი ეცნობება.", f_from: "აღების ადგილი", f_from_addr: "აღების მისამართი", f_to: "მიწოდების ადგილი", f_to_addr: "მიწოდების მისამართი", f_day: "დღე", f_time: "დაწყების დრო", f_note: "შენიშვნა", add: "დამატება ჩემს მარშრუტში", cancel: "გაუქმება", del_t: "წაშლა", q_cancel: "გაუქმდეს ეს ტრანსპორტი? ისტორიაში რჩება როგორც გაუქმებული.", q_del: "წაიშალოს ეს ტრანსპორტი? იშლება და ოფისი ეცნობება.", own: "ჩემ მიერ დარეგისტრირებული", need: "მიუთითეთ აღებისა და მიწოდების ადგილი.", added: "დაემატა თქვენს მარშრუტს.", ended: "შესრულდა.", title: "ჩემი ტრანსპორტი", hint: "თქვენთვის მინიჭებული აღება და მიწოდება", none: "ტრანსპორტი თქვენთვის მინიჭებული არ არის.", from: "აღება", to: "მიწოდება", map: "რუკა", route: "მარშრუტი რუკაზე", lines: "გადასაზიდი", collected: "აღებულია", delivered: "მიწოდებულია", failed: "ვერ შესრულდა", reason: "მიზეზი", recv: "მიიღო (სახელი)", send: "გაგზავნა", late: "დაგვიანებული", offline: "კავშირი არ არის — სცადეთ ხელახლა სიგნალის დროს.", pos: "მდებარეობის განსაზღვრა…", done: "შესრულდა", q_c: "აღებულია — {n}?", q_d: "მიწოდებულია — {n}?", n_open: "{n} ღია", call: "დარეკვა" },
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
  let timer = null, lastErr = "", busy = false, cur = null;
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
    cur = p || cur; const addBtn = p && p.can_new ? `<button class="btn gold" data-drvnew="1" style="display:block;width:100%;margin-bottom:10px">＋ ${tt("new_t")}</button>` : "";   // R97-438
    if (!p) return `<p class="list-empty">${esc(lastErr || tt("none"))}</p>`; if (!p.jobs || !p.jobs.length) return `${addBtn}<p class="list-empty">${tt("none")}</p>`;
    let n = 0; const open = (j) => j.status === "planned" || j.status === "collected";
    return addBtn + `${p.route ? `<a class="btn gold" href="${esc(p.route)}" target="_blank" rel="noopener noreferrer" style="display:block;text-align:center;margin-bottom:10px">🗺 ${tt("route")}</a>` : ""}` + p.jobs.map((j) => {
      if (open(j)) n++; const next = j.status === "planned" ? "collected" : "delivered";
      return `<div class="card ${j.status === "delivered" ? "c-green" : (j.late ? "c-red" : (j.status === "collected" ? "c-amber" : "c-gold"))}">
        <div class="t">${open(j) ? n + ". " : "✓ "}${esc(j.title)} <small>${esc(j.no)}</small>${j.own ? ` <span class="chip amber">${tt("own")}</span>` : ""}</div>
        <div class="s muted">${esc(day(j.date))}${j.from_time || j.to_time ? ` • ${esc((j.from_time || "") + "–" + (j.to_time || ""))}` : ""}${j.vehicle ? ` • ${esc(j.vehicle)}` : ""} • ${esc(j.status_label)}${j.late ? ` • ${tt("late")}` : ""}</div>
        ${side("📦", tt("from"), j.from)}${side("🏁", tt("to"), j.to)}
        ${j.note ? `<div class="s" style="margin-top:6px">📝 ${esc(j.note)}</div>` : ""}
        ${j.lines && j.lines.length ? `<details style="margin-top:6px"><summary>${tt("lines")} (${j.lines.length})</summary>${j.lines.map((l) => `<div class="s">• ${esc(l.description)} — <b>${esc(l.qty)} ${esc(l.unit)}</b></div>`).join("")}</details>` : ""}
        ${j.collected_at ? `<div class="s muted" style="margin-top:6px">✔ ${tt("collected")} ${esc(hm(j.collected_at))}${j.delivered_at ? ` • ✔ ${tt("delivered")} ${esc(hm(j.delivered_at))}` : ""}</div>` : ""}
        ${open(j) ? `<div class="row2" style="margin-top:8px"><button class="btn gold" data-drv="${next}" data-id="${+j.id}" data-n="${esc(next === "collected" ? j.from.name : j.to.name)}">✔ ${tt(next)}</button><button class="btn line" data-drv="failed" data-id="${+j.id}">${tt("failed")}</button></div>` : ""}
        ${j.own ? `<div class="row2" style="margin-top:6px"><button class="btn line sm" data-drvend="cancel" data-id="${+j.id}">✕ ${tt("cancel")}</button><button class="btn line sm" data-drvend="delete" data-id="${+j.id}">🗑 ${tt("del_t")}</button></div>` : ""}
      </div>`; }).join("") + (p.notice && p.track ? `<p class="muted">🔒 ${esc(p.notice)}</p>` : "");
  }
  const redraw = (p) => { const box = document.getElementById("run-box"); if (box) box.innerHTML = html(p); };
  /* R97-438: the driver registers a transport himself */
  function sheetNew() {
    const P = (cur && cur.places) || [], today = (cur && cur.today) || new Date().toISOString().slice(0, 10), now = new Date(), hh = String(now.getHours()).padStart(2, "0") + ":" + String(now.getMinutes()).padStart(2, "0");
    const max = (() => { const d = new Date(today + "T12:00:00"); d.setDate(d.getDate() + 14); return d.toISOString().slice(0, 10); })();
    UI.sheet(`<h3>＋ ${tt("new_t")}</h3><p class="muted" style="margin-top:0">${tt("new_hint")}</p>
      <datalist id="drv-pl">${P.map((x) => `<option value="${esc(x.name)}"></option>`).join("")}</datalist>
      <label>${tt("f_from")} *</label><input id="nf" maxlength="160" list="drv-pl" autocomplete="off"><label>${tt("f_from_addr")}</label><input id="nfa" maxlength="255" autocomplete="off">
      <label>${tt("f_to")} *</label><input id="nt" maxlength="160" list="drv-pl" autocomplete="off"><label>${tt("f_to_addr")}</label><input id="nta" maxlength="255" autocomplete="off">
      <div class="row2"><div><label>${tt("f_day")}</label><input id="nd" type="date" value="${esc(today)}" min="${esc(today)}" max="${esc(max)}"></div><div><label>${tt("f_time")}</label><input id="nh" type="time" value="${hh}"></div></div>
      <label>${tt("f_note")}</label><textarea id="nn" rows="2" maxlength="600"></textarea>
      <p id="e3" class="note red hidden"></p><button class="btn gold" id="go3">${tt("add")}</button>`, null, (el) => {
      const $ = (i) => el.querySelector("#" + i), er = $("e3"), go = $("go3"); const fail = (m) => { busy = false; go.disabled = false; er.textContent = m; er.classList.remove("hidden"); };
      const fill = (n, a) => { const f = () => { const k = n.value.trim().toLowerCase(); const m = P.find((x) => String(x.name).toLowerCase() === k); if (m && m.addr && !a.value.trim()) a.value = m.addr; }; n.addEventListener("change", f); n.addEventListener("blur", f); };
      fill($("nf"), $("nfa")); fill($("nt"), $("nta"));
      go.onclick = async () => { const b = { from: $("nf").value.trim(), from_addr: $("nfa").value.trim(), to: $("nt").value.trim(), to_addr: $("nta").value.trim(), date: $("nd").value, time: $("nh").value, note: $("nn").value.trim() };
        if (!b.from || !b.to) return fail(tt("need")); if (busy) return; busy = true; go.disabled = true; er.classList.add("hidden");
        try { const p = await API.runNew(b, lang()); await keep(p); busy = false; track(p); UI.closeSheet(); UI.toast(tt("added")); redraw(p); } catch (e) { fail(msg(e)); } };
    });
  }
  function sheetEnd(id, what) {
    UI.sheet(`<h3>${tt(what === "cancel" ? "q_cancel" : "q_del")}</h3>${what === "cancel" ? `<textarea id="n4" rows="2" maxlength="300" placeholder="${esc(tt("reason"))}"></textarea>` : ""}<p id="e4" class="note red hidden"></p><button class="btn red" id="go4">${what === "cancel" ? "✕ " + tt("cancel") : "🗑 " + tt("del_t")}</button>`, null, (el) => {
      const go = el.querySelector("#go4"), er = el.querySelector("#e4");
      go.onclick = async () => { if (busy) return; busy = true; go.disabled = true;
        try { const p = await API.runEnd(id, what, { note: ((el.querySelector("#n4") || {}).value || "").trim() }, lang()); await keep(p); busy = false; track(p); UI.closeSheet(); UI.toast(tt("ended")); redraw(p); } catch (e) { busy = false; go.disabled = false; er.textContent = msg(e); er.classList.remove("hidden"); } };
    });
  }
  function bind(root) {
    root.addEventListener("click", (ev) => {
      if (ev.target.closest("[data-drvnew]")) { if (!busy) sheetNew(); return; }
      const x = ev.target.closest("[data-drvend]"); if (x) { if (!busy) sheetEnd(+x.dataset.id, x.dataset.drvend); return; }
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
