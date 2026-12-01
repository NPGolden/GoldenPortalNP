/* Golden A/S — My reminders (GAS-CP-R97-310): the same file in the Service, PM and Employee apps.
 * Personal reminders of the signed-in person: a short text and a time (a timer in minutes or a clock time), up to 16 a day. When the time comes the phone
 * gets the notification of the portal; while the app is open the reminder also opens here with «OK» and «Snooze».
 * GET /reminders (the last answer is kept on the phone, meta "rem") · POST /reminders {text, due_ts | minutes} · POST /reminders/{id}/done | snooze {min} | delete. */
window.REM = (() => {
  const L = {
    en: { title: "My reminders", hint: "A short text and a time: the phone tells you when it is due.", loading: "Loading …", offline: "No connection — try again when you have signal.", neu: "New reminder", text: "Text", text_ph: "Call the yard, send the offer …", inm: "In (minutes)", at: "Or at (time)", set: "Set the reminder", open: "Waiting", none: "No reminder is waiting.", ok: "OK", snooze: "Snooze", min: "{n} min", hour: "1 hour", del: "Remove", due: "time is up", pop: "Reminder", of: "{n} of {m} for today", e_text: "Write the text of the reminder.", e_when: "Give the minutes of the timer or a time.", done: "Answered today", priv: "Your reminders are yours alone: nobody else can read them.", added: "Reminder set.", closed: "Reminder closed.", snoozed: "Reminder snoozed.", removed: "Reminder removed." },
    el: { title: "Οι υπενθυμίσεις μου", hint: "Ένα σύντομο κείμενο και μια ώρα: το κινητό σας ειδοποιεί όταν έρθει η ώρα.", loading: "Φόρτωση …", offline: "Χωρίς σύνδεση — δοκιμάστε ξανά όταν έχετε σήμα.", neu: "Νέα υπενθύμιση", text: "Κείμενο", text_ph: "Τηλέφωνο στο ναυπηγείο, αποστολή προσφοράς …", inm: "Σε (λεπτά)", at: "Ή στις (ώρα)", set: "Ορισμός υπενθύμισης", open: "Σε αναμονή", none: "Καμία υπενθύμιση σε αναμονή.", ok: "OK", snooze: "Αναβολή", min: "{n} λεπτά", hour: "1 ώρα", del: "Αφαίρεση", due: "ο χρόνος έληξε", pop: "Υπενθύμιση", of: "{n} από {m} για σήμερα", e_text: "Γράψτε το κείμενο της υπενθύμισης.", e_when: "Δώστε τα λεπτά του χρονομέτρου ή μια ώρα.", done: "Απαντήθηκαν σήμερα", priv: "Οι υπενθυμίσεις σας είναι μόνο δικές σας: κανείς άλλος δεν μπορεί να τις διαβάσει.", added: "Η υπενθύμιση ορίστηκε.", closed: "Η υπενθύμιση έκλεισε.", snoozed: "Η υπενθύμιση αναβλήθηκε.", removed: "Η υπενθύμιση αφαιρέθηκε." },
    it: { title: "I miei promemoria", hint: "Un breve testo e un orario: il telefono ti avvisa quando è il momento.", loading: "Caricamento …", offline: "Nessuna connessione — riprova quando hai segnale.", neu: "Nuovo promemoria", text: "Testo", text_ph: "Chiamare il cantiere, inviare l’offerta …", inm: "Tra (minuti)", at: "Oppure alle (ora)", set: "Imposta il promemoria", open: "In attesa", none: "Nessun promemoria in attesa.", ok: "OK", snooze: "Posticipa", min: "{n} min", hour: "1 ora", del: "Rimuovi", due: "tempo scaduto", pop: "Promemoria", of: "{n} di {m} per oggi", e_text: "Scrivi il testo del promemoria.", e_when: "Indica i minuti del timer oppure un orario.", done: "Chiusi oggi", priv: "I tuoi promemoria sono solo tuoi: nessun altro può leggerli.", added: "Promemoria impostato.", closed: "Promemoria chiuso.", snoozed: "Promemoria posticipato.", removed: "Promemoria rimosso." },
    bg: { title: "Моите напомняния", hint: "Кратък текст и час: телефонът ви известява, когато дойде времето.", loading: "Зареждане …", offline: "Няма връзка — опитайте отново, когато имате сигнал.", neu: "Ново напомняне", text: "Текст", text_ph: "Обаждане до корабостроителницата, изпращане на офертата …", inm: "След (минути)", at: "Или в (час)", set: "Задай напомнянето", open: "Чакащи", none: "Няма чакащо напомняне.", ok: "OK", snooze: "Отложи", min: "{n} мин", hour: "1 час", del: "Премахни", due: "времето изтече", pop: "Напомняне", of: "{n} от {m} за днес", e_text: "Напишете текста на напомнянето.", e_when: "Въведете минутите на таймера или час.", done: "Отговорени днес", priv: "Напомнянията ви са само ваши: никой друг не може да ги чете.", added: "Напомнянето е зададено.", closed: "Напомнянето е затворено.", snoozed: "Напомнянето е отложено.", removed: "Напомнянето е премахнато." },
    uk: { title: "Мої нагадування", hint: "Короткий текст і час: телефон сповістить, коли настане час.", loading: "Завантаження …", offline: "Немає з’єднання — спробуйте знову, коли буде сигнал.", neu: "Нове нагадування", text: "Текст", text_ph: "Зателефонувати на верф, надіслати пропозицію …", inm: "Через (хвилин)", at: "Або о (час)", set: "Встановити нагадування", open: "Очікують", none: "Немає нагадувань в очікуванні.", ok: "OK", snooze: "Відкласти", min: "{n} хв", hour: "1 година", del: "Вилучити", due: "час вийшов", pop: "Нагадування", of: "{n} з {m} на сьогодні", e_text: "Напишіть текст нагадування.", e_when: "Вкажіть хвилини таймера або час.", done: "Опрацьовані сьогодні", priv: "Ваші нагадування належать лише вам: ніхто інший не може їх читати.", added: "Нагадування встановлено.", closed: "Нагадування закрито.", snoozed: "Нагадування відкладено.", removed: "Нагадування вилучено." },
    ka: { title: "ჩემი შეხსენებები", hint: "მოკლე ტექსტი და დრო: ტელეფონი გაცნობებთ, როცა დრო დადგება.", loading: "იტვირთება …", offline: "კავშირი არ არის — სცადეთ ხელახლა, როცა სიგნალი გექნებათ.", neu: "ახალი შეხსენება", text: "ტექსტი", text_ph: "დარეკვა გემთსაშენში, შეთავაზების გაგზავნა …", inm: "(წუთში)", at: "ან (დროს)", set: "შეხსენების დაყენება", open: "მოლოდინში", none: "მოლოდინში შეხსენება არ არის.", ok: "OK", snooze: "გადადება", min: "{n} წთ", hour: "1 საათი", del: "ამოშლა", due: "დრო ამოიწურა", pop: "შეხსენება", of: "{n} / {m} დღეისთვის", e_text: "ჩაწერეთ შეხსენების ტექსტი.", e_when: "მიუთითეთ ტაიმერის წუთები ან დრო.", done: "დღეს დასრულებული", priv: "თქვენი შეხსენებები მხოლოდ თქვენია: სხვა ვერავინ წაიკითხავს.", added: "შეხსენება დაყენებულია.", closed: "შეხსენება დახურულია.", snoozed: "შეხსენება გადაიდო.", removed: "შეხსენება ამოშლილია." },
  };
  const lang = () => { try { const l = String(I18N.get() || "en").slice(0, 2); return L[l] ? l : "en"; } catch (e) { return "en"; } };
  const tt = (k, v) => { let s = (L[lang()] || L.en)[k] || L.en[k] || k; if (v) Object.keys(v).forEach((x) => { s = s.replace("{" + x + "}", v[x]); }); return s; };
  const esc = (x) => SCREENS.esc(x);
  const msg = (e) => (e && [403, 404, 409, 422].includes(e.status)) ? String(e.message || "").replace(/\s*\((GET|POST) [^)]*\)$/, "") : tt("offline");
  let off = 0, cur = null, busy = false; const shown = {};
  const now = () => Math.floor((Date.now() + off) / 1000);
  const keep = async (p) => { if (p && p.now) off = p.now * 1000 - Date.now(); cur = p; await DB.put("meta", Object.assign({ id: "rem", fetched_at: new Date().toISOString(), off }, p)); return p; };
  async function refresh() { if (busy) return null; busy = true; try { return await keep(await API.reminders()); } catch (e) { return null; } finally { busy = false; } }
  const hm = (ts) => { const d = new Date(ts * 1000), t0 = new Date(Date.now() + off), p = (n) => String(n).padStart(2, "0"); return (d.toDateString() === t0.toDateString() ? "" : p(d.getDate()) + "/" + p(d.getMonth() + 1) + " ") + p(d.getHours()) + ":" + p(d.getMinutes()); };
  const left = (ts) => { const s = ts - now(); if (s <= 0) return tt("due"); const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60); return (h ? h + " h " : "") + (h || m ? m + "′ " : "") + (h ? "" : (s % 60) + "″"); };
  const snoozeBtns = (id, list) => (list || [5, 10, 30, 60]).map((m) => `<button class="btn" data-snooze="${id}" data-min="${m}" style="flex:1;min-width:64px">💤 ${m < 60 ? tt("min", { n: m }) : tt("hour")}</button>`).join("");
  function html(p) {
    if (!p) return `<div class="card"><p class="muted">${tt("loading")}</p></div>`;
    if (p.enabled === false) return "";
    let h = `<h2>＋ ${tt("neu")} <small class="muted">${esc(tt("of", { n: p.today || 0, m: p.max || 16 }))}</small></h2><div class="card c-gold" data-new><input data-text maxlength="160" placeholder="${esc(tt("text_ph"))}" style="width:100%">
      <div style="display:flex;gap:6px;flex-wrap:wrap;margin:8px 0">${[5, 10, 15, 30, 45, 60, 90, 120].map((m) => `<button class="btn" data-quick="${m}" style="padding:6px 10px">${m < 60 ? m + "′" : (m / 60) + " h"}</button>`).join("")}</div>
      <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end"><label style="flex:1;min-width:110px">${tt("inm")}<input type="number" data-min-in min="1" max="1440" inputmode="numeric" placeholder="15" style="width:100%"></label><label style="flex:1;min-width:110px">${tt("at")}<input type="time" data-at style="width:100%"></label></div>
      <p class="note red hidden" data-err></p><button class="btn gold" data-add style="margin-top:8px">⏰ ${tt("set")}</button></div>`;
    const it = p.items || [];
    h += `<h2>${tt("open")} (${it.length})</h2>` + (it.length ? it.map((r) => `<div class="card ${r.due <= now() ? "c-red" : "c-grey"}" data-rem="${r.id}"><div class="t">${esc(r.text)}</div><div class="s muted">⏰ ${esc(hm(r.due))} • <span data-left="${r.due}">${esc(left(r.due))}</span></div>
      <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px"><button class="btn gold" data-done="${r.id}" style="flex:1;min-width:64px">✔ ${tt("ok")}</button>${snoozeBtns(r.id, [10, 60])}<button class="btn" data-del="${r.id}" aria-label="${esc(tt("del"))}">✕</button></div><p class="note red hidden" data-err></p></div>`).join("") : `<div class="card c-grey"><p class="muted" style="margin:0">${tt("none")}</p></div>`);
    if ((p.done || []).length) h += `<h2>${tt("done")}</h2><div class="card c-grey">${p.done.map((r) => `<div class="kv"><span>${esc(r.text)}</span><small class="muted">${esc(hm(r.due))}</small></div>`).join("")}</div>`;
    return h + `<p class="muted" style="font-size:13px">🔒 ${tt("priv")}</p>`;
  }
  async function send(fn, okMsg) { const r = await fn(); if (r && r.state) await keep(r.state); if (okMsg) UI.toast(okMsg, 2200); return r; }
  function bind(root) {
    const box = root.querySelector("#rem-box") || root; const draw = () => { box.innerHTML = html(cur); };
    box.onclick = async (ev) => {
      const b = ev.target.closest("button"); if (!b || b.disabled) return; const card = b.closest(".card"); if (!card) return;
      const err = card.querySelector("[data-err]"); const fail = (m) => { if (err) { err.textContent = m; err.classList.remove("hidden"); } else UI.toast(m); }; if (err) err.classList.add("hidden");
      if (b.dataset.quick) { card.querySelector("[data-min-in]").value = b.dataset.quick; card.querySelector("[data-at]").value = ""; return; }
      const run = async (fn, okMsg) => { b.disabled = true; try { await send(fn, okMsg); draw(); } catch (e) { b.disabled = false; fail(msg(e)); } };
      if (b.hasAttribute("data-add")) { const text = card.querySelector("[data-text]").value.trim(), mi = +card.querySelector("[data-min-in]").value || 0, at = card.querySelector("[data-at]").value; if (!text) return fail(tt("e_text"));
        const body = { text }; if (mi > 0) body.minutes = mi; else if (/^\d\d:\d\d$/.test(at)) { const d = new Date(Date.now() + off); d.setHours(+at.slice(0, 2), +at.slice(3, 5), 0, 0); let ts = Math.floor(d.getTime() / 1000); if (ts <= now()) ts += 86400; body.due_ts = ts; } else return fail(tt("e_when"));
        return run(() => API.remindersPost("", body), tt("added")); }
      if (b.dataset.done) return run(() => API.remindersPost(b.dataset.done + "/done", {}), tt("closed"));
      if (b.dataset.snooze) return run(() => API.remindersPost(b.dataset.snooze + "/snooze", { min: +b.dataset.min }), tt("snoozed"));
      if (b.dataset.del) return run(() => API.remindersPost(b.dataset.del + "/delete", {}), tt("removed"));
    };
  }
  async function page() {
    UI.chrome(true, tt("title"), "more", false);
    const have = await DB.get("meta", "rem"); if (have && !cur) { cur = have; off = have.off || 0; }
    refresh().then((p) => { if (p && /^#\/reminders/.test(location.hash)) { const box = document.getElementById("rem-box"); if (box && !(box.querySelector("[data-text]") || {}).value) box.innerHTML = html(p); } });
    return { html: `<div class="card"><p class="muted" style="margin:0">${tt("hint")}</p></div><div id="rem-box">${html(cur || have)}</div>`, bind };
  }
  /* While the app is open: a reminder whose time has come opens over the page with «OK» and «Snooze». */
  function pop(r) {
    shown[r.id] = r.due; const s = document.createElement("div"); s.className = "sheet"; s.setAttribute("role", "dialog");
    s.innerHTML = `<div class="in"><h3>⏰ ${tt("pop")}</h3><p style="margin:0 0 12px;font-size:17px">${esc(r.text)}</p><div style="display:flex;gap:6px;flex-wrap:wrap"><button class="btn gold" data-done="${r.id}" style="flex:1 1 100%">✔ ${tt("ok")}</button>${snoozeBtns(r.id, (cur && cur.snooze) || [5, 10, 30, 60])}</div><p class="note red hidden" data-err></p></div>`;
    s.onclick = async (ev) => { const b = ev.target.closest("button"); if (!b || b.disabled) return; b.disabled = true;
      try { await send(() => API.remindersPost(b.dataset.done ? b.dataset.done + "/done" : b.dataset.snooze + "/snooze", b.dataset.done ? {} : { min: +b.dataset.min })); s.remove(); delete shown[r.id]; if (/^#\/reminders/.test(location.hash)) { const box = document.getElementById("rem-box"); if (box) box.innerHTML = html(cur); } }
      catch (e) { b.disabled = false; const er = s.querySelector("[data-err]"); er.textContent = msg(e); er.classList.remove("hidden"); } };
    document.body.appendChild(s); try { if (navigator.vibrate) navigator.vibrate([120, 80, 120]); } catch (e) {}
  }
  function tick() {
    document.querySelectorAll("[data-left]").forEach((e) => { e.textContent = left(+e.dataset.left); });
    let on = false; try { on = !!API.signedIn; } catch (e) {} if (!on || !cur || !cur.items || /^#\/(login|lock)/.test(location.hash)) return;
    const n = now(); cur.items.forEach((r) => { if (r.due <= n && shown[r.id] !== r.due && !document.querySelector(".sheet [data-done=\"" + r.id + "\"]")) pop(r); });
  }
  async function boot() { try { const have = await DB.get("meta", "rem"); if (have && !cur) { cur = have; off = have.off || 0; } } catch (e) {} let on = false; try { on = !!API.signedIn; } catch (e) {} if (on && !/^#\/(login|lock)/.test(location.hash)) refresh(); }
  setInterval(tick, 1000); setTimeout(boot, 5000); setInterval(boot, 180000);
  document.addEventListener("visibilitychange", () => { if (!document.hidden) boot(); });
  function moreCard() { const n = cur && cur.items ? cur.items.length : 0; return `<div class="card tap c-gold" data-go="#/reminders"><div class="t">⏰ ${tt("title")}${n ? ` <small>${n}</small>` : ""}</div><div class="s muted">${tt("hint")}</div></div>`; }
  return { page, refresh, moreCard };
})();
